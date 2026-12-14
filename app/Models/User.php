<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\UserAgentParser;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'agency_id', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_AGENCY_ADMIN = 'agency_admin';

    public const ROLE_AGENCY_USER = 'agency_user';

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'banned_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(UserLoginLog::class);
    }

    public function recordLogin(?string $ipAddress = null, ?string $userAgent = null): void
    {
        if (! $this->exists) {
            return;
        }

        $now = now();
        $ip = is_string($ipAddress) && trim($ipAddress) !== '' ? mb_substr(trim($ipAddress), 0, 45) : null;
        $ua = UserAgentParser::normalizeUserAgent($userAgent);

        static::whereKey($this->getKey())->update([
            'last_login_at' => $now,
            'last_login_ip' => $ip,
            'last_login_user_agent' => $ua,
            'last_active_at' => $now,
            'last_active_ip' => $ip,
            'last_active_user_agent' => $ua,
        ]);

        UserLoginLog::create([
            'agency_id' => $this->agency_id,
            'user_id' => $this->getKey(),
            'ip_address' => $ip,
            'user_agent' => $ua,
            'logged_in_at' => $now,
        ]);

        $attributes = [
            'last_login_at' => $now,
            'last_login_ip' => $ip,
            'last_login_user_agent' => $ua,
            'last_active_at' => $now,
            'last_active_ip' => $ip,
            'last_active_user_agent' => $ua,
        ];

        $this->forceFill($attributes);
        $this->syncOriginalAttributes(array_keys($attributes));
    }

    public function recordActivity(?string $ipAddress = null, ?string $userAgent = null, int $throttleSeconds = 60): void
    {
        if (! $this->exists) {
            return;
        }

        $now = now();
        $ip = is_string($ipAddress) && trim($ipAddress) !== '' ? mb_substr(trim($ipAddress), 0, 45) : null;
        $ua = UserAgentParser::normalizeUserAgent($userAgent);

        $needsMetadataBackfill = ($this->last_active_ip === null && $ip !== null)
            || ($this->last_active_user_agent === null && $ua !== null);

        if (
            ! $needsMetadataBackfill
            && $this->last_active_at !== null
            && $this->last_active_at->gt($now->copy()->subSeconds($throttleSeconds))
        ) {
            return;
        }

        $payload = [
            'last_active_at' => $now,
        ];

        if ($ip !== null) {
            $payload['last_active_ip'] = $ip;
        }
        if ($ua !== null) {
            $payload['last_active_user_agent'] = $ua;
        }

        static::whereKey($this->getKey())->update($payload);

        $this->forceFill($payload);
        $this->syncOriginalAttributes(array_keys($payload));
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isAgencyAdmin(): bool
    {
        return $this->role === self::ROLE_AGENCY_ADMIN || $this->isSuperAdmin();
    }
}
