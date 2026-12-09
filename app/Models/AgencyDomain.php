<?php

namespace App\Models;

use App\Services\AgencyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyDomain extends Model
{
    protected $fillable = [
        'agency_id',
        'domain',
        'is_primary',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AgencyDomain $model) {
            if ($model->domain !== null) {
                $model->domain = AgencyContext::normalizeDomain($model->domain);
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
