<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Domain;
use App\Models\DomainReminder;
use App\Models\Invoice;
use App\Models\Registrar;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\BillingService;
use App\Services\RenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Domain renewal invoices 30 days ahead, reminders at 15/7/3/1 days, and billing after an admin renews at the registrar. */
class DomainRenewalScheduleTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['billing.domain_renewal_notice_days' => 30, 'billing.reminders.domain_days' => '15,7,3,1,-3']);
        $this->client = Client::create(['name' => 'Zakir', 'email' => 'zakir@example.com']);
    }

    private function domain(int $daysLeft, array $extra = []): Domain
    {
        return Domain::create([
            'client_id' => $this->client->id, 'name' => uniqid('d').'.com', 'action' => 'register', 'years' => 1,
            'recurring_amount' => '1600.00', 'status' => 'active', 'auto_renew' => true, 'expires_at' => today()->addDays($daysLeft), ...$extra,
        ]);
    }

    private function renewalInvoices(Domain $domain)
    {
        return Invoice::whereHas('items', fn ($q) => $q->where('domain_id', $domain->id)->where('kind', 'renewal'))->get();
    }

    public function test_the_invoice_is_raised_30_days_before_expiry_once(): void
    {
        $due = $this->domain(30);
        $later = $this->domain(31);
        $off = $this->domain(10, ['auto_renew' => false]);

        $this->assertSame(1, app(RenewalService::class)->generateInvoices());
        $this->assertSame(0, app(RenewalService::class)->generateInvoices(), 'Running again raises nothing.');
        $this->assertCount(1, $this->renewalInvoices($due));
        $this->assertSame($due->expires_at->toDateString(), $this->renewalInvoices($due)->first()->due_date->toDateString());
        $this->assertCount(0, $this->renewalInvoices($later));
        $this->assertCount(0, $this->renewalInvoices($off), 'Auto renew off: the domain lapses.');
    }

    public function test_an_invoice_raised_another_way_is_not_doubled(): void
    {
        $domain = $this->domain(20);
        app(BillingService::class)->createInvoice($this->client, [[
            'description' => 'Renewal by hand', 'amount' => '1600.00', 'kind' => 'renewal', 'domain_id' => $domain->id,
        ]], today());

        $this->assertSame(0, app(RenewalService::class)->generateInvoices());
        $this->assertCount(1, $this->renewalInvoices($domain));
        $this->assertSame($domain->expires_at->toDateString(), $domain->refresh()->renewal_invoiced_for->toDateString());
    }

    public function test_reminders_go_out_15_7_3_and_1_days_before_and_raise_a_missing_invoice(): void
    {
        $domain = $this->domain(16);
        $automation = app(AutomationService::class);

        // Missed by the renewal run (added late, or the run failed): the first reminder raises it.
        $this->assertSame(0, $automation->domainReminders(), 'Nothing before 15 days.');
        $this->travelTo(today()->addDay());
        $this->assertSame(1, $automation->domainReminders());
        $this->assertCount(1, $this->renewalInvoices($domain));
        $this->assertSame(0, $automation->domainReminders(), 'Once per step.');

        foreach ([7, 3, 1] as $left) {
            $this->travelTo($domain->expires_at->copy()->subDays($left));
            $this->assertSame(1, $automation->domainReminders(), "Reminder at {$left} days.");
        }

        $this->assertSame([15, 7, 3, 1], DomainReminder::where('domain_id', $domain->id)->orderBy('id')->pluck('days_before_expiry')->all());
        $this->assertCount(1, $this->renewalInvoices($domain), 'Still one invoice.');
    }

    public function test_the_before_due_payment_reminder_is_left_to_the_domain_reminders(): void
    {
        config(['billing.reminders.before_due_days' => 3]);
        $domain = $this->domain(30);
        app(RenewalService::class)->generateInvoices();

        $this->travelTo($domain->expires_at->copy()->subDays(3));
        $this->assertSame(0, app(AutomationService::class)->invoiceReminders());
        $this->assertSame(1, app(AutomationService::class)->domainReminders());
    }

    public function test_an_admin_renewal_at_the_registrar_bills_the_client_once(): void
    {
        Registrar::create(['code' => 'resellcube', 'reseller_id' => '123', 'api_key' => 'key']);
        $domain = $this->domain(200, ['registrar' => 'resellcube', 'registrar_order_id' => '555']);
        $old = $domain->expires_at->copy();
        $end = $old->copy()->midDay();
        Http::fake([
            'httpapi.com/api/domains/details.json*' => function () use (&$end) {
                return Http::response(['currentstatus' => 'Active', 'orderstatus' => [], 'endtime' => (string) $end->timestamp, 'ns1' => 'ns1.x.com', 'ns2' => 'ns2.x.com']);
            },
            'httpapi.com/api/domains/renew.json' => function () use (&$end) {
                $end = $end->copy()->addYears(2);

                return Http::response(['actionstatus' => 'Success']);
            },
        ]);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $message = $this->postJson("/api/domains/{$domain->id}/registrar/renew", ['years' => 2])->assertOk()->json('message');
        $invoice = $this->renewalInvoices($domain)->sole();
        $this->assertStringContainsString("Invoice #{$invoice->number}", $message);
        $this->assertSame('3200.00', $invoice->total);
        $this->assertTrue((bool) $invoice->items->first()->record_only);
        $this->assertSame($old->copy()->addYears(2)->toDateString(), $domain->refresh()->expires_at->toDateString());

        // Paying it records the money; the expiry is not moved a second time.
        app(BillingService::class)->recordPayment($invoice, 'manual', 'TX-1', '3200.00');
        $this->assertSame($old->copy()->addYears(2)->toDateString(), $domain->refresh()->expires_at->toDateString());
    }

    public function test_an_open_renewal_invoice_is_kept_and_no_longer_moves_the_expiry(): void
    {
        Registrar::create(['code' => 'resellcube', 'reseller_id' => '123', 'api_key' => 'key']);
        $domain = $this->domain(20, ['registrar' => 'resellcube', 'registrar_order_id' => '555']);
        app(RenewalService::class)->generateInvoices();
        $open = $this->renewalInvoices($domain)->sole();
        $end = $domain->expires_at->copy()->midDay();
        Http::fake([
            'httpapi.com/api/domains/details.json*' => fn () => Http::response(['currentstatus' => 'Active', 'orderstatus' => [], 'endtime' => (string) $end->timestamp]),
            'httpapi.com/api/domains/renew.json' => function () use (&$end) {
                $end = $end->copy()->addYear();

                return Http::response(['actionstatus' => 'Success']);
            },
        ]);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $this->postJson("/api/domains/{$domain->id}/registrar/renew", ['years' => 1])->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, "Invoice #{$open->number} stays open"));
        $this->assertCount(1, $this->renewalInvoices($domain));
        $renewed = $domain->refresh()->expires_at->toDateString();

        app(BillingService::class)->recordPayment($open, 'manual', 'TX-2', '1600.00');
        $this->assertSame($renewed, $domain->refresh()->expires_at->toDateString());
    }
}
