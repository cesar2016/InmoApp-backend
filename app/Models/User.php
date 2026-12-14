<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function recordLogin(): void
    {
        if (! $this->exists) {
            return;
        }

        $now = now();

        static::whereKey($this->getKey())->update([
            'last_login_at' => $now,
            'last_active_at' => $now,
        ]);

        $this->forceFill([
            'last_login_at' => $now,
            'last_active_at' => $now,
        ]);
        $this->syncOriginalAttributes(['last_login_at', 'last_active_at']);
    }

    public function recordActivity(int $throttleSeconds = 60): void
    {
        if (! $this->exists) {
            return;
        }

        $now = now();

        if ($this->last_active_at !== null && $this->last_active_at->gt($now->copy()->subSeconds($throttleSeconds))) {
            return;
        }

        static::whereKey($this->getKey())->update([
            'last_active_at' => $now,
        ]);

        $this->forceFill(['last_active_at' => $now]);
        $this->syncOriginalAttribute('last_active_at');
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
