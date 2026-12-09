<?php

namespace App\Models\Concerns;

use App\Models\Agency;
use App\Services\AgencyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToAgency
{
    public static function bootBelongsToAgency(): void
    {
        static::addGlobalScope('agency', function (Builder $builder) {
            $agencyId = app(AgencyContext::class)->id();

            if ($agencyId !== null) {
                $builder->where($builder->getModel()->getTable().'.agency_id', $agencyId);
            }
        });

        static::creating(function (Model $model) {
            $agencyId = app(AgencyContext::class)->id();

            // Si hay contexto activo de request, forzamos siempre su agency_id (evita mass-assignment malicioso)
            if ($agencyId !== null) {
                $model->agency_id = $agencyId;
            }
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function scopeForAgency(Builder $query, int $agencyId): Builder
    {
        return $query->withoutGlobalScope('agency')
            ->where($this->getTable().'.agency_id', $agencyId);
    }
}
