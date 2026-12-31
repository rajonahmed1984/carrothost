<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Domain extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['epp_code'];

    protected function casts(): array
    {
        return [
            'epp_code' => 'encrypted',
            'auto_renew' => 'boolean',
            'nameservers' => 'array',
            'recurring_amount' => 'decimal:2',
            'first_payment_amount' => 'decimal:2',
            'registrar_lock' => 'boolean',
            'dns_management' => 'boolean',
            'email_forwarding' => 'boolean',
            'id_protection' => 'boolean',
            'expires_at' => 'date:Y-m-d',
            'registered_at' => 'date:Y-m-d',
            'next_due_date' => 'date:Y-m-d',
            'renewal_invoiced_for' => 'date:Y-m-d',
            'registrar_synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Domain $domain) {
            $domain->registered_at ??= today();
        });
    }

    /** Hostnames that pass this are accepted for a domain or nameserver. */
    public const NAME_PATTERN = '/^([a-z0-9-]+\.)+[a-z]{2,}$/i';

    /** @return list<string> the nameservers set in Admin > Settings > Domains */
    public static function defaultNameservers(): array
    {
        return array_values(array_filter(config('billing.domains.nameservers', [])));
    }

    /** The price to renew for this many years: the renewal price for the usual term, else that price per year. */
    public function renewalPrice(int $years): string
    {
        $own = max(1, (int) $this->years);
        $amount = (string) $this->recurring_amount;

        return $years === $own ? bcadd($amount, '0', 2) : bcmul(bcdiv($amount, (string) $own, 2), (string) $years, 2);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** The oldest unpaid invoice billing for this domain, named in messages about why something is blocked. */
    public function unpaidInvoice(): ?Invoice
    {
        return Invoice::where('status', 'unpaid')->whereHas('items', fn ($q) => $q->where('domain_id', $this->id))->orderBy('due_date')->first();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(DomainReminder::class);
    }
}
