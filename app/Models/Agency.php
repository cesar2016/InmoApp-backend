<?php

namespace App\Models;

use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    ];

    protected $hidden = ['logo_data', 'logo_mime'];

    protected $appends = ['logo_url', 'is_suspended'];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'float',
            'suspended_at' => 'datetime',
        ];
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function getIsSuspendedAttribute(): bool
    {
        return $this->isSuspended();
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
}
