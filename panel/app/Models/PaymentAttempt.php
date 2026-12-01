<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'charge_amount' => 'decimal:2', 'via_link' => 'boolean'];
    }

    /** Where the customer lands after the gateway: the pay link they came from, or the invoice in the client area. */
    public function returnPath(string $outcome): string
    {
        $token = $this->via_link ? $this->invoice?->pay_token : null;

        return ($token ? "/pay/{$token}" : "/invoices/{$this->invoice_id}")."?payment={$outcome}";
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
