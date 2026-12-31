<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Invoice extends Model
{
    protected $guarded = ['id'];

    // The pay link works without a login, so it only leaves the panel through payUrl().
    protected $hidden = ['pay_token'];

    public const PAY_TOKEN_PATTERN = '[A-Za-z0-9]{40}';

    /** The invoice's pay link: anyone holding it can see and pay this invoice without signing in. */
    public function payUrl(): string
    {
        if (! $this->pay_token) {
            $this->resetPayToken();
        }

        return url("pay/{$this->pay_token}");
    }

    /** A new link; the old one stops working. */
    public function resetPayToken(): void
    {
        $this->forceFill(['pay_token' => Str::random(40)])->saveQuietly();
    }

    /**
     * The next panel invoice number: one above the highest plain number at or past the start.
     * Called inside the creating transaction; the row lock keeps two invoices from sharing one.
     */
    public static function nextNumber(): string
    {
        $start = (int) config('billing.invoice_number_start', 10001);
        // MySQL in production; SQLite (the test database) has no REGEXP or UNSIGNED.
        [$digitsOnly, $asNumber] = static::query()->getConnection()->getDriverName() === 'sqlite'
            ? ["number <> '' AND number NOT GLOB '*[^0-9]*'", 'CAST(number AS INTEGER)']
            : ["number REGEXP '^[0-9]+$'", 'CAST(number AS UNSIGNED)'];
        $highest = (int) static::query()
            ->whereRaw($digitsOnly)
            ->whereRaw("{$asNumber} >= ?", [$start])
            ->lockForUpdate()
            ->max(\Illuminate\Support\Facades\DB::raw($asNumber));

        return (string) max($start, $highest + 1);
    }

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'due_date' => 'date:Y-m-d', 'paid_at' => 'datetime'];
    }

    /** Why this invoice can no longer be changed, for error messages. */
    public function lockedReason(): string
    {
        return "Invoice #{$this->number} ".($this->status === 'unpaid' ? 'already has a payment on it' : "is {$this->status}");
    }

    public function scopeUnpaidNotOverdue($query)
    {
        return $query->where('status', 'unpaid')
            ->where(fn ($w) => $w->whereNull('due_date')->orWhereDate('due_date', '>=', today()));
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'unpaid')->whereDate('due_date', '<', today());
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
