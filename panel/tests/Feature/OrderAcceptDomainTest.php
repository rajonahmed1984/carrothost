<?php

namespace Tests\Feature;

use App\Mail\CustomerNotice;
use App\Models\Client;
use App\Models\Domain;
use App\Models\Order;
use App\Models\Product;
use App\Models\Registrar;
use App\Models\Service;
use App\Models\Tld;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderAcceptDomainTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        config(['billing.domains.nameservers' => ['ns1.example.com', 'ns2.example.com']]);
        Registrar::create(['code' => 'resellcube', 'reseller_id' => '123', 'api_key' => 'key']);
        Tld::create(['tld' => '.com', 'register_price' => 1600, 'renew_price' => 1700, 'transfer_price' => 1500, 'registrar' => 'resellcube']);
        $this->client = Client::create([
            'name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '+880.1711210583',
            'address' => 'Road 1', 'city' => 'Dhaka', 'state' => 'Dhaka', 'postcode' => '1340', 'country' => 'BD',
        ]);
        $this->actingAs(tap(User::factory()->create(), fn (User $admin) => $admin->forceFill(['is_admin' => true])->save()));
    }

    private function order(array $services = [], string $action = 'register', ?string $epp = null): Order
    {
        return app(BillingService::class)->createOrder($this->client, $services, [['name' => 'newstalk.com', 'action' => $action, 'years' => 1, 'epp_code' => $epp]]);
    }

    private function pay(Order $order): void
    {
        $invoice = $order->invoices()->first();
        app(BillingService::class)->recordPayment($invoice, 'manual', 'TX1', (string) $invoice->total);
    }

    /** $existing: the domain is in the registrar account already. */
    private function fakeRegistrar(bool $fails = false, bool $existing = false): void
    {
        $placed = $existing;
        Http::fake([
            'httpapi.com/api/domains/orderid.json*' => function () use (&$placed) {
                return $placed ? Http::response('777') : Http::response(['status' => 'ERROR', 'message' => 'Website doesn\'t exist'], 500);
            },
            'httpapi.com/api/customers/details.json*' => Http::response(['customerid' => '42']),
            'httpapi.com/api/contacts/add.json' => Http::response('43'),
            'httpapi.com/api/domains/register.json' => function () use (&$placed, $fails) {
                if ($fails) {
                    return Http::response(['status' => 'ERROR', 'message' => 'Insufficient funds'], 500);
                }
                $placed = true;

                return Http::response(['actionstatus' => 'Success', 'entityid' => '777']);
            },
            'httpapi.com/api/domains/details.json*' => Http::response(['currentstatus' => 'Active', 'endtime' => (string) today()->addYear()->timestamp]),
        ]);
    }

    private function assertNotRegistered(): void
    {
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'domains/register.json') || str_contains($r->url(), 'domains/transfer.json'));
    }

    public function test_a_paid_domain_order_is_registered_and_accepted(): void
    {
        $this->fakeRegistrar();
        $order = $this->order();
        $this->pay($order);

        $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true])->assertOk()->assertJsonPath('status', 'active');

        $domain = Domain::first();
        $this->assertSame(['active', 'done', '777'], [$domain->status, $domain->provision_status, $domain->registrar_order_id]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'domains/register.json'));
        Mail::assertSent(CustomerNotice::class, fn (CustomerNotice $m) => str_starts_with($m->subjectLine, 'Your order'));
    }

    public function test_an_unpaid_domain_order_asks_first_then_registers(): void
    {
        $this->fakeRegistrar();
        $order = $this->order();
        $number = $order->invoices()->first()->number;

        $message = $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true])
            ->assertStatus(422)->json('errors.confirm_unpaid.0');
        $this->assertStringContainsString("#{$number} (BDT 1,600.00 due) is not paid yet", $message);
        $this->assertSame(['pending', 'pending'], [$order->refresh()->status, Domain::first()->status]);
        $this->assertNotRegistered();

        $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true, 'confirm_unpaid' => true])->assertOk();
        $this->assertSame(['active', 'active'], [$order->refresh()->status, Domain::first()->status]);

        // Paying later does not put the registered domain back in the to-do list.
        $this->pay($order);
        $this->assertSame('done', Domain::first()->provision_status);
    }

    public function test_an_unpaid_order_not_sent_to_the_registrar_is_accepted_and_the_domain_stays_pending(): void
    {
        $this->fakeRegistrar();
        $order = $this->order();

        $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => false, 'send_confirmation_email' => false])
            ->assertOk()->assertJsonPath('status', 'active');

        $this->assertSame(['pending', 'manual_required'], [Domain::first()->status, Domain::first()->provision_status]);
        $this->assertNotRegistered();
        Mail::assertNotSent(CustomerNotice::class, fn (CustomerNotice $m) => str_starts_with($m->subjectLine, 'Your order'));
    }

    public function test_a_failed_registration_leaves_the_whole_order_pending_with_the_reason(): void
    {
        $this->fakeRegistrar(fails: true);
        $product = Product::create(['name' => 'Starter', 'type' => 'shared_hosting', 'module' => 'cpanel', 'setup_mode' => 'accept']);
        $product->prices()->create(['cycle' => 'annually', 'price' => '4200.00']);
        $order = $this->order([['product_id' => $product->id, 'cycle' => 'annually', 'domain' => 'newstalk.com']]);
        $this->pay($order);

        $message = $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true])->assertStatus(422)->json('errors.domains.0');

        $this->assertStringContainsString('newstalk.com was not registered', $message);
        $this->assertStringContainsString('Insufficient funds', $message);
        $this->assertSame(['pending', 'pending', 'awaiting_accept'], [$order->refresh()->status, Domain::first()->status, Service::first()->provision_status]);
        Queue::assertNothingPushed();
    }

    public function test_a_domain_already_at_the_registrar_is_not_bought_again(): void
    {
        $this->fakeRegistrar(existing: true);
        $order = $this->order();
        $this->pay($order);

        $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true])->assertOk();

        $this->assertSame(['active', 'done'], [Domain::first()->status, Domain::first()->provision_status]);
        $this->assertNotRegistered();
    }

    public function test_missing_client_details_and_epp_code_are_named_before_anything_is_sent(): void
    {
        $this->fakeRegistrar();
        $transfer = $this->order(action: 'transfer');
        $message = $this->postJson("/api/orders/{$transfer->id}/accept", ['send_to_registrar' => true])->assertStatus(422)->json('errors.domains.0');
        $this->assertStringContainsString('has no EPP (auth) code', $message);

        $this->client->update(['postcode' => null]);
        $message = $this->postJson("/api/orders/{$transfer->id}/accept", ['send_to_registrar' => true])->assertStatus(422)->json('errors.domains.0');
        $this->assertStringContainsString('Missing: Postcode', $message);
        Http::assertNothingSent();
    }

    public function test_an_order_with_nothing_to_accept_says_why(): void
    {
        $this->fakeRegistrar();
        $order = $this->order();
        $this->pay($order);
        $this->postJson("/api/orders/{$order->id}/accept", ['send_to_registrar' => true])->assertOk();

        $message = $this->postJson("/api/orders/{$order->id}/accept")->assertStatus(422)->json('errors.order.0');
        $this->assertStringContainsString('already accepted', $message);
        $this->assertStringContainsString('newstalk.com is active', $message);

        $order->update(['status' => 'cancelled']);
        $message = $this->postJson("/api/orders/{$order->id}/accept")->assertStatus(422)->json('errors.order.0');
        $this->assertStringContainsString('is marked cancelled', $message);
    }

    public function test_blocked_actions_name_the_unpaid_invoice(): void
    {
        $order = $this->order();
        $number = $order->invoices()->first()->number;

        $message = $this->postJson('/api/domains/'.Domain::first()->id.'/complete', ['expires_at' => today()->addYear()->toDateString()])
            ->assertStatus(422)->json('errors.domain.0');
        $this->assertStringContainsString("Invoice #{$number} is not paid yet", $message);
    }
}
