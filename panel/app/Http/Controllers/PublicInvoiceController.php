<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\PaymentService;
use Illuminate\Http\Request;

/**
 * An invoice's pay link (/pay/{token}): the invoice and its payment buttons, with no login.
 * Whoever holds the link sees what a printed copy shows, never the client's email, phone or account.
 */
class PublicInvoiceController extends Controller
{
    public function show(string $token, PaymentService $payments)
    {
        $invoice = $this->invoice($token);
        $unpaid = $invoice->status === 'unpaid';
        $methods = $unpaid ? PaymentService::customerMethods() : ['gateways' => [], 'payment_instructions' => null];

        return [
            ...$invoice->only('number', 'status', 'currency', 'total', 'due_date', 'paid_at', 'created_at'),
            'balance' => $payments->balance($invoice),
            'pay_to' => config('billing.pay_to'),
            'company' => ['name' => config('app.name'), 'email' => config('billing.company_email')],
            'client' => $invoice->client->only('name', 'company', 'address', 'city', 'country'),
            'items' => $invoice->items()->get(['id', 'description', 'amount', 'kind']),
            'payments' => $invoice->payments()->oldest()->get(['id', 'gateway', 'transaction_id', 'amount', 'created_at'])
                ->map(fn ($payment) => [...$payment->toArray(), 'gateway_name' => config("billing.gateways.{$payment->gateway}.name", $payment->gateway)]),
            'payment_instructions' => $methods['payment_instructions'],
            'gateways' => $methods['gateways'],
        ];
    }

    public function pay(Request $request, string $token, PaymentService $payments)
    {
        $data = $request->validate(['gateway' => 'required|string']);

        return ['redirect_url' => $payments->begin($this->invoice($token), $data['gateway'], viaLink: true)];
    }

    private function invoice(string $token): Invoice
    {
        return Invoice::where('pay_token', $token)->with('client')->firstOrFail();
    }
}
