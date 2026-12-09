<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OwnerController extends Controller
{
    public function index(Request $request)
    {
        $query = Owner::with('properties')->latest();

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('dni', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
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

        $validated = $request->validate([
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'dni' => ['required', 'string', Rule::unique('owners', 'dni')->where('agency_id', $agencyId)],
            'address' => 'required|string',
            'whatsapp' => 'required|string',
            'email' => ['required', 'email', Rule::unique('owners', 'email')->where('agency_id', $agencyId)],
        ]);

        $owner = Owner::create($validated);

        return response()->json($owner, 201);
    }

    public function show(Owner $owner)
    {
        return response()->json($owner->load('properties'));
    }

    public function update(Request $request, Owner $owner, AgencyContext $agencyContext)
    {
        $agencyId = $agencyContext->id();

        $validated = $request->validate([
            'first_name' => 'sometimes|string',
            'last_name' => 'sometimes|string',
            'dni' => ['sometimes', 'string', Rule::unique('owners', 'dni')->where('agency_id', $agencyId)->ignore($owner->id)],
            'address' => 'sometimes|string',
            'whatsapp' => 'sometimes|string',
            'email' => ['sometimes', 'email', Rule::unique('owners', 'email')->where('agency_id', $agencyId)->ignore($owner->id)],
        ]);

        $owner->update($validated);

        return response()->json($owner);
    }

    public function destroy(Owner $owner)
    {
        $owner->delete();

        return response()->json(['message' => 'Owner deleted']);
    }
}
