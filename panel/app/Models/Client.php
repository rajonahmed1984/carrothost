<?php

namespace App\Models;

use App\Support\Currency;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Client extends Authenticatable
{
    use Notifiable;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active'];

    /** Statuses that can sign in. Inactive only means no active service or domain right now. */
    public const CAN_SIGN_IN = ['active', 'inactive'];

    protected $hidden = ['password', 'remember_token', 'login_otp_code', 'login_otp_expires_at', 'support_pin', 'support_pin_expires_at'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'otp_enabled' => 'boolean',
            'login_otp_expires_at' => 'datetime',
            'support_pin_expires_at' => 'datetime',
            'credit_balance' => 'decimal:2',
            'greetings_opt_out_at' => 'datetime',
        ];
    }

    /** New clients are billed in the default currency unless one is chosen. */
    protected static function booted(): void
    {
        static::creating(function (Client $client) {
            if (empty($client->currency)) {
                $client->currency = Currency::default();
            }
        });
    }

    /** What this client is billed in: their prices, invoices, renewals and credit. */
    public function currencyCode(): string
    {
        $code = strtoupper((string) $this->currency);

        return in_array($code, Currency::SUPPORTED, true) ? $code : Currency::BASE;
    }

    /** The key in this client's unsubscribe link. It holds until the account's email changes. */
    public function greetingToken(): string
    {
        return hash_hmac('sha256', "greetings:{$this->id}:".strtolower((string) $this->email), (string) config('app.key'));
    }

    public function greetingUnsubscribeUrl(): string
    {
        return url("greetings/unsubscribe/{$this->id}/{$this->greetingToken()}");
    }

    public function credits(): HasMany
    {
        return $this->hasMany(ClientCredit::class);
    }

    /** Customers always sign in with an emailed code, like staff. */
    public function requiresLoginOtp(): bool
    {
        return true;
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(ClientUser::class);
    }

    public function ownerUser(): HasOne
    {
        return $this->hasOne(ClientUser::class)->where('is_owner', true);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClientSession::class);
    }

    public function supportTokens(): HasMany
    {
        return $this->hasMany(SupportToken::class);
    }

    /** The support PIN while it is still valid. */
    public function activeSupportPin(): ?string
    {
        return $this->support_pin && $this->support_pin_expires_at?->isFuture() ? $this->support_pin : null;
    }
}
