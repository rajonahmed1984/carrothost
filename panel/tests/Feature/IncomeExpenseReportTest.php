<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Registrar;
use App\Models\RegistrarCharge;
use App\Models\RegistrarDeposit;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncomeExpenseReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true, 'role' => 'admin'])->save();
    }

    public function test_support_staff_cannot_access_income_expense_report_or_expenses(): void
    {
        $support = User::factory()->create();
        $support->forceFill(['is_admin' => true, 'role' => 'support'])->save();

        $this->actingAs($support)->getJson('/api/reports/income-expense')->assertForbidden();
        $this->actingAs($support)->getJson('/api/expenses')->assertForbidden();
        $this->actingAs($support)->postJson('/api/expenses', [])->assertForbidden();
    }

    public function test_monthly_and_yearly_income_expense_profit_breakdown(): void
    {
        config(['billing.exchange_rates.USD' => 120]);
        $this->travelTo('2026-03-15 10:00:00');

        $client = Client::create(['name' => 'Acme', 'email' => 'acme@example.com', 'currency' => 'BDT']);

        // 1. Real cash payment in 2025-12: 5000 BDT with 100 fee
        $inv2025 = Invoice::create([
            'client_id' => $client->id, 'number' => 'INV-25', 'status' => 'paid',
            'currency' => 'BDT', 'total' => '5000.00', 'due_date' => '2025-12-01', 'paid_at' => '2025-12-10 10:00:00',
        ]);
        $p2025 = Payment::create([
            'invoice_id' => $inv2025->id, 'gateway' => 'bkash', 'transaction_id' => 'TX-2025',
            'amount' => '5000.00', 'fee' => '100.00', 'currency' => 'BDT',
        ]);
        $p2025->forceFill(['created_at' => '2025-12-10 10:00:00'])->save();

        // 2. Real cash payment in 2026-02: 10000 BDT with 150 fee, plus a 1000 refund in 2026-02
        $inv2026 = Invoice::create([
            'client_id' => $client->id, 'number' => 'INV-26', 'status' => 'paid',
            'currency' => 'BDT', 'total' => '10000.00', 'due_date' => '2026-02-01', 'paid_at' => '2026-02-05 10:00:00',
        ]);
        $p2026 = Payment::create([
            'invoice_id' => $inv2026->id, 'gateway' => 'sslcommerz', 'transaction_id' => 'TX-2026',
            'amount' => '10000.00', 'fee' => '150.00', 'currency' => 'BDT',
        ]);
        $p2026->forceFill(['created_at' => '2026-02-05 10:00:00'])->save();

        $refund = Payment::create([
            'invoice_id' => $inv2026->id, 'gateway' => 'sslcommerz', 'transaction_id' => 'REF-2026',
            'amount' => '-1000.00', 'fee' => '0.00', 'currency' => 'BDT',
        ]);
        $refund->forceFill(['created_at' => '2026-02-12 10:00:00'])->save();

        // Credit & MASSPAY child payments must be ignored in cash income
        $creditPayment = Payment::create([
            'invoice_id' => $inv2026->id, 'gateway' => 'credit', 'transaction_id' => 'CR-1',
            'amount' => '2000.00', 'fee' => '0.00', 'currency' => 'BDT',
        ]);
        $creditPayment->forceFill(['created_at' => '2026-02-15 10:00:00'])->save();

        $massPayChild = Payment::create([
            'invoice_id' => $inv2026->id, 'gateway' => 'bkash', 'transaction_id' => 'MASSPAY-100-1',
            'amount' => '3000.00', 'fee' => '0.00', 'currency' => 'BDT',
        ]);
        $massPayChild->forceFill(['created_at' => '2026-02-16 10:00:00'])->save();

        // 3. Server cost starting 2026-02: 2000/mo (applies to 2026-02 and 2026-03)
        $server = Server::create(['name' => 'Earth', 'module' => 'webuzo', 'hostname' => 'earth.test', 'username' => 'root', 'credentials' => 'x']);
        $server->costs()->create(['starts_on' => '2026-02-01', 'amount' => '2000.00']);

        // 4. VPS cost: 500/mo running since 2026-01 (applies to 2026-01, 2026-02, 2026-03)
        $vpsProduct = Product::create(['name' => 'VPS-1', 'type' => 'vps', 'cost_amount' => '500.00', 'cost_currency' => 'BDT']);
        $vpsService = Service::create([
            'client_id' => $client->id, 'product_id' => $vpsProduct->id, 'domain' => 'vps.test',
            'cycle' => 'monthly', 'recurring_amount' => '1200.00', 'status' => 'active', 'registered_at' => '2026-01-10',
        ]);
        $vpsService->forceFill(['created_at' => '2026-01-10 10:00:00'])->save();

        // 5. Domain registrar charge in 2026-02: 10 USD at 120 BDT/USD = 1200 BDT
        Registrar::create(['code' => 'stargate', 'currency' => 'USD', 'reseller_id' => '1', 'api_key' => 'k']);
        RegistrarDeposit::create([
            'registrar_code' => 'stargate', 'paid_on' => '2026-01-05', 'method' => 'card', 'amount_bdt' => '12000.00',
            'fee_bdt' => '0.00', 'credited' => '100.00',
        ]);
        RegistrarCharge::create([
            'registrar_code' => 'stargate', 'external_id' => 'ch-1', 'type' => 'debit',
            'action' => 'register', 'amount' => '10.00', 'charged_at' => '2026-02-20 12:00:00',
        ]);

        // 6. Custom manual expense in 2026-02: 10 USD = 1200 BDT
        Expense::create([
            'title' => 'Cloudflare Add-on', 'category' => 'software',
            'amount' => '10.00', 'currency' => 'USD', 'incurred_on' => '2026-02-18',
        ]);

        // Query all-time range (2025-01 to 2026-03)
        $res = $this->actingAs($this->admin)->getJson('/api/reports/income-expense?range=all')->assertOk();

        $months = collect($res->json('months'))->keyBy('month');
        // 2025-12: income 5000, gateway_fee 100, other expenses 0 => profit 4900
        $this->assertSame('5000.00', $months['2025-12']['income']);
        $this->assertSame('100.00', $months['2025-12']['expenses']['gateway_fees']);
        $this->assertSame('4900.00', $months['2025-12']['profit']);

        // 2026-02: gross 10000 - refund 1000 = 9000 income
        // expenses: servers 2000 + vps 500 + domains 1200 + gateway_fees 150 + other 1200 = 5050
        // profit: 9000 - 5050 = 3950.00
        $feb = $months['2026-02'];
        $this->assertSame('10000.00', $feb['gross_income']);
        $this->assertSame('1000.00', $feb['refunds']);
        $this->assertSame('9000.00', $feb['income']);
        $this->assertSame('2000.00', $feb['expenses']['servers']);
        $this->assertSame('500.00', $feb['expenses']['vps']);
        $this->assertSame('1200.00', $feb['expenses']['domains']);
        $this->assertSame('150.00', $feb['expenses']['gateway_fees']);
        $this->assertSame('1200.00', $feb['expenses']['other']);
        $this->assertSame('5050.00', $feb['expenses']['total']);
        $this->assertSame('3950.00', $feb['profit']);

        // Yearly aggregation check:
        $years = collect($res->json('years'))->keyBy('year');
        // 2025 total: income 5000, expense 100, profit 4900
        $this->assertSame('5000.00', $years['2025']['income']);
        $this->assertSame('100.00', $years['2025']['expenses']['total']);
        $this->assertSame('4900.00', $years['2025']['profit']);

        // 2026 (Jan, Feb, Mar):
        // income: 9000
        // servers: 0 (Jan) + 2000 (Feb) + 2000 (Mar) = 4000
        // vps: 500 * 3 = 1500
        // domains: 1200
        // gateway_fees: 150
        // other: 1200
        // total expense: 8050.00, profit: 950.00
        $this->assertSame('9000.00', $years['2026']['income']);
        $this->assertSame('4000.00', $years['2026']['expenses']['servers']);
        $this->assertSame('1500.00', $years['2026']['expenses']['vps']);
        $this->assertSame('8050.00', $years['2026']['expenses']['total']);
        $this->assertSame('950.00', $years['2026']['profit']);

        // Grand totals across 2025 + 2026: income 14000 - expense 8150 = profit 5850
        $this->assertSame('14000.00', $res->json('totals.income'));
        $this->assertSame('8150.00', $res->json('totals.expenses.total'));
        $this->assertSame('5850.00', $res->json('totals.profit'));

        // Year filter check
        $y2026 = $this->actingAs($this->admin)->getJson('/api/reports/income-expense?year=2026')->assertOk();
        $this->assertSame('2026-01', $y2026->json('from'));
        $this->assertSame('2026-03', $y2026->json('to'));
        $this->assertCount(3, $y2026->json('months'));
    }

    public function test_admin_can_create_update_and_delete_custom_expenses(): void
    {
        $this->actingAs($this->admin);

        $created = $this->postJson('/api/expenses', [
            'title' => 'Office Internet',
            'category' => 'utility',
            'amount' => '1500',
            'currency' => 'BDT',
            'incurred_on' => '2026-11-10',
            'note' => 'Monthly fiber bill',
        ])->assertCreated();

        $id = $created->json('id');

        $this->getJson('/api/expenses?from=2026-11&to=2026-11')
            ->assertOk()
            ->assertJsonCount(1, 'expenses')
            ->assertJsonPath('expenses.0.title', 'Office Internet')
            ->assertJsonPath('expenses.0.amount_bdt', '1500.00');

        $this->putJson("/api/expenses/{$id}", [
            'title' => 'Office Fiber Internet',
            'category' => 'utility',
            'amount' => '1800',
            'currency' => 'BDT',
            'incurred_on' => '2026-11-10',
        ])->assertOk()->assertJsonPath('title', 'Office Fiber Internet');

        $this->deleteJson("/api/expenses/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('expenses', ['id' => $id]);
    }
}
