<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Owner;
use App\Models\Property;
use App\Models\Tenant;
use App\Services\AgencyContext;
use App\Services\AiContractParserService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContractController extends Controller
{
    public function index()
    {
        return response()->json(Contract::with(['property.owner', 'tenant.guarantors'])->latest()->get());
    }

    public function store(Request $request, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validated = $request->validate([
            'property_id' => ['nullable', 'required_without:property_data', Rule::exists('properties', 'id')->where('agency_id', $agencyId)],
            'tenant_id' => ['nullable', 'required_without:tenant_data', Rule::exists('tenants', 'id')->where('agency_id', $agencyId)],
            'owner_id' => ['nullable', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
            'property_data' => 'nullable|array',
            'property_data.owner_id' => ['nullable', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
            'tenant_data' => 'nullable|array',
            'owner_data' => 'nullable|array',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent_amount' => 'required|numeric|min:0',
            'increase_frequency_months' => 'required|integer|min:1',
            'temp_file' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($request, $validated, $agencyId) {
            $propertyId = $validated['property_id'] ?? null;
            $tenantId = $validated['tenant_id'] ?? null;

            // 1. Handle Tenant Creation if needed
            if (! $tenantId && $request->has('tenant_data')) {
                $tenantData = $request->tenant_data;
                $dni = trim((string) ($tenantData['dni'] ?? ''));
                $dni = $dni !== '' ? $dni : ('S/D '.Str::upper(Str::random(8)));
                $email = trim((string) ($tenantData['email'] ?? ''));
                $email = $email !== '' ? $email : ('sd.'.Str::lower(Str::random(8)).'@inmo.com');

                $tenant = Tenant::updateOrCreate(
                    ['dni' => $dni],
                    [
                        'first_name' => trim((string) ($tenantData['first_name'] ?? '')) ?: 'S/D',
                        'last_name' => trim((string) ($tenantData['last_name'] ?? '')) ?: 'S/D',
                        'address' => trim((string) ($tenantData['address'] ?? '')) ?: 'S/D',
                        'whatsapp' => trim((string) ($tenantData['whatsapp'] ?? '')) ?: 'S/D',
                        'email' => $email,
                    ]
                );
                $tenantId = $tenant->id;
            }

            $explicitOwnerId = $validated['owner_id'] ?? $request->input('property_data.owner_id');

            // 2. Handle Property & Owner Creation / Linking
            if (! $propertyId && $request->has('property_data')) {
                $ownerId = $this->resolveOwnerId(
                    $explicitOwnerId ? (int) $explicitOwnerId : null,
                    $request->input('owner_data'),
                    true
                );

                $propertyData = Arr::except($request->property_data, ['agency_id']);
                $propertyData['owner_id'] = $ownerId;
                $propertyData['type'] = AiContractParserService::normalizePropertyType($propertyData['type'] ?? null);
                $propertyData['real_estate_id'] = $propertyData['real_estate_id'] ?? ('S/D '.Str::upper(Str::random(8)));
                $propertyData['domain'] = $propertyData['domain'] ?? 'S/D';
                $propertyData['location'] = $propertyData['location'] ?? 'S/D';

                $property = Property::create($propertyData);
                $propertyId = $property->id;
            } elseif ($propertyId) {
                $ownerId = $this->resolveOwnerId(
                    $explicitOwnerId ? (int) $explicitOwnerId : null,
                    $request->input('owner_data'),
                    false
                );

                if ($ownerId !== null) {
                    $property = Property::findOrFail($propertyId);
                    if ((int) $property->owner_id !== $ownerId) {
                        $property->update(['owner_id' => $ownerId]);
                    }
                }
            }

            // 3. Deactivate old active contracts for this property
            Contract::where('property_id', $propertyId)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // 4. Handle File Movement (validando prefijo de agencia contra path traversal / cross-tenant)
            $filePath = null;
            if ($request->filled('temp_file')) {
                $tempPath = $validated['temp_file'];
                $expectedPrefix = "agencies/{$agencyId}/temp_contracts/";
                $disk = config('filesystems.contracts_disk', 'local');

                if (
                    str_starts_with($tempPath, $expectedPrefix) &&
                    ! str_contains($tempPath, '..') &&
                    Storage::disk($disk)->exists($tempPath)
                ) {
                    $fileName = basename($tempPath);
                    $newPath = "agencies/{$agencyId}/contracts/{$fileName}";
                    Storage::disk($disk)->move($tempPath, $newPath);
                    $filePath = $newPath;
                }
            }

            // 5. Create Contract
            $contractData = [
                'property_id' => $propertyId,
                'tenant_id' => $tenantId,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'rent_amount' => $validated['rent_amount'],
                'increase_frequency_months' => $validated['increase_frequency_months'],
                'file_path' => $filePath,
                'is_active' => true,
            ];

            $contract = Contract::create($contractData);

            // 6. Create Guarantors if provided
            if (! empty($request->input('guarantors'))) {
                $tenant = Tenant::find($tenantId);
                foreach ($request->input('guarantors') as $g) {
                    if (! empty($g['first_name'])) {
                        $tenant->guarantors()->create([
                            'first_name' => $g['first_name'],
                            'last_name' => $g['last_name'] ?? null,
                            'dni' => $g['dni'] ?? null,
                            'address' => $g['address'] ?? null,
                            'whatsapp' => $g['whatsapp'] ?? null,
                            'email' => $g['email'] ?? null,
                        ]);
                    }
                }
            }

            return response()->json($contract->load(['property.owner', 'tenant.guarantors']), 201);
        });
    }

    public function show(Contract $contract)
    {
        return response()->json($contract->load(['property.owner', 'tenant.guarantors', 'payments']));
    }

    public function update(Request $request, Contract $contract, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validated = $request->validate([
            'property_id' => ['sometimes', Rule::exists('properties', 'id')->where('agency_id', $agencyId)],
            'tenant_id' => ['sometimes', Rule::exists('tenants', 'id')->where('agency_id', $agencyId)],
            'owner_id' => ['nullable', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
            'owner_data' => 'nullable|array',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date',
            'rent_amount' => 'sometimes|numeric|min:0',
            'increase_frequency_months' => 'sometimes|integer|min:1',
            'last_increase_date' => 'nullable|date',
            'is_active' => 'sometimes|boolean',
        ]);

        $effectiveStart = $validated['start_date'] ?? $contract->start_date;
        $effectiveEnd = $validated['end_date'] ?? $contract->end_date;

        if ($effectiveStart && $effectiveEnd && strtotime((string) $effectiveEnd) <= strtotime((string) $effectiveStart)) {
            throw ValidationException::withMessages([
                'end_date' => ['La fecha de fin debe ser posterior a la fecha de inicio.'],
            ]);
        }

        return DB::transaction(function () use ($request, $contract, $validated) {
            $contractData = Arr::except($validated, ['owner_id', 'owner_data']);
            $targetPropertyId = $contractData['property_id'] ?? $contract->property_id;
            $targetIsActive = array_key_exists('is_active', $contractData)
                ? (bool) $contractData['is_active']
                : (bool) $contract->is_active;

            if ($targetIsActive) {
                Contract::where('property_id', $targetPropertyId)
                    ->where('id', '!=', $contract->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }

            $explicitOwnerId = $validated['owner_id'] ?? null;
            $resolvedOwnerId = $this->resolveOwnerId(
                $explicitOwnerId ? (int) $explicitOwnerId : null,
                $request->input('owner_data'),
                false
            );

            if ($resolvedOwnerId !== null) {
                $property = Property::findOrFail($targetPropertyId);
                if ((int) $property->owner_id !== $resolvedOwnerId) {
                    $property->update(['owner_id' => $resolvedOwnerId]);
                }
            }

            $contract->update($contractData);

            return response()->json($contract->fresh()->load(['property.owner', 'tenant.guarantors']));
        });
    }

    public function destroy(Contract $contract)
    {
        if ($contract->file_path) {
            $disk = config('filesystems.contracts_disk', 'local');
            if (Storage::disk($disk)->exists($contract->file_path)) {
                Storage::disk($disk)->delete($contract->file_path);
            }
        }

        $contract->delete();

        return response()->json(['message' => 'Contract deleted']);
    }

    private function resolveOwnerId(?int $explicitOwnerId, ?array $ownerData, bool $requireIfMissing = false): ?int
    {
        if ($explicitOwnerId) {
            return $explicitOwnerId;
        }

        if (! is_array($ownerData)) {
            return null;
        }

        $firstName = trim((string) ($ownerData['first_name'] ?? ''));
        $lastName = trim((string) ($ownerData['last_name'] ?? ''));
        $dni = trim((string) ($ownerData['dni'] ?? ''));
        $address = trim((string) ($ownerData['address'] ?? ''));
        $whatsapp = trim((string) ($ownerData['whatsapp'] ?? ''));
        $email = trim((string) ($ownerData['email'] ?? ''));

        $hasInput = $firstName !== '' || $lastName !== '' || $dni !== '' || $email !== '';
        if (! $hasInput && ! $requireIfMissing) {
            return null;
        }

        $existingByDni = $dni !== '' ? Owner::where('dni', $dni)->first() : null;

        if ($existingByDni) {
            if ($email !== '' && Owner::where('email', $email)->where('id', '!=', $existingByDni->id)->exists()) {
                throw ValidationException::withMessages([
                    'owner_data.email' => ['Ya existe otro propietario registrado con ese email.'],
                ]);
            }

            $existingByDni->update([
                'first_name' => $firstName !== '' ? $firstName : $existingByDni->first_name,
                'last_name' => $lastName !== '' ? $lastName : $existingByDni->last_name,
                'address' => $address !== '' ? $address : $existingByDni->address,
                'whatsapp' => $whatsapp !== '' ? $whatsapp : $existingByDni->whatsapp,
                'email' => $email !== '' ? $email : $existingByDni->email,
            ]);

            return $existingByDni->id;
        }

        if ($email !== '' && Owner::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'owner_data.email' => ['Ya existe un propietario registrado con ese email.'],
            ]);
        }

        $owner = Owner::create([
            'first_name' => $firstName !== '' ? $firstName : 'S/D',
            'last_name' => $lastName !== '' ? $lastName : 'S/D',
            'dni' => $dni !== '' ? $dni : ('S/D '.Str::upper(Str::random(8))),
            'address' => $address !== '' ? $address : 'S/D',
            'whatsapp' => $whatsapp !== '' ? $whatsapp : 'S/D',
            'email' => $email !== '' ? $email : ('sd.'.Str::lower(Str::random(8)).'@inmo.com'),
        ]);

        return $owner->id;
    }
}
