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
use Illuminate\Validation\Rule;

class ContractController extends Controller
{
    public function index()
    {
        return response()->json(Contract::with(['property.owner', 'tenant.guarantors'])->get());
    }

    public function store(Request $request, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validated = $request->validate([
            'property_id' => ['nullable', Rule::exists('properties', 'id')->where('agency_id', $agencyId)],
            'tenant_id' => ['nullable', Rule::exists('tenants', 'id')->where('agency_id', $agencyId)],
            'property_data' => 'nullable|array',
            'property_data.owner_id' => ['nullable', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
            'tenant_data' => 'nullable|array',
            'owner_data' => 'nullable|array',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent_amount' => 'required|numeric',
            'increase_frequency_months' => 'required|integer',
            'temp_file' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($request, $validated, $agencyId) {
            $propertyId = $validated['property_id'] ?? null;
            $tenantId = $validated['tenant_id'] ?? null;

            // 1. Handle Tenant Creation if needed
            if (! $tenantId && $request->has('tenant_data')) {
                $tenantData = $request->tenant_data;
                $dni = $tenantData['dni'] ?? ('S/D '.now()->timestamp);

                $tenant = Tenant::updateOrCreate(
                    ['dni' => $dni],
                    [
                        'first_name' => $tenantData['first_name'] ?? 'S/D',
                        'last_name' => $tenantData['last_name'] ?? 'S/D',
                        'address' => $tenantData['address'] ?? 'S/D',
                        'whatsapp' => $tenantData['whatsapp'] ?? 'S/D',
                        'email' => $tenantData['email'] ?? ('sd'.now()->timestamp.'@inmo.com'),
                    ]
                );
                $tenantId = $tenant->id;
            }

            // 2. Handle Property & Owner Creation if needed
            if (! $propertyId && $request->has('property_data')) {
                $ownerId = $request->input('property_data.owner_id');

                if (! $ownerId && $request->has('owner_data')) {
                    $ownerData = $request->owner_data;
                    $dni = $ownerData['dni'] ?? ('S/D '.now()->timestamp);

                    $owner = Owner::updateOrCreate(
                        ['dni' => $dni],
                        [
                            'first_name' => $ownerData['first_name'] ?? 'S/D',
                            'last_name' => $ownerData['last_name'] ?? 'S/D',
                            'address' => $ownerData['address'] ?? 'S/D',
                            'whatsapp' => $ownerData['whatsapp'] ?? 'S/D',
                            'email' => $ownerData['email'] ?? ('sd'.now()->timestamp.'@inmo.com'),
                        ]
                    );
                    $ownerId = $owner->id;
                }

                $propertyData = Arr::except($request->property_data, ['agency_id']);
                $propertyData['owner_id'] = $ownerId;
                $propertyData['type'] = AiContractParserService::normalizePropertyType($propertyData['type'] ?? null);
                $propertyData['real_estate_id'] = $propertyData['real_estate_id'] ?? 'S/D '.now()->timestamp;
                $propertyData['domain'] = $propertyData['domain'] ?? 'S/D';
                $propertyData['location'] = $propertyData['location'] ?? 'S/D';

                $property = Property::create($propertyData);
                $propertyId = $property->id;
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

    public function update(Request $request, Contract $contract)
    {
        $validated = $request->validate([
            'end_date' => 'sometimes|date|after:start_date',
            'rent_amount' => 'sometimes|numeric',
            'increase_frequency_months' => 'sometimes|integer',
            'is_active' => 'sometimes|boolean',
        ]);

        $contract->update($validated);

        return response()->json($contract);
    }

    public function destroy(Contract $contract)
    {
        $contract->delete();

        return response()->json(['message' => 'Contract deleted']);
    }
}
