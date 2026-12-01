<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Registrar;
use App\Models\RegistrarCharge;
use App\Models\RegistrarDeposit;
use App\Services\LogicBoxesClient;
use App\Services\RegistrarLedger;
use App\Services\RegistrarSync;
use App\Services\RegistrarTldSync;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RegistrarController extends Controller
{
    public function index(RegistrarLedger $ledger)
    {
        $saved = Registrar::all()->keyBy('code');

        return collect(config('billing.registrars'))
            ->map(fn ($registrar, $code) => $this->summarize($code, $saved->get($code), $ledger))
            ->values();
    }

    public function show(string $code, RegistrarLedger $ledger)
    {
        $this->known($code);

        return $this->summarize($code, Registrar::where('code', $code)->first(), $ledger);
    }

    private function summarize(string $code, ?Registrar $saved, RegistrarLedger $ledger): array
    {
        $config = config("billing.registrars.{$code}");
        $currency = $saved?->currency ?? ($code === 'resellcube' ? 'BDT' : 'USD');

        return [
            'code' => $code,
            'name' => $config['name'],
            'reseller_id' => $saved?->reseller_id,
            'has_api_key' => (bool) $saved?->api_key,
            'currency' => $currency,
            'fee_percent' => $saved?->effectiveFeePercent() ?? Registrar::defaultFeeFor($code),
            'api_balance' => $saved?->api_balance,
            // The registrar's balance is the money really available there, so it leads the column.
            'api_balance_bdt' => $saved?->api_balance === null ? null : round(Currency::toBase($saved->api_balance, $currency), 2),
            'api_balance_at' => $saved?->api_balance_at?->toISOString(),
            'last_synced_at' => $saved?->last_synced_at?->toISOString(),
            'sync_error' => $saved?->sync_error,
            'connection_ok' => $saved?->connection_ok,
            'connection_error' => $saved?->connection_error,
            'connection_checked_at' => $saved?->connection_checked_at?->toISOString(),
            'wallet' => $ledger->ledger($code)['wallet'],
        ];
    }

    /** Sales, cost and profit of domains by month: GET registrars/profit?from=2026-01&to=2026-11&registrar=resellcube */
    public function profit(Request $request, RegistrarLedger $ledger)
    {
        $data = $request->validate([
            'from' => 'required|date_format:Y-m',
            'to' => 'required|date_format:Y-m|after_or_equal:from',
            'registrar' => ['nullable', Rule::in(array_keys(config('billing.registrars')))],
        ]);
        $from = CarbonImmutable::createFromFormat('Y-m-d', "{$data['from']}-01");
        $to = CarbonImmutable::createFromFormat('Y-m-d', "{$data['to']}-01");

        if ($from->diffInMonths($to) > 60) {
            throw ValidationException::withMessages(['from' => 'Choose at most five years.']);
        }

        return $ledger->report($from, $to, $data['registrar'] ?? null);
    }

    /** Deposits and charges, newest first, each charge with its BDT cost. */
    public function ledger(string $code, RegistrarLedger $ledger)
    {
        $this->known($code);
        $book = $ledger->ledger($code);

        return [
            'wallet' => $book['wallet'],
            'deposits' => RegistrarDeposit::where('registrar_code', $code)->latest('paid_on')->latest('id')->get()
                ->map(fn ($d) => [...$d->toArray(), 'rate' => round($d->rate(), 4)]),
            'charges' => RegistrarCharge::with('domain:id,name,client_id')->where('registrar_code', $code)->latest('charged_at')->latest('id')->limit(1000)->get()
                ->map(fn ($c) => [...$c->toArray(), 'cost_bdt' => $book['costs'][$c->id]['cost_bdt'] ?? 0, 'unfunded' => $book['costs'][$c->id]['unfunded'] ?? false]),
        ];
    }

    /**
     * The account's history as the registrar keeps it, newest first: payments into the account as
     * well as domain charges and refunds. Read live, so it matches the registrar's own panel.
     * GET registrars/{code}/transactions?page=1
     */
    public function transactions(Request $request, string $code, RegistrarSync $sync)
    {
        $this->known($code);
        $registrar = Registrar::where('code', $code)->first();
        if (! $registrar?->api_key || ! $registrar->reseller_id) {
            throw ValidationException::withMessages(['registrar' => 'Save the reseller ID and API key first.']);
        }
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 50;

        try {
            $client = new LogicBoxesClient($registrar);
            $rows = fn (array $result) => collect($result)->filter(fn ($row, $key) => is_array($row) && is_numeric($key))->map(fn ($row) => $sync->parse($row))->filter()->values();

            // The API pages oldest first on some brands: a small first page shows which way it runs.
            $probe = $client->transactions(1, 10);
            $sample = $rows($probe);
            $total = max((int) ($probe['recsindb'] ?? 0), $sample->count());
            $oldestFirst = $sample->count() > 1 && $sample->first()['at']->lt($sample->last()['at']);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);

            $list = $total === 0 ? collect() : $rows($client->transactions($oldestFirst ? $pages - $page + 1 : $page, $perPage))->sortByDesc(fn ($r) => $r['at']->timestamp)->values();

            try {
                $registrar->refreshApiBalance($client->balance());
            } catch (Throwable) {
                // The history is what was asked for; a stale balance is still shown.
            }
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['registrar' => 'The registrar did not answer: '.$e->getMessage()]);
        }

        $feePercent = $registrar->effectiveFeePercent();
        $recordedRefs = RegistrarDeposit::where('registrar_code', $code)->whereNotNull('reference')->pluck('reference')->all();

        return [
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'currency' => $registrar->currency,
            'fee_percent' => $feePercent,
            'recorded_references' => $recordedRefs,
            'balance' => $registrar->api_balance,
            'balance_bdt' => $registrar->api_balance === null ? null : round(Currency::toBase($registrar->api_balance, $registrar->currency), 2),
            'balance_at' => $registrar->api_balance_at?->toISOString(),
            'rows' => $list->map(function ($r) use ($feePercent) {
                $amount = (float) $r['amount'];
                // Refunds (credit) do not add a gateway/transaction fee on top.
                $fee = $r['type'] === 'credit' ? 0.0 : round($amount * ($feePercent / 100), 2);

                return [
                    'id' => $r['id'],
                    // receipt = money added to the account; debit = a charge; credit = a refund.
                    'type' => $r['type'],
                    'at' => $r['at']->toISOString(),
                    'description' => $r['description'],
                    'amount' => $r['amount'],
                    'fee_amount' => number_format($fee, 2, '.', ''),
                    'total_amount' => number_format($amount + $fee, 2, '.', ''),
                ];
            }),
        ];
    }

    public function updateFee(Request $request, string $code, RegistrarLedger $ledger)
    {
        $this->known($code);
        $data = $request->validate(['fee_percent' => 'required|numeric|min:0|max:100']);

        $registrar = Registrar::firstOrNew(['code' => $code]);
        if (! $registrar->exists) {
            $registrar->currency = $code === 'resellcube' ? 'BDT' : 'USD';
        }
        $registrar->fee_percent = number_format((float) $data['fee_percent'], 2, '.', '');
        $registrar->save();

        ActivityLog::record('registrar.fee_updated', $registrar, ['fee_percent' => $registrar->fee_percent]);

        return $this->show($code, $ledger);
    }

    public function storeDeposit(Request $request, string $code, RegistrarLedger $ledger)
    {
        $this->known($code);
        $data = $this->depositFields($request);
        $deposit = RegistrarDeposit::create([...$data, 'registrar_code' => $code, 'fee_bdt' => $data['fee_bdt'] ?? 0]);
        ActivityLog::record('registrar.deposit_added', context: ['registrar' => $code, 'amount_bdt' => $deposit->amount_bdt, 'credited' => $deposit->credited]);

        return $this->ledger($code, $ledger);
    }

    public function updateDeposit(Request $request, string $code, RegistrarDeposit $deposit, RegistrarLedger $ledger)
    {
        abort_unless($deposit->registrar_code === $code, 404);
        $data = $this->depositFields($request);
        $deposit->update([...$data, 'fee_bdt' => $data['fee_bdt'] ?? 0]);
        ActivityLog::record('registrar.deposit_updated', context: ['registrar' => $code, 'deposit_id' => $deposit->id, 'amount_bdt' => $deposit->amount_bdt, 'fee_bdt' => $deposit->fee_bdt]);

        return $this->ledger($code, $ledger);
    }

    public function destroyDeposit(string $code, RegistrarDeposit $deposit, RegistrarLedger $ledger)
    {
        abort_unless($deposit->registrar_code === $code, 404);
        $deposit->delete();
        ActivityLog::record('registrar.deposit_deleted', context: ['registrar' => $code, 'amount_bdt' => $deposit->amount_bdt]);

        return $this->ledger($code, $ledger);
    }

    /** Imports unrecorded receipt (top-up) transactions from the registrar into registrar_deposits with its fee %. */
    public function importDeposits(string $code, RegistrarSync $sync, RegistrarLedger $ledger)
    {
        $this->known($code);
        $registrar = Registrar::where('code', $code)->first();
        if (! $registrar?->api_key || ! $registrar->reseller_id) {
            throw ValidationException::withMessages(['registrar' => 'Save the reseller ID and API key first.']);
        }

        $client = new LogicBoxesClient($registrar);
        $existingRefs = RegistrarDeposit::where('registrar_code', $code)->whereNotNull('reference')->pluck('reference')->flip();
        $feePct = $registrar->effectiveFeePercent();
        $rate = Currency::bdtRate($registrar->currency ?? 'USD') ?? 1.0;
        $imported = 0;

        try {
            for ($page = 1; $page <= 10; $page++) {
                $result = $client->transactions($page, 100);
                $rows = collect($result)->filter(fn ($row, $key) => is_array($row) && is_numeric($key));
                if ($rows->isEmpty()) {
                    break;
                }

                foreach ($rows as $row) {
                    $parsed = $sync->parse($row);
                    if (! $parsed || $parsed['type'] !== 'receipt' || $existingRefs->has($parsed['id'])) {
                        continue;
                    }

                    $credited = (float) $parsed['amount'];
                    $amountBdt = round($credited * $rate, 2);
                    $feeBdt = round($amountBdt * ($feePct / 100), 2);

                    RegistrarDeposit::create([
                        'registrar_code' => $code,
                        'paid_on' => $parsed['at']->toDateString(),
                        'method' => 'other',
                        'amount_bdt' => number_format($amountBdt, 2, '.', ''),
                        'fee_bdt' => number_format($feeBdt, 2, '.', ''),
                        'credited' => number_format($credited, 2, '.', ''),
                        'reference' => $parsed['id'],
                        'note' => mb_substr($parsed['description'] ?: 'Imported from registrar transactions', 0, 255),
                    ]);
                    $existingRefs->put($parsed['id'], true);
                    $imported++;
                }

                $total = (int) ($result['recsindb'] ?? 0);
                if ($rows->count() < 100 || $page * 100 >= $total) {
                    break;
                }
            }
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['registrar' => 'The registrar did not answer: '.$e->getMessage()]);
        }

        ActivityLog::record('registrar.deposits_imported', $registrar, ['imported' => $imported]);

        return [
            'imported' => $imported,
            'message' => $imported > 0
                ? "Imported {$imported} top-up transaction(s) with {$feePct}% fee."
                : 'All top-up transactions from the registrar are already recorded.',
            'ledger' => $this->ledger($code, $ledger),
        ];
    }

    private function depositFields(Request $request): array
    {
        return $request->validate([
            'paid_on' => 'required|date|before_or_equal:today',
            'method' => ['required', Rule::in(RegistrarDeposit::METHODS)],
            'amount_bdt' => 'required|numeric|min:0.01|max:999999999',
            'fee_bdt' => 'nullable|numeric|min:0|max:999999999',
            'credited' => 'required|numeric|min:0.01|max:999999999',
            'reference' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
        ]);
    }

    /** A charge entered by hand, for when the registrar cannot be synced. */
    public function storeCharge(Request $request, string $code, RegistrarLedger $ledger)
    {
        $this->known($code);
        $data = $this->chargeFields($request, true);
        RegistrarCharge::create([...$data, 'registrar_code' => $code, 'source' => 'manual']);
        ActivityLog::record('registrar.charge_added', context: ['registrar' => $code, 'amount' => $data['amount']]);

        return $this->ledger($code, $ledger);
    }

    /** Fix the domain or action of any charge; a manual charge can also change its amount and date. */
    public function updateCharge(Request $request, string $code, RegistrarCharge $charge, RegistrarLedger $ledger)
    {
        abort_unless($charge->registrar_code === $code, 404);
        $charge->update($this->chargeFields($request, false));

        return $this->ledger($code, $ledger);
    }

    public function destroyCharge(string $code, RegistrarCharge $charge, RegistrarLedger $ledger)
    {
        abort_unless($charge->registrar_code === $code, 404);
        if ($charge->source === 'sync') {
            throw ValidationException::withMessages(['charge' => 'A synced charge comes back on the next sync. Change its domain instead.']);
        }
        $charge->delete();

        return $this->ledger($code, $ledger);
    }

    public function sync(string $code, RegistrarSync $sync, RegistrarTldSync $tldSync)
    {
        $this->known($code);
        $registrar = Registrar::where('code', $code)->first();

        if (! $registrar) {
            throw ValidationException::withMessages(['registrar' => 'Save the reseller ID and API key first.']);
        }

        try {
            $result = $sync->sync($registrar);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['registrar' => $e->getMessage()]);
        }

        $message = $result['fetched'] === 0
            ? 'Connected, but the registrar returned no transactions for this account'.($result['since'] ? ' since '.$result['since'] : '').'.'
            : "Synced: {$result['fetched']} transaction(s) read, {$result['added']} new charge(s) added.";

        if ($result['skipped_receipts']) {
            $message .= " {$result['skipped_receipts']} top-up(s) skipped; record those as deposits with their BDT cost.";
        }
        if ($result['unreadable']) {
            $message .= " {$result['unreadable']} row(s) could not be read (fields: {$result['sample_fields']}). They were written to the log.";
        }

        // TLD cost prices price every domain the transactions do not cover.
        try {
            $tlds = $tldSync->sync($registrar->refresh());
            $message .= " TLD cost prices: {$tlds['priced']} of {$tlds['tlds']} TLDs priced"
                .match ($tlds['source']) {
                    'reseller price' => ' (from the reseller price list, as the cost price list was empty).',
                    null => ". The registrar's price list could not be read. What it sent: {$tlds['sample']}",
                    default => '.',
                };
        } catch (Throwable $e) {
            $message .= ' TLD cost prices could not be fetched: '.$e->getMessage();
        }

        return ['message' => $message];
    }

    private function chargeFields(Request $request, bool $money): array
    {
        return $request->validate([
            'domain_id' => 'nullable|integer|exists:domains,id',
            'action' => ['required', Rule::in(RegistrarCharge::ACTIONS)],
            ...$money ? [
                'type' => 'required|in:debit,credit',
                'charged_at' => 'required|date|before_or_equal:today',
                'amount' => 'required|numeric|min:0.01|max:999999999',
                'description' => 'nullable|string|max:255',
            ] : [],
        ]);
    }

    private function known(string $code): void
    {
        abort_unless(config("billing.registrars.{$code}"), 404);
    }

    public function update(Request $request, string $code)
    {
        abort_unless(config("billing.registrars.{$code}"), 404);

        $data = $request->validate([
            'reseller_id' => 'required|string|max:32',
            'api_key' => 'nullable|string|max:255',
            'currency' => 'sometimes|in:BDT,USD',
            'fee_percent' => 'sometimes|numeric|min:0|max:100',
        ]);

        // A blank key on edit means "keep the current one".
        if (empty($data['api_key'])) {
            unset($data['api_key']);
        }

        $registrar = Registrar::firstOrNew(['code' => $code]);
        if (! $registrar->exists && ! array_key_exists('fee_percent', $data)) {
            $data['fee_percent'] = Registrar::defaultFeeFor($code);
        }
        $registrar->fill($data);

        // New login details: the last test no longer says anything about this account.
        if ($registrar->isDirty(['reseller_id', 'api_key'])) {
            $registrar->forceFill(['connection_ok' => null, 'connection_error' => null, 'connection_checked_at' => null]);
        }

        $registrar->save();
        ActivityLog::record('registrar.updated', $registrar);

        return ['ok' => true];
    }

    public function test(string $code)
    {
        $registrar = Registrar::where('code', $code)->first();

        if (! $registrar?->api_key) {
            return ['ok' => false, 'message' => 'Save the reseller ID and API key first.'];
        }

        try {
            $registrar->refreshApiBalance((new LogicBoxesClient($registrar))->balance());
            $registrar->markConnection(true);

            return ['ok' => true, 'message' => 'Connection succeeded.'];
        } catch (Throwable $e) {
            $registrar->markConnection(false, $e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
