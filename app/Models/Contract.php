<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Contract extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'agency_id',
        'property_id',
        'tenant_id',
        'start_date',
        'end_date',
        'rent_amount',
        'increase_frequency_months',
        'last_increase_date',
        'is_active',
        'file_path',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
