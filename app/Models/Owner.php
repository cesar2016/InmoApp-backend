<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Owner extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'agency_id',
        'first_name',
        'last_name',
        'dni',
        'address',
        'whatsapp',
        'email',
    ];

    public function properties()
    {
        return $this->hasMany(Property::class);
    }
}
