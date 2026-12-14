<?php

namespace App\Models;

use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Agency extends Model
{
    /** @use HasFactory<AgencyFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'logo_path',
        'logo_data',
        'logo_mime',
        'primary_color',
        'city',
        'address',
        'phone',
        'whatsapp',
        'email',
        'commission_rate',
        'suspended_at',
        'subscription_expires_at',
    ];

    protected $hidden = ['logo_data', 'logo_mime'];

    protected $appends = ['logo_url', 'is_suspended', 'is_subscription_expired', 'is_blocked', 'days_remaining'];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'float',
            'suspended_at' => 'datetime',
            'subscription_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isSubscriptionExpired(): bool
    {
        return $this->subscription_expires_at !== null && $this->subscription_expires_at->isPast();
    }

    public function isBlocked(): bool
    {
        return $this->isSuspended() || $this->isSubscriptionExpired();
    }

    public function getIsSuspendedAttribute(): bool
    {
        return $this->isSuspended();
    }

    public function getIsSubscriptionExpiredAttribute(): bool
    {
        return $this->isSubscriptionExpired();
    }

    public function getIsBlockedAttribute(): bool
    {
        return $this->isBlocked();
    }

    public function getDaysRemainingAttribute(): ?int
    {
        if ($this->subscription_expires_at === null) {
            return null;
        }

        if ($this->subscription_expires_at->isPast()) {
            return 0;
        }

        return (int) max(1, ceil(now()->diffInSeconds($this->subscription_expires_at) / 86400));
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path && ! $this->logo_data) {
            return null;
        }

        // URLs externas, data-URIs o assets públicos del frontend (ej. /client_logo.png)
        if (
            $this->logo_path && (
                str_starts_with($this->logo_path, 'http://') ||
                str_starts_with($this->logo_path, 'https://') ||
                str_starts_with($this->logo_path, 'data:') ||
                str_starts_with($this->logo_path, '/')
            )
        ) {
            return $this->logo_path;
        }

        $disk = config('filesystems.agency_assets_disk', 'public');

        // En discos remotos (Cloudflare R2 / S3), devolvemos la URL pública del bucket/CDN
        if ($this->logo_path && in_array($disk, ['r2', 's3'], true)) {
            return Storage::disk($disk)->url($this->logo_path);
        }

        // En disco local/public, servimos vía endpoint público con versión para evitar caché obsoleta
        $version = $this->updated_at?->timestamp;
        $baseUrl = url('/api/public/agencies/'.$this->id.'/logo');

        return $version ? "{$baseUrl}?v={$version}" : $baseUrl;
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'logo_url' => $this->logo_url,
            'primary_color' => $this->primary_color,
            'city' => $this->city,
            'address' => $this->address,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
        ];
    }

    public function domains(): HasMany
    {
        return $this->hasMany(AgencyDomain::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function latestLoginUser(): HasOne
    {
        return $this->hasOne(User::class)->ofMany(
            ['last_login_at' => 'max', 'id' => 'max'],
            fn ($query) => $query->whereNotNull('last_login_at')
        );
    }

    public function owners(): HasMany
    {
        return $this->hasMany(Owner::class);
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(Guarantor::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(AgencyPayment::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(UserLoginLog::class);
    }
}
