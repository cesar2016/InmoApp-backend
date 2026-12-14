<?php

namespace App\Models;

use App\Services\UserAgentParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLoginLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'agency_id',
        'user_id',
        'ip_address',
        'user_agent',
        'logged_in_at',
    ];

    protected $appends = ['device'];

    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
        ];
    }

    public function getDeviceAttribute(): array
    {
        return UserAgentParser::parse($this->user_agent);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
