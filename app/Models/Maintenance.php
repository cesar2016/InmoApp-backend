<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Maintenance extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'agency_id',
        'property_id',
        'description',
        'cost',
        'date',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
