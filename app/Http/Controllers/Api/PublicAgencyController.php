<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PublicAgencyController extends Controller
{
    public function show(Request $request, AgencyContext $agencyContext)
    {
        $agency = $agencyContext->get();

        if (! $agency) {
            return response()->json([
                'matched' => false,
                'agency' => [
                    'name' => 'InmoApp',
                    'slug' => null,
                    'logo_url' => null,
                    'primary_color' => '#f97316',
                    'city' => null,
                    'address' => null,
                    'phone' => null,
                    'whatsapp' => null,
                    'email' => null,
                ],
            ]);
        }

        return response()->json([
            'matched' => true,
            'agency' => $agency->toPublicArray(),
        ]);
    }

    public function logo(Agency $agency)
    {
        $disk = config('filesystems.agency_assets_disk', 'public');

        if (
            $agency->logo_path &&
            ! str_starts_with($agency->logo_path, 'http') &&
            ! str_starts_with($agency->logo_path, '/') &&
            Storage::disk($disk)->exists($agency->logo_path)
        ) {
            if (in_array($disk, ['r2', 's3'], true)) {
                return Storage::disk($disk)->response($agency->logo_path);
            }

            return response()->file(Storage::disk($disk)->path($agency->logo_path), [
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        // Fallback persistente desde DB cuando el filesystem del contenedor se reinicia (antes de Cloudflare R2)
        if ($agency->logo_data) {
            $binary = base64_decode($agency->logo_data, true);
            if ($binary !== false) {
                return response($binary, 200, [
                    'Content-Type' => $agency->logo_mime ?: 'image/png',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        return response()->json(['message' => 'Logo no encontrado'], 404);
    }
}
