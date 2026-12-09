<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PropertyController extends Controller
{
    public function index(Request $request)
    {
        $query = Property::with(['owner', 'activeContract.tenant'])->latest();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('street', 'like', "%{$search}%")
                    ->orWhere('number', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('real_estate_id', 'like', "%{$search}%")
                    ->orWhereHas('owner', function ($q) use ($search) {
                        $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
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

        $validated = $request->validate([
            'type' => 'required|in:Departamento,Casa,Local,Cochera,Oficina,Otro',
            'listing_type' => 'required|in:Alquiler,Venta,Ambos',
            'real_estate_id' => 'required|string',
            'domain' => 'required|string',
            'street' => 'required|string',
            'number' => 'required|string',
            'floor' => 'nullable|string',
            'dept' => 'nullable|string',
            'location' => 'required|string',
            'owner_id' => ['required', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
        ]);

        $property = Property::create($validated);

        return response()->json($property, 201);
    }

    public function show(Property $property)
    {
        return response()->json($property->load(['owner', 'contracts', 'maintenances']));
    }

    public function update(Request $request, Property $property, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validated = $request->validate([
            'type' => 'sometimes|in:Departamento,Casa,Local,Cochera,Oficina,Otro',
            'listing_type' => 'sometimes|in:Alquiler,Venta,Ambos',
            'real_estate_id' => 'sometimes|string',
            'domain' => 'sometimes|string',
            'street' => 'sometimes|string',
            'number' => 'sometimes|string',
            'floor' => 'nullable|string',
            'dept' => 'nullable|string',
            'location' => 'sometimes|string',
            'owner_id' => ['sometimes', Rule::exists('owners', 'id')->where('agency_id', $agencyId)],
        ]);

        $property->update($validated);

        return response()->json($property);
    }

    public function destroy(Property $property)
    {
        $property->delete();

        return response()->json(['message' => 'Property deleted']);
    }
}
