<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class Guarantor extends Model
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
        'tenant_id',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
