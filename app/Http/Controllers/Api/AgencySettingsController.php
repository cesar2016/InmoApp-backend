<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AgencySettingsController extends Controller
{
    public function show(AgencyContext $agencyContext)
    {
        $agency = $agencyContext->get();

        return response()->json($agency->load('domains'));
    }

    public function update(Request $request, AgencyContext $agencyContext)
    {
        if (! $request->user()->isAgencyAdmin()) {
            return response()->json([
                'message' => 'Solo un administrador de la inmobiliaria puede modificar la configuración.',
            ], 403);
        }

        $agency = $agencyContext->get();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'city' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:100',
            'whatsapp' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:255',
            'primary_color' => ['nullable', 'string', 'max:20', 'regex:/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/'],
            'commission_rate' => 'sometimes|numeric|min:0|max:100',
            'logo' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:5120',
            'logo_path' => 'nullable|string|max:500',
            'remove_logo' => 'nullable|boolean',
        ]);

        $disk = config('filesystems.agency_assets_disk', 'public');
        $isRemoteDisk = in_array($disk, ['r2', 's3'], true);
        $prefix = "agencies/{$agency->id}/branding/";

        if ($request->boolean('remove_logo')) {
            if ($agency->logo_path && str_starts_with($agency->logo_path, $prefix)) {
                Storage::disk($disk)->delete($agency->logo_path);
            }
            $validated['logo_path'] = null;
            $validated['logo_data'] = null;
            $validated['logo_mime'] = null;
        } elseif ($request->hasFile('logo')) {
            $oldLogo = $agency->logo_path;
            $file = $request->file('logo');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $newPath = $file->storeAs("agencies/{$agency->id}/branding", 'logo_'.time().'.'.$ext, $disk);
            $validated['logo_path'] = $newPath;

            // En discos locales efímeros (ej. Railway antes de activar Cloudflare R2), persistir respaldo en DB
            if (! $isRemoteDisk) {
                $rawBytes = file_get_contents($file->getRealPath());
                $validated['logo_data'] = $rawBytes !== false ? base64_encode($rawBytes) : null;
                $validated['logo_mime'] = $file->getMimeType() ?: 'image/png';
            } else {
                $validated['logo_data'] = null;
                $validated['logo_mime'] = null;
            }

            if ($oldLogo && str_starts_with($oldLogo, $prefix)) {
                Storage::disk($disk)->delete($oldLogo);
            }
        }

        unset($validated['logo'], $validated['remove_logo']);

        $agency->update($validated);

        return response()->json($agency->fresh()->load('domains'));
    }
}
