<?php

namespace App\Services;

use App\Models\Agency;

class AgencyContext
{
    private ?Agency $agency = null;

    private ?int $agencyId = null;

    public function set(?Agency $agency): void
    {
        $this->agency = $agency;
        $this->agencyId = $agency?->id;
    }

    public function setId(?int $agencyId): void
    {
        $this->agencyId = $agencyId;
        $this->agency = null;
    }

    public function get(): ?Agency
    {
        if ($this->agency === null && $this->agencyId !== null) {
            $this->agency = Agency::find($this->agencyId);
        }

        return $this->agency;
    }

    public function id(): ?int
    {
        return $this->agencyId;
    }

    public function has(): bool
    {
        return $this->agencyId !== null;
    }

    public function clear(): void
    {
        $this->agency = null;
        $this->agencyId = null;
    }

    /**
     * Normaliza un dominio o URL a hostname en minúsculas sin protocolo, puerto ni "www.".
     */
    public static function normalizeDomain(?string $rawHost): string
    {
        if ($rawHost === null) {
            return '';
        }

        $value = trim($rawHost);
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '://')) {
            $parsed = parse_url($value, PHP_URL_HOST);
            $value = is_string($parsed) ? $parsed : $value;
        } else {
            // Quitar path si vino sin esquema
            $value = explode('/', $value, 2)[0];
            // Quitar puerto si viene host:port
            $value = explode(':', $value, 2)[0];
        }

        $value = strtolower(trim($value, " \t\n\r\0\x0B."));

        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return $value;
    }
}
