<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One sending of a greeting template to the clients, with the wording it went out with. */
class Greeting extends Model
{
    protected $guarded = ['id'];

    public function recipients(): HasMany
    {
        return $this->hasMany(GreetingRecipient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
