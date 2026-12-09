<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyPayment extends Model
{
    protected $fillable = [
        'agency_id',
        'recorded_by',
        'days',
        'amount',
        'paid_at',
        'starts_at',
        'expires_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'amount' => 'float',
            'paid_at' => 'datetime',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
