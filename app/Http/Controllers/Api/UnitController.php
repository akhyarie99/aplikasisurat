<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index(): JsonResponse
    {
        $units = Unit::with(['parent:id,name,code', 'headUser:id,name,email'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $units]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:units,code'],
            'parent_id' => ['nullable', 'exists:units,id'],
            'head_user_id' => ['nullable', 'exists:users,id'],
        ]);

        $unit = Unit::create($data);
        AuditService::log('unit.created', $unit, null, $unit->toArray());

        return response()->json(['data' => $unit->load(['parent:id,name,code', 'headUser:id,name'])], 201);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:50', 'unique:units,code,' . $unit->id],
            'parent_id' => ['nullable', 'exists:units,id'],
            'head_user_id' => ['nullable', 'exists:users,id'],
        ]);

        $old = $unit->toArray();
        $unit->update($data);
        AuditService::log('unit.updated', $unit, $old, $unit->fresh()->toArray());

        return response()->json(['data' => $unit->fresh(['parent:id,name,code', 'headUser:id,name'])]);
    }

    public function destroy(Unit $unit): JsonResponse
    {
        $old = $unit->toArray();
        $unit->delete();
        AuditService::log('unit.deleted', $unit, $old, null);

        return response()->json(['message' => 'Unit berhasil dihapus.']);
    }
}
