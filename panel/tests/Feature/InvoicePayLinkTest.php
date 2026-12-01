<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\BillingService;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** An invoice's pay link: seen and paid without signing in, and nothing else of the account. */
class InvoicePayLinkTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->client = Client::create(['name' => 'Payer', 'email' => 'payer@example.com', 'phone' => '01705651960', 'address' => 'House 1', 'country' => 'BD']);
        $this->invoice = app(BillingService::class)->createInvoice($this->client, [['description' => 'Hosting', 'amount' => '4200.00']], now()->addDays(3));
        Gateway::create(['code' => 'sslcommerz', 'is_enabled' => true, 'test_mode' => false, 'config' => ['store_id' => 'store', 'store_password' => 'pw']]);
    }

    private function token(): string
    {
        $this->invoice->payUrl();

        return $this->invoice->refresh()->pay_token;
    }

    public function test_the_link_shows_the_invoice_without_a_login_or_the_clients_contact_details(): void
    {
        $url = $this->invoice->payUrl();
        $this->assertMatchesRegularExpression('#/pay/[A-Za-z0-9]{40}$#', $url);

        $this->getJson("/api/public/invoices/{$this->token()}")
            ->assertOk()
            ->assertJsonPath('number', $this->invoice->number)
            ->assertJsonPath('balance', '4200.00')
            ->assertJsonPath('client.name', 'Payer')
            ->assertJsonPath('gateways.0.code', 'sslcommerz')
            ->assertJsonMissingPath('id')
            ->assertJsonMissingPath('client.email')
            ->assertJsonMissingPath('client.phone')
            ->assertDontSee('payer@example.com');
    }

    public function test_the_token_stays_out_of_ordinary_invoice_data(): void
    {
        $this->token();

        $this->assertArrayNotHasKey('pay_token', $this->invoice->refresh()->toArray());
    }

    public function test_a_wrong_token_is_not_found(): void
    {
        $this->token();

        $this->getJson('/api/public/invoices/'.str_repeat('a', 40))->assertNotFound();
        $this->postJson('/api/public/invoices/'.str_repeat('a', 40).'/pay', ['gateway' => 'sslcommerz'])->assertNotFound();
    }

    public function test_paying_from_the_link_returns_to_the_link(): void
    {
        $token = $this->token();
        Http::fake([
            '*gwprocess*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://pay.test/abc']),
            '*validationserverAPI*' => fn ($r) => Http::response(['status' => 'VALID', 'tran_id' => PaymentAttempt::first()->reference, 'amount' => '4200.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK1', 'risk_level' => '0']),
        ]);

        $this->postJson("/api/public/invoices/{$token}/pay", ['gateway' => 'sslcommerz'])
            ->assertOk()
            ->assertJson(['redirect_url' => 'https://pay.test/abc']);

        $attempt = PaymentAttempt::first();
        $this->assertTrue($attempt->via_link);

        $this->post('/pay/sslcommerz/success', ['tran_id' => $attempt->reference, 'val_id' => 'V1'])->assertRedirect("/pay/{$token}?payment=success");
        $this->assertSame('paid', $this->invoice->refresh()->status);
        $this->assertSame(1, Payment::count());

        // Paid: still viewable, nothing more to pay.
        $this->getJson("/api/public/invoices/{$token}")->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('gateways', []);
        $this->postJson("/api/public/invoices/{$token}/pay", ['gateway' => 'sslcommerz'])->assertUnprocessable();
    }

    public function test_a_payment_from_the_client_area_still_returns_there(): void
    {
        $attempt = PaymentAttempt::create(['invoice_id' => $this->invoice->id, 'gateway' => 'sslcommerz', 'reference' => 'REF1', 'amount' => '4200.00', 'charge_amount' => '4200.00', 'charge_currency' => 'BDT']);
        $this->token();

        $this->assertSame("/invoices/{$this->invoice->id}?payment=failed", $attempt->returnPath('failed'));
    }

    public function test_admin_sees_the_link_and_can_replace_it(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $first = $this->getJson("/api/invoices/{$this->invoice->id}")
            ->assertOk()
            ->assertJsonPath('whatsapp_number', '8801705651960')
            ->json('pay_url');
        $this->assertSame($this->invoice->refresh()->payUrl(), $first);

        $second = $this->postJson("/api/invoices/{$this->invoice->id}/pay-link")->assertOk()->json('pay_url');
        $this->assertNotSame($first, $second);
        $this->getJson('/api/public/invoices/'.basename($first))->assertNotFound();
        $this->getJson('/api/public/invoices/'.basename($second))->assertOk();
    }

    public function test_sms_payment_url_is_the_pay_link(): void
    {
        $message = app(SmsService::class)->render($this->invoice, 'Pay: {{payment_url}} or sign in: {{invoice_url}}');

        $this->assertStringContainsString($this->invoice->refresh()->payUrl(), $message);
        $this->assertStringContainsString(url("invoices/{$this->invoice->id}"), $message);
    }
}
