<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\RenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** An unpaid invoice does not stop the next month's: billing goes on until the service is ended. */
class UnpaidRenewalTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        $this->travelTo('2027-01-02 10:00:00');
        config()->set('billing.renewal_notice_days', 14);
        $this->client = Client::create(['name' => 'Test Client', 'email' => 'client@example.com']);
    }

    /** December is invoiced and unpaid. */
    private function service(array $overrides = []): Service
    {
        $product = Product::create(['name' => 'Email Hosting', 'type' => 'shared_hosting']);

        return Service::create(['client_id' => $this->client->id, 'product_id' => $product->id, 'domain' => 'acme.com', 'cycle' => 'monthly', 'recurring_amount' => '1000.00', 'status' => 'active', 'next_due_date' => '2026-12-01', 'renewal_invoiced_for' => '2026-12-01', ...$overrides]);
    }

    private function bill(): int
    {
        return app(RenewalService::class)->generateInvoices();
    }

    private function terms(Service $service): array
    {
        return InvoiceItem::where('service_id', $service->id)->orderBy('id')->get()->map(fn ($i) => $i->period_start->toDateString())->all();
    }

    public function test_the_next_month_is_invoiced_once_while_the_last_is_unpaid(): void
    {
        $active = $this->service();
        $suspended = $this->service(['status' => 'suspended', 'auto_suspended' => true]);

        $this->assertSame(2, $this->bill());
        $this->assertSame(0, $this->bill());
        $this->assertSame(['2027-01-01'], $this->terms($active));
        $this->assertSame(['2027-01-01'], $this->terms($suspended));
        $this->assertSame('2027-01-01', Invoice::first()->due_date->toDateString());
        $this->assertSame('2026-12-01', $active->fresh()->next_due_date->toDateString(), 'still due since December');

        $this->travelTo('2027-01-20 01:00:00');
        $this->assertSame(2, $this->bill());
        $this->assertSame(['2027-01-01', '2027-02-01'], $this->terms($active));
    }

    public function test_ended_services_are_not_invoiced(): void
    {
        foreach (['pending', 'terminated', 'cancelled', 'fraud'] as $status) {
            $this->service(['status' => $status]);
        }
        $this->service(['terminate_end_of_cycle' => true]);
        $this->service(['cancellation_requested_at' => now(), 'cancellation_accepted_at' => now()]);

        $this->assertSame(0, $this->bill());
    }

    public function test_paying_each_invoice_moves_the_due_date_one_month_without_billing_again(): void
    {
        $service = $this->service(['renewal_invoiced_for' => null]);
        $this->assertSame(2, $this->bill());

        foreach (Invoice::orderBy('id')->get() as $i => $invoice) {
            app(BillingService::class)->recordPayment($invoice, 'manual', "TX{$i}", '1000.00');
            $this->assertSame(0, $this->bill());
        }
        $this->assertSame('2027-02-01', $service->fresh()->next_due_date->toDateString());
    }

    public function test_cancelled_or_deleted_invoices_are_not_raised_again(): void
    {
        $service = $this->service();
        $this->bill();
        Invoice::first()->update(['status' => 'cancelled']);
        $this->assertSame(0, $this->bill());

        $this->travelTo('2027-01-20 01:00:00');
        $this->assertSame(1, $this->bill());
        Invoice::query()->delete();
        InvoiceItem::query()->delete();
        $this->assertSame(0, $this->bill());
        $this->assertSame('2027-02-01', $service->fresh()->renewal_invoiced_for->toDateString());
    }

    public function test_paying_the_order_late_keeps_the_dates_already_invoiced(): void
    {
        $service = $this->service(['provision_status' => 'done']);
        $order = app(BillingService::class)->createInvoice($this->client, [['description' => 'Order', 'amount' => '1000.00', 'kind' => 'product', 'service_id' => $service->id]], $service->next_due_date);
        $this->assertSame(1, $this->bill());

        app(BillingService::class)->recordPayment($order, 'manual', 'TX1', '1000.00');

        $this->assertSame('2027-01-01', $service->fresh()->next_due_date->toDateString());
        $this->assertSame(0, $this->bill());
    }

    public function test_a_one_time_service_is_not_repeated_and_dry_run_changes_nothing(): void
    {
        config()->set('billing.cycles.once', 0);
        $this->service(['cycle' => 'once']);
        $this->assertSame(0, $this->bill());

        $this->service();
        $this->artisan('billing:renewals --dry-run')->expectsOutputToContain('1 service invoice(s) would be created')->assertSuccessful();
        $this->assertSame(0, Invoice::count());
    }
}
