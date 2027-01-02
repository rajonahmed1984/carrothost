<?php

namespace App\Services;

use App\Jobs\ProvisionService;
use App\Models\ActivityLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Support\BillingPeriod;
use Carbon\CarbonInterface;
use Throwable;

class RenewalService
{
    /** Domains whose renewal invoice is raised ahead of expiry. */
    public const DOMAIN_STATUSES = ['active', 'grace'];

    public function __construct(private BillingService $billing) {}

    /**
     * Raises one renewal invoice per billing term, so cron can run as often as it likes. An unpaid
     * invoice does not stop the next term's: a service is billed every cycle until it is ended.
     */
    public function generateInvoices(): int
    {
        $count = 0;

        foreach ($this->servicesToBill() as ['service' => $service, 'terms' => $terms]) {
            foreach ($terms as $term) {
                $this->billing->createInvoice($service->client, [BillingPeriod::line([
                    'description' => "Renewal: {$service->product->name}".($service->domain ? " - {$service->domain}" : ''),
                    'amount' => $service->recurring_amount,
                    'kind' => 'renewal',
                    'service_id' => $service->id,
                ], BillingPeriod::forCycle($service->cycle, $term))], $term);

                $service->update(['renewal_invoiced_for' => $term->toDateString()]);
                $count++;
            }
        }

        // Domains are billed further ahead than services: 30 days before expiry by default.
        $domainCutoff = today()->addDays(max(0, (int) config('billing.domain_renewal_notice_days')))->toDateString();
        $domains = Domain::with('client')
            ->whereIn('status', self::DOMAIN_STATUSES)
            ->where('auto_renew', true)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', $domainCutoff)
            ->get();

        foreach ($domains as $domain) {
            // One domain that fails (no client, a bad price) must not stop the others.
            try {
                if ($this->ensureDomainInvoice($domain)['created']) {
                    $count++;
                }
            } catch (Throwable $e) {
                ActivityLog::record('domain.renewal_invoice_failed', $domain, ['error' => mb_strimwidth($e->getMessage(), 0, 300, '...')]);
                report($e);
            }
        }

        return $count;
    }

    /**
     * Each service with terms to invoice now, and the start dates of those terms. Changes nothing.
     *
     * @return list<array{service: Service, terms: list<CarbonInterface>}>
     */
    public function servicesToBill(): array
    {
        $cutoff = now()->addDays(config('billing.renewal_notice_days'))->toDateString();

        return Service::with(['client', 'product'])
            ->whereIn('status', ['active', 'suspended'])
            // Ending on the due date (set to terminate, or an accepted cancellation): not billed again.
            ->where('terminate_end_of_cycle', false)
            ->whereNull('cancellation_accepted_at')
            ->whereDate('next_due_date', '<=', $cutoff)
            ->get()
            ->map(fn (Service $service) => ['service' => $service, 'terms' => $this->uninvoicedTerms($service, $cutoff)])
            ->filter(fn (array $row) => $row['terms'] !== [])
            ->values()->all();
    }

    /**
     * Terms from the next due date (the oldest unpaid one) up to the cutoff that have no invoice yet.
     * A term invoiced once stays so even when an admin cancels or deletes its invoice.
     *
     * @return list<CarbonInterface>
     */
    private function uninvoicedTerms(Service $service, string $cutoff): array
    {
        $months = (int) config("billing.cycles.{$service->cycle}");
        $invoicedFor = $service->renewal_invoiced_for?->toDateString();
        $terms = [];

        // Steps one cycle at a time, the same way each payment moves the due date on.
        for ($term = $service->next_due_date->copy(); $term->toDateString() <= $cutoff; $term = $term->copy()->addMonthsNoOverflow($months)) {
            $terms[] = $term;
            if ($term->toDateString() === $invoicedFor) {
                $terms = []; // invoiced up to and including this one
            }
            if ($months <= 0) {
                break; // no cycle, so there is no next term
            }
        }

        if ($terms === []) {
            return [];
        }

        $billed = InvoiceItem::where('service_id', $service->id)->where('kind', 'renewal')->whereNotNull('period_start')
            ->get(['id', 'period_start'])->map(fn (InvoiceItem $item) => $item->period_start->toDateString())->all();

        return array_values(array_filter($terms, fn (CarbonInterface $term) => ! in_array($term->toDateString(), $billed, true)));
    }

    /**
     * The renewal invoice for the term starting at the domain's expiry: the one already raised, or a
     * new one. A term marked invoiced stays so even when an admin cancels its invoice.
     *
     * @return array{invoice: ?Invoice, created: bool}
     */
    public function ensureDomainInvoice(Domain $domain): array
    {
        if (! $domain->expires_at) {
            return ['invoice' => null, 'created' => false];
        }

        $start = $domain->expires_at->toDateString();
        if ($domain->renewal_invoiced_for?->equalTo($domain->expires_at)) {
            return ['invoice' => $this->openRenewal($domain), 'created' => false];
        }

        // Raised another way (an admin's invoice, an older unpaid one): take it as this term's.
        $existing = InvoiceItem::where('domain_id', $domain->id)->where('kind', 'renewal')
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->where(fn ($q) => $q->whereDate('period_start', $start)->orWhereHas('invoice', fn ($i) => $i->where('status', 'unpaid')))
            ->with('invoice')->latest('id')->first();
        if ($existing) {
            $domain->forceFill(['renewal_invoiced_for' => $start])->save();

            return ['invoice' => $existing->invoice->status === 'unpaid' ? $existing->invoice : null, 'created' => false];
        }

        if (bccomp((string) $domain->recurring_amount, '0', 2) <= 0) {
            return ['invoice' => null, 'created' => false]; // a free domain has nothing to bill
        }

        $invoice = $this->billing->createInvoice($domain->client, [BillingPeriod::line([
            'description' => "Domain renewal: {$domain->name} ({$domain->years} yr)",
            'amount' => $domain->recurring_amount,
            'kind' => 'renewal',
            'domain_id' => $domain->id,
        ], BillingPeriod::forYears($domain->years, $domain->expires_at))], $domain->expires_at->isPast() ? today() : $domain->expires_at);

        $domain->forceFill(['renewal_invoiced_for' => $start])->save();

        return ['invoice' => $invoice, 'created' => true];
    }

    /**
     * After an admin renews at the registrar: bill the client unless an invoice already covers that
     * term. The expiry has moved already, so the new invoice only records the money; an open one for
     * the term is switched to record only too, so paying it does not add the years a second time.
     *
     * @return string what happened, for the admin
     */
    public function billRegistrarRenewal(Domain $domain, int $years, CarbonInterface $from): string
    {
        $lines = InvoiceItem::where('domain_id', $domain->id)->where('kind', 'renewal')
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'cancelled'))
            // A line for this term ends well after the old expiry; one for the term before ends the day before it.
            ->where(fn ($q) => $q->whereDate('period_end', '>', $from->copy()->addDays(7)->toDateString())
                ->orWhere(fn ($w) => $w->whereNull('period_end')->whereHas('invoice', fn ($i) => $i->where('status', 'unpaid'))))
            ->with('invoice')->latest('id')->get();

        if ($lines->isNotEmpty()) {
            $open = $lines->filter(fn (InvoiceItem $l) => $l->invoice->status === 'unpaid');
            $open->each(fn (InvoiceItem $l) => $l->forceFill(['record_only' => true])->save());
            $number = $lines->first()->invoice->number;

            return $open->isNotEmpty()
                ? "Invoice #{$open->first()->invoice->number} stays open for the client; paying it now only records the payment."
                : "Already billed on invoice #{$number}.";
        }

        $amount = $domain->renewalPrice($years);
        if (bccomp($amount, '0', 2) <= 0) {
            return 'No invoice raised: the domain has no renewal price.';
        }

        $invoice = $this->billing->createInvoice($domain->client, [BillingPeriod::line([
            'description' => "Domain renewal: {$domain->name} ({$years} yr)",
            'amount' => $amount,
            'kind' => 'renewal',
            'domain_id' => $domain->id,
            'record_only' => true,
        ], BillingPeriod::forYears($years, $from))], today()->addDays(max(0, (int) config('billing.invoice_due_days'))));
        ActivityLog::record('domain.renewal_invoiced', $domain, ['invoice_id' => $invoice->id, 'years' => $years, 'source' => 'registrar_renew']);

        return "Invoice #{$invoice->number} ({$invoice->currency} {$invoice->total}) raised for the client.";
    }

    private function openRenewal(Domain $domain): ?Invoice
    {
        return Invoice::where('client_id', $domain->client_id)->where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('domain_id', $domain->id)->where('kind', 'renewal'))
            ->latest('id')->first();
    }

    public function suspendOverdue(): int
    {
        if (! config('billing.suspension_enabled')) {
            return 0;
        }

        $this->unsuspendOverridden();

        $days = max((int) config('billing.suspend_after_days'), 0);
        $cutoff = today()->subDays($days)->toDateString();
        $op = $days === 0 ? '<' : '<=';

        $services = Service::where('status', 'active')
            ->where(function ($q) use ($op, $cutoff) {
                $q->whereDate('next_due_date', $op, $cutoff)
                    ->orWhere(function ($w) use ($op, $cutoff) {
                        $w->whereNull('next_due_date')
                            ->whereHas('invoiceItems.invoice', fn ($inv) => $inv->where('status', 'unpaid')->whereDate('due_date', $op, $cutoff));
                    });
            })
            ->whereNotIn('provision_status', ['queued', 'running'])
            // Avoid hammering an unreachable server every minute; retry failed attempts after 15 minutes.
            ->where(fn ($q) => $q->where('provision_status', '!=', 'failed')->orWhere('updated_at', '<=', now()->subMinutes(15)))
            // An admin can hold off suspension until a date ("do not suspend until").
            ->where(fn ($q) => $q->whereNull('override_suspend_until')->orWhereDate('override_suspend_until', '<', today()))
            ->get();

        foreach ($services as $service) {
            if ($service->remote_id) {
                $service->update(['provision_status' => 'queued']);
                ProvisionService::dispatch($service->id, 'suspend');
            } else {
                // Nothing on a server to suspend (manual product): flag it for an admin.
                $service->update(['status' => 'suspended', 'auto_suspended' => true, 'provision_status' => 'manual_required']);
                app(CustomerMailer::class)->serviceSuspended($service);
            }
        }

        return $services->count();
    }

    /** Keeps any auto-suspended service active until its "do not suspend until" override date passes. */
    private function unsuspendOverridden(): void
    {
        $services = Service::with('product')
            ->where('status', 'suspended')
            ->where('auto_suspended', true)
            ->whereNotNull('override_suspend_until')
            ->whereDate('override_suspend_until', '>=', today())
            ->whereNotIn('provision_status', ['queued', 'running'])
            ->where(fn ($q) => $q->where('provision_status', '!=', 'failed')->orWhere('updated_at', '<=', now()->subMinutes(15)))
            ->get();

        foreach ($services as $service) {
            if ($service->remote_id) {
                $service->update(['provision_status' => 'queued']);
                ProvisionService::dispatch($service->id, 'unsuspend', true, false);
            } else {
                $service->update([
                    'status' => 'active',
                    'auto_suspended' => false,
                    'provision_status' => $service->product?->module ? 'manual_required' : 'none',
                ]);
            }
        }
    }
}
