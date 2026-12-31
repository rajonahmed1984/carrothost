<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Domain;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Service;
use App\Services\BillingService;
use App\Services\RecordInvoicing;
use App\Models\PaymentAttempt;
use App\Services\CreditService;
use App\Services\CustomerMailer;
use App\Services\InvoiceActions;
use App\Services\SmsService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $page = Invoice::with(['client:id,name,company', 'payments' => fn ($q) => $q->select('id', 'invoice_id', 'gateway', 'amount', 'created_at')->oldest('id')])
            ->when($request->query('q'), fn ($query, $q) => $query->where(fn ($w) => $w
                ->where('number', 'like', "%{$q}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('company', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
            ->when($request->query('status'), fn ($q, $status) => match ($status) {
                'overdue' => $q->overdue(),
                'unpaid' => $q->unpaidNotOverdue(),
                default => $q->where('status', $status),
            })
            ->latest('id')
            ->paginate(25);

        // How it was paid and refunded, named like the invoice page does ("bKash, Account Credit").
        // Refunds are the negative payment rows; the latest one dates the refund.
        $names = fn ($payments) => $payments->pluck('gateway')->unique()
            ->map(fn ($code) => $code === 'credit' ? 'Account Credit' : config("billing.gateways.{$code}.name", $code))
            ->implode(', ') ?: null;
        $page->getCollection()->transform(function (Invoice $invoice) use ($names) {
            $refunds = $invoice->payments->where('amount', '<', 0);

            return [
                ...collect($invoice->toArray())->except('payments')->all(),
                'payment_method' => $names($invoice->payments->where('amount', '>', 0)),
                'refund_method' => $names($refunds),
                'refunded_at' => $refunds->last()?->created_at?->toIso8601String(),
            ];
        });

        return $page;
    }

    public function show(Invoice $invoice, BillingService $billing)
    {
        return $this->detail($invoice, $billing);
    }

    /**
     * "Invoice Selected Items" and the Create Invoice button of a service or domain: one renewal
     * invoice for the picked records of a client, with the period each line covers.
     */
    public function fromRecords(Request $request, RecordInvoicing $invoicing)
    {
        $data = $request->validate([
            'services' => 'sometimes|array|max:50',
            'services.*' => 'integer|distinct|exists:services,id',
            'domains' => 'sometimes|array|max:50',
            'domains.*' => 'integer|distinct|exists:domains,id',
            'mode' => ['required', Rule::in(RecordInvoicing::MODES)],
            'due_date' => 'nullable|date',
            'notify' => 'sometimes|boolean',
            'period_start' => 'nullable|date|required_with:period_end',
            'period_end' => 'nullable|date|required_with:period_start|after_or_equal:period_start',
        ]);

        $invoice = $invoicing->create(
            Service::whereIn('id', $data['services'] ?? [])->get(),
            Domain::whereIn('id', $data['domains'] ?? [])->get(),
            $data['mode'],
            ! empty($data['due_date']) ? Carbon::parse($data['due_date']) : null,
            // An invoice for a renewal already done by hand is not announced unless asked.
            (bool) ($data['notify'] ?? $data['mode'] === 'renewal'),
            ! empty($data['period_start']) ? [Carbon::parse($data['period_start']), Carbon::parse($data['period_end'])] : null,
        );

        return response()->json($invoice->load('items'), 201);
    }

    /** A new pay link for the invoice; the one already shared stops working. */
    public function resetPayLink(Invoice $invoice, BillingService $billing)
    {
        $invoice->resetPayToken();
        ActivityLog::record('invoice.pay_link_reset', $invoice);

        return $this->detail($invoice, $billing);
    }

    /** Add Payment: any gateway, with its own date and fee. Paying in full sets up what the invoice was for. */
    public function pay(Request $request, Invoice $invoice, BillingService $billing)
    {
        $data = $request->validate([
            'transaction_id' => 'required|string|max:191',
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'gateway' => ['sometimes', Rule::in(array_keys(config('billing.gateways')))],
            'date' => 'sometimes|nullable|date|before_or_equal:today',
            'fee' => 'sometimes|nullable|numeric|min:0|max:9999999',
        ]);

        $payment = $billing->recordPayment($invoice, $data['gateway'] ?? 'manual', $data['transaction_id'], number_format((float) $data['amount'], 2, '.', ''));
        $extra = array_filter([
            // A fee left blank is the gateway's own (Settings > Payment Gateways); type 0 for none.
            'fee' => isset($data['fee']) ? number_format((float) $data['fee'], 2, '.', '') : ($payment->wasRecentlyCreated ? Gateway::feeFor($payment->gateway, (string) $payment->amount) : null),
            'created_at' => ! empty($data['date']) && $payment->wasRecentlyCreated ? Carbon::parse($data['date'])->setTimeFrom(now()) : null,
        ], fn ($v) => $v !== null);
        if ($extra) {
            $payment->update($extra);
        }

        return $this->detail($invoice->refresh(), $billing);
    }

    /** Credit tab: put some of the client's credit on this invoice, or take the applied credit back off. */
    public function credit(Request $request, Invoice $invoice, BillingService $billing, CreditService $credits)
    {
        $data = $request->validate(['action' => 'required|in:apply,remove', 'amount' => 'required_if:action,apply|nullable|numeric|min:0.01']);

        if ($invoice->status !== 'unpaid') {
            throw ValidationException::withMessages(['amount' => "Invoice #{$invoice->number} is {$invoice->status}. Credit can only be changed on an unpaid invoice."]);
        }

        if ($data['action'] === 'apply') {
            $used = $credits->applyToInvoice($invoice, number_format((float) $data['amount'], 2, '.', ''));
            if (bccomp($used, '0', 2) <= 0) {
                throw ValidationException::withMessages(['amount' => bccomp((string) $invoice->client->credit_balance, '0', 2) <= 0
                    ? 'No credit was applied: this client has no credit balance.'
                    : "No credit was applied: invoice #{$invoice->number} has nothing left to pay."]);
            }
        } else {
            // Kept on the account: re-applying it would put it straight back on this invoice.
            DB::transaction(fn () => $credits->returnFromInvoice($invoice, applyToInvoices: false));
            ActivityLog::record('invoice.credit_removed', $invoice);
        }

        return $this->detail($invoice->refresh(), $billing);
    }

    /**
     * Records money sent back for one payment, as a negative transaction. The refund itself happens
     * at the gateway or bank; "credit" keeps the money on the client's account instead.
     */
    public function refund(Request $request, Invoice $invoice, BillingService $billing, CreditService $credits)
    {
        $data = $request->validate([
            'payment_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'type' => 'required|in:record,credit',
            'transaction_id' => 'nullable|string|max:191',
        ]);

        $payment = $invoice->payments()->where('amount', '>', 0)->findOrFail($data['payment_id']);
        $amount = number_format((float) $data['amount'], 2, '.', '');

        DB::transaction(function () use ($invoice, $payment, $amount, $data, $credits) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $refunded = $locked->payments()->where('amount', '<', 0)->get()
                ->filter(fn ($p) => ($p->meta['refund_of'] ?? null) === $payment->id)
                ->reduce(fn (string $sum, $p) => bcsub($sum, (string) $p->amount, 2), '0.00');
            $left = bcsub((string) $payment->amount, $refunded, 2);

            if (bccomp($amount, $left, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "Only {$left} of this payment is left to refund."]);
            }

            $locked->payments()->create([
                'gateway' => $data['type'] === 'credit' ? 'credit' : $payment->gateway,
                'transaction_id' => ($data['transaction_id'] ?? null) ?: "REFUND-{$payment->id}-".now()->format('YmdHisv'),
                'amount' => '-'.$amount,
                'currency' => $payment->currency,
                'meta' => ['refund_of' => $payment->id, 'refund' => true],
                'recorded_by' => auth('web')->id(),
            ]);

            if ($data['type'] === 'credit') {
                $credits->add($locked->client, $amount, "Refund from Invoice #{$locked->number} as credit", $locked);
            }

            $net = $locked->payments()->pluck('amount')->reduce(fn (string $sum, $v) => bcadd($sum, (string) $v, 2), '0.00');
            if ($locked->status === 'paid' && bccomp($net, '0', 2) <= 0) {
                $locked->update(['status' => 'refunded']);
            }

            ActivityLog::record('invoice.refunded', $locked, ['amount' => $amount, 'type' => $data['type'], 'payment_id' => $payment->id]);
        });

        return $this->detail($invoice->refresh(), $billing);
    }

    public function notes(Request $request, Invoice $invoice, BillingService $billing)
    {
        $data = $request->validate(['admin_notes' => 'nullable|string|max:20000']);
        $invoice->update(['admin_notes' => $data['admin_notes'] ?: null]);

        return $this->detail($invoice, $billing);
    }

    /** Send Email: one of the invoice emails, again. */
    public function email(Request $request, Invoice $invoice, BillingService $billing, CustomerMailer $mailer)
    {
        $template = $request->validate(['template' => 'required|in:created,reminder,paid'])['template'];

        if ($template === 'paid' && $invoice->status !== 'paid') {
            throw ValidationException::withMessages(['template' => "Invoice #{$invoice->number} is {$invoice->status}, so a payment confirmation cannot be sent. It is only for a paid invoice."]);
        }
        if ($template === 'reminder' && $invoice->status !== 'unpaid') {
            throw ValidationException::withMessages(['template' => "Invoice #{$invoice->number} is {$invoice->status}, so there is nothing to remind about."]);
        }

        $invoice->load('client', 'items');
        match ($template) {
            'created' => $mailer->invoiceCreated($invoice),
            'reminder' => $mailer->invoiceReminder($invoice, $billing->balanceDue($invoice)),
            'paid' => $mailer->paymentReceived($invoice),
        };
        ActivityLog::record("invoice.email.{$template}", $invoice);

        return ['message' => "Email sent to {$invoice->client->email}."];
    }

    private function detail(Invoice $invoice, BillingService $billing): array
    {
        $invoice->load(['client:id,name,company,email,phone,address,city,country,credit_balance,status', 'items', 'payments' => fn ($q) => $q->oldest()]);
        $gatewayName = fn (string $code) => match ($code) {
            'credit' => 'Account Credit',
            default => config("billing.gateways.{$code}.name", $code),
        };
        $creditLines = $invoice->items->filter(fn ($i) => $i->description === 'Credit applied' && (float) $i->amount < 0);

        return [
            ...$invoice->toArray(),
            'subtotal' => $invoice->items->diff($creditLines)->reduce(fn (string $sum, $i) => bcadd($sum, (string) $i->amount, 2), '0.00'),
            'credit_applied' => $creditLines->reduce(fn (string $sum, $i) => bcsub($sum, (string) $i->amount, 2), '0.00'),
            'balance' => $billing->balanceDue($invoice),
            'payments' => $invoice->payments->map(fn ($p) => [
                ...$p->only('id', 'gateway', 'transaction_id', 'amount', 'fee', 'currency', 'created_at'),
                'gateway_name' => $gatewayName($p->gateway),
                'refund_of' => $p->meta['refund_of'] ?? null,
            ]),
            'payment_method' => $invoice->payments->where('amount', '>', 0)->pluck('gateway')->unique()->map($gatewayName)->implode(', ') ?: null,
            'attempts' => PaymentAttempt::where('invoice_id', $invoice->id)->latest('id')->limit(100)->get()
                ->map(fn ($a) => [...$a->only('id', 'reference', 'external_id', 'amount', 'status', 'failure_reason', 'created_at'), 'gateway_name' => $gatewayName($a->gateway)]),
            'gateways' => collect(config('billing.gateways'))->map(fn ($g, $code) => ['code' => $code, 'name' => $g['name']])->values(),
            'company' => ['name' => config('app.name'), 'email' => config('billing.company_email'), 'pay_to' => config('billing.pay_to')],
            // Share Invoice: the pay link, and the client's mobile for a WhatsApp chat straight to them.
            'pay_url' => $invoice->payUrl(),
            'whatsapp_number' => app(SmsService::class)->normalizeMobile($invoice->client?->phone),
        ];
    }

    public function cancel(Invoice $invoice, InvoiceActions $actions)
    {
        if ($invoice->status !== 'unpaid' || $invoice->payments()->exists()) {
            throw ValidationException::withMessages(['invoice' => $invoice->lockedReason().', so it cannot be cancelled. Only an unpaid invoice with no payments can be.']);
        }

        $actions->cancel($invoice);

        return $invoice->refresh();
    }

    /** With Selected on a client's invoice list. */
    public function bulk(Request $request, InvoiceActions $actions)
    {
        $data = $request->validate([
            'invoice_ids' => 'required|array|min:1|max:500',
            'invoice_ids.*' => 'integer',
            'action' => ['required', Rule::in(InvoiceActions::ACTIONS)],
        ]);

        return $actions->run($data['action'], Invoice::whereKey($data['invoice_ids'])->with('client')->orderBy('id')->get());
    }

    /** Edit: the due date and lines of an invoice nothing has been paid on. Credit lines stay as they are. */
    public function update(Request $request, Invoice $invoice)
    {
        if ($invoice->status !== 'unpaid' || $invoice->payments()->exists()) {
            throw ValidationException::withMessages(['invoice' => $invoice->lockedReason().', so it cannot be edited. Only an unpaid invoice with no payments can be.']);
        }

        $data = $request->validate([
            'due_date' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.description' => 'required|string|max:255',
            'items.*.amount' => 'required|numeric|min:0|max:9999999',
        ]);

        DB::transaction(function () use ($invoice, $data) {
            $editable = $invoice->items()->where(fn ($q) => $q->where('description', '!=', 'Credit applied')->orWhere('amount', '>=', 0));
            $kept = collect($data['items'])->pluck('id')->filter()->all();
            (clone $editable)->whereKeyNot($kept)->delete();

            foreach ($data['items'] as $line) {
                $values = ['description' => $line['description'], 'amount' => number_format((float) $line['amount'], 2, '.', '')];
                empty($line['id']) ? $invoice->items()->create($values) : (clone $editable)->whereKey($line['id'])->update($values);
            }

            $total = $invoice->items()->pluck('amount')->reduce(fn (string $sum, $amount) => bcadd($sum, (string) $amount, 2), '0.00');
            if (bccomp($total, '0', 2) < 0) {
                throw ValidationException::withMessages(['items' => 'The lines must add up to at least the credit already applied.']);
            }

            $invoice->update(['due_date' => $data['due_date'], 'total' => $total]);
        });
        ActivityLog::record('invoice.edited', $invoice);

        return $invoice->refresh()->load('items');
    }

    public function destroy(Invoice $invoice, InvoiceActions $actions)
    {
        $actions->delete($invoice);

        return response()->noContent();
    }
}
