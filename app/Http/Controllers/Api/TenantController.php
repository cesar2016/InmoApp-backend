<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guarantor;
use App\Models\Tenant;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    public function index(Request $request)
    {
        $query = Tenant::with(['contracts.property', 'guarantors'])->latest();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('dni', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('all')) {
            return response()->json($query->get());
        }

        return response()->json($query->paginate(10));
    }

    public function store(Request $request, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validator = \Validator::make($request->all(), [
            'first_name' => 'required',
            'last_name' => 'required',
            'dni' => ['required', Rule::unique('tenants', 'dni')->where('agency_id', $agencyId)],
            'address' => 'required',
            'whatsapp' => 'required',
            'email' => ['required', 'email', Rule::unique('tenants', 'email')->where('agency_id', $agencyId)],
            'property_id' => ['nullable', Rule::exists('properties', 'id')->where('agency_id', $agencyId)],
            'rent_amount' => 'nullable|numeric|required_with:property_id',
            'start_date' => 'nullable|date|required_with:property_id',
            'end_date' => 'nullable|date|required_with:property_id',
            'increase_frequency_months' => 'nullable|integer',
            'guarantor_ids' => 'nullable|array',
            'guarantor_ids.*' => [Rule::exists('guarantors', 'id')->where('agency_id', $agencyId)],
        ]);

        if ($validator->fails()) {
            \Log::error('Tenant Validation Errors:', $validator->errors()->toArray());

            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        return \DB::transaction(function () use ($validated) {
            $tenantData = Arr::except($validated, ['property_id', 'rent_amount', 'start_date', 'end_date', 'increase_frequency_months', 'guarantor_ids']);
            $tenant = Tenant::create($tenantData);

            if (! empty($validated['guarantor_ids'])) {
                Guarantor::whereIn('id', $validated['guarantor_ids'])->update(['tenant_id' => $tenant->id]);
            }

            if (! empty($validated['property_id'])) {
                $tenant->contracts()->create([
                    'property_id' => $validated['property_id'],
                    'rent_amount' => $validated['rent_amount'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'increase_frequency_months' => $validated['increase_frequency_months'] ?? 6,
                    'is_active' => true,
                ]);
            }

            return response()->json($tenant, 201);
        });
    }

    public function show(Tenant $tenant)
    {
        return response()->json($tenant->load(['contracts.property', 'activeContract.property']));
    }

    public function update(Request $request, Tenant $tenant, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validator = \Validator::make($request->all(), [
            'first_name' => 'sometimes',
            'last_name' => 'sometimes',
            'dni' => ['sometimes', Rule::unique('tenants', 'dni')->where('agency_id', $agencyId)->ignore($tenant->id)],
            'address' => 'sometimes',
            'whatsapp' => 'sometimes',
            'email' => ['sometimes', 'email', Rule::unique('tenants', 'email')->where('agency_id', $agencyId)->ignore($tenant->id)],
            'property_id' => ['nullable', Rule::exists('properties', 'id')->where('agency_id', $agencyId)],
            'rent_amount' => 'nullable|numeric|required_with:property_id',
            'start_date' => 'nullable|date|required_with:property_id',
            'end_date' => 'nullable|date|required_with:property_id',
            'increase_frequency_months' => 'nullable|integer',
            'guarantor_ids' => 'nullable|array',
            'guarantor_ids.*' => [Rule::exists('guarantors', 'id')->where('agency_id', $agencyId)],
        ]);

        if ($validator->fails()) {
            \Log::error('Tenant Update Validation Errors:', $validator->errors()->toArray());

            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        return \DB::transaction(function () use ($validated, $tenant) {
            $tenantData = Arr::except($validated, ['property_id', 'rent_amount', 'start_date', 'end_date', 'increase_frequency_months', 'guarantor_ids']);
            $tenant->update($tenantData);

            if (isset($validated['guarantor_ids'])) {
                // Remove old links
                Guarantor::where('tenant_id', $tenant->id)->update(['tenant_id' => null]);
                // Add new links
                Guarantor::whereIn('id', $validated['guarantor_ids'])->update(['tenant_id' => $tenant->id]);
            }

            if (! empty($validated['property_id'])) {
                $tenant->contracts()->where('is_active', true)->update(['is_active' => false]);

                $tenant->contracts()->create([
                    'property_id' => $validated['property_id'],
                    'rent_amount' => $validated['rent_amount'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'increase_frequency_months' => $validated['increase_frequency_months'] ?? 6,
                    'is_active' => true,
                ]);
            }

            return response()->json($tenant);
        });
    }

    public function destroy(Tenant $tenant)
    {
        $tenant->delete();

        return response()->json(['message' => 'Tenant deleted']);
    }
}
