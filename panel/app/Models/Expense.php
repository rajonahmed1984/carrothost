<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORIES = [
        'salary' => 'Salary & Staff',
        'office' => 'Office & Rent',
        'marketing' => 'Marketing & Ads',
        'software' => 'Software & Licenses',
        'utility' => 'Utilities & Internet',
        'tax' => 'Tax & Compliance',
        'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'incurred_on' => 'date:Y-m-d',
        ];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
