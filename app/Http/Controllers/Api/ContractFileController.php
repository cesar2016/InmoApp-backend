<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use Illuminate\Support\Facades\Storage;

class ContractFileController extends Controller
{
    public function show(Contract $contract)
    {
        $disk = config('filesystems.contracts_disk', 'local');

        if (! $contract->file_path || ! Storage::disk($disk)->exists($contract->file_path)) {
            return response()->json(['message' => 'Archivo no encontrado'], 404);
        }

        if (in_array($disk, ['r2', 's3'], true)) {
            return Storage::disk($disk)->response($contract->file_path);
        }

        $path = Storage::disk($disk)->path($contract->file_path);

        return response()->file($path);
    }
}
