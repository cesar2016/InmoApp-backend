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
        if (! $agency->logo_path || str_starts_with($agency->logo_path, 'http') || str_starts_with($agency->logo_path, '/')) {
            return response()->json(['message' => 'Logo no disponible en disco local'], 404);
        }

        $disk = config('filesystems.agency_assets_disk', 'public');
        if (! Storage::disk($disk)->exists($agency->logo_path)) {
            return response()->json(['message' => 'Logo no encontrado'], 404);
        }

        if (in_array($disk, ['r2', 's3'], true)) {
            return Storage::disk($disk)->response($agency->logo_path);
        }

        return response()->file(Storage::disk($disk)->path($agency->logo_path));
    }
}
