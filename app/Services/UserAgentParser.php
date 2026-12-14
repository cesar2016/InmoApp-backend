<?php

namespace App\Services;

use Illuminate\Http\Request;

class UserAgentParser
{
    public static function resolveClientIp(Request $request): ?string
    {
        $cfIp = $request->header('CF-Connecting-IP');
        if (is_string($cfIp) && trim($cfIp) !== '' && filter_var(trim($cfIp), FILTER_VALIDATE_IP)) {
            return trim($cfIp);
        }

        $ip = $request->ip();

        return is_string($ip) && trim($ip) !== '' ? trim($ip) : null;
    }

    public static function normalizeUserAgent(?string $userAgent): ?string
    {
        if (! is_string($userAgent)) {
            return null;
        }

        $trimmed = trim($userAgent);

        return $trimmed !== '' ? mb_substr($trimmed, 0, 1000) : null;
    }

    /**
     * @return array{
     *     device_type: string,
     *     device_label: string,
     *     device_name: string,
     *     os: string,
     *     browser: string,
     *     summary: string
     * }
     */
    public static function parse(?string $userAgent): array
    {
        $ua = self::normalizeUserAgent($userAgent);

        if ($ua === null) {
            return [
                'device_type' => 'unknown',
                'device_label' => 'Desconocido',
                'device_name' => 'Dispositivo desconocido',
                'os' => 'Desconocido',
                'browser' => 'Desconocido',
                'summary' => 'Sin datos de dispositivo',
            ];
        }

        $browser = self::detectBrowser($ua);
        [$deviceType, $deviceLabel, $deviceName, $os] = self::detectDeviceAndOs($ua);

        $summaryParts = [];
        if ($browser !== 'Desconocido') {
            $summaryParts[] = $browser;
        }
        if ($deviceName !== 'Dispositivo desconocido') {
            $summaryParts[] = $deviceName;
        } elseif ($os !== 'Desconocido') {
            $summaryParts[] = $os;
        }

        $summary = count($summaryParts) === 2
            ? "{$summaryParts[0]} en {$summaryParts[1]}"
            : ($summaryParts[0] ?? 'Dispositivo desconocido');

        return [
            'device_type' => $deviceType,
            'device_label' => $deviceLabel,
            'device_name' => $deviceName,
            'os' => $os,
            'browser' => $browser,
            'summary' => $summary,
        ];
    }

    private static function detectBrowser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/Edg(?:A|iOS)?\//i', $ua) => 'Microsoft Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser\//i', $ua) => 'Samsung Internet',
            (bool) preg_match('/CriOS\//i', $ua) => 'Chrome',
            (bool) preg_match('/FxiOS\//i', $ua) => 'Firefox',
            (bool) preg_match('/Firefox\//i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\//i', $ua) && ! preg_match('/Chromium\//i', $ua) => 'Chrome',
            (bool) preg_match('/Chromium\//i', $ua) => 'Chromium',
            (bool) preg_match('/Safari\//i', $ua) && ! preg_match('/Chrome|Chromium|CriOS/i', $ua) => 'Safari',
            (bool) preg_match('/PostmanRuntime/i', $ua) => 'Postman',
            (bool) preg_match('/Insomnia/i', $ua) => 'Insomnia',
            (bool) preg_match('/curl\//i', $ua) => 'cURL',
            default => 'Desconocido',
        };
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private static function detectDeviceAndOs(string $ua): array
    {
        if (preg_match('/iPad/i', $ua)) {
            return ['tablet', 'Tablet', 'iPad', 'iPadOS'];
        }

        if (preg_match('/iPhone/i', $ua)) {
            return ['mobile', 'Móvil', 'iPhone', 'iOS'];
        }

        if (preg_match('/iPod/i', $ua)) {
            return ['mobile', 'Móvil', 'iPod', 'iOS'];
        }

        if (preg_match('/Android/i', $ua)) {
            $isMobile = (bool) preg_match('/Mobile/i', $ua);
            $model = self::extractAndroidModel($ua);

            if ($isMobile) {
                $name = $model ? "Android ({$model})" : 'Celular Android';

                return ['mobile', 'Móvil', $name, 'Android'];
            }

            $name = $model ? "Tablet Android ({$model})" : 'Tablet Android';

            return ['tablet', 'Tablet', $name, 'Android'];
        }

        if (preg_match('/CrOS/i', $ua)) {
            return ['desktop', 'Escritorio', 'Chromebook', 'ChromeOS'];
        }

        if (preg_match('/Windows NT/i', $ua)) {
            return ['desktop', 'Escritorio', 'PC Windows', 'Windows'];
        }

        if (preg_match('/Macintosh|Mac OS X/i', $ua)) {
            return ['desktop', 'Escritorio', 'Mac', 'macOS'];
        }

        if (preg_match('/Linux|X11/i', $ua)) {
            return ['desktop', 'Escritorio', 'PC Linux', 'Linux'];
        }

        if (preg_match('/bot|crawl|spider|slurp/i', $ua)) {
            return ['bot', 'Bot', 'Bot automatizado', 'Desconocido'];
        }

        if (preg_match('/PostmanRuntime|Insomnia|curl\//i', $ua)) {
            return ['desktop', 'Cliente API', 'Cliente API', 'Desconocido'];
        }

        return ['unknown', 'Desconocido', 'Dispositivo desconocido', 'Desconocido'];
    }

    private static function extractAndroidModel(string $ua): ?string
    {
        if (preg_match('/Android[^;]*;\s*([^;)]+?)\s+Build\//i', $ua, $matches)) {
            $model = trim($matches[1]);
            // Ignorar token genérico "K" del User-Agent reducido de Chrome
            if ($model !== '' && strtoupper($model) !== 'K' && strlen($model) >= 2 && strlen($model) <= 50) {
                return $model;
            }
        }

        return null;
    }
}
