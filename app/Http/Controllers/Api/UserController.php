<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::with('unit:id,name,code')->orderBy('name');

        if ($role = $request->query('role')) {
            $query->where('role', $role);
        }

        if ($unitId = $request->query('unit_id')) {
            $query->where('unit_id', $unitId);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function options(Request $request): JsonResponse
    {
        $query = User::query()
            ->select(['id', 'name', 'email', 'role', 'unit_id', 'phone'])
            ->with('unit:id,name,code')
            ->where('is_active', true)
            ->orderBy('name');

        if ($role = $request->query('role')) {
            $roles = array_filter(explode(',', $role));
            $query->whereIn('role', $roles);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
            'unit_id' => ['nullable', 'exists:units,id'],
            'is_active' => ['boolean'],
        ]);

        $user = User::create($data);
        AuditService::log('user.created', $user, null, $user->only(['id', 'name', 'email', 'role', 'unit_id', 'is_active']));

        return response()->json(['data' => $user->load('unit:id,name,code')], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['sometimes', 'required', Rule::in(User::ROLES)],
            'unit_id' => ['nullable', 'exists:units,id'],
            'is_active' => ['boolean'],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $old = $user->only(['name', 'email', 'phone', 'role', 'unit_id', 'is_active']);
        $user->update($data);
        AuditService::log('user.updated', $user, $old, $user->only(['name', 'email', 'phone', 'role', 'unit_id', 'is_active']));

        return response()->json(['data' => $user->fresh('unit:id,name,code')]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Tidak dapat menghapus akun Anda sendiri.'], 422);
        }

        $hasHistory = $user->createdCorrespondences()->exists()
            || $user->sentDispositions()->exists()
            || $user->receivedDispositions()->exists()
            || $user->approvalSteps()->exists();

        if ($hasHistory) {
            return response()->json([
                'message' => 'Pengguna memiliki riwayat surat/disposisi. Gunakan Edit lalu nonaktifkan status aktifnya.',
            ], 422);
        }

        $old = $user->only(['id', 'name', 'email', 'role']);
        $user->delete();
        AuditService::log('user.deleted', $user, $old, null);

        return response()->json(['message' => 'Pengguna berhasil dihapus.']);
    }
}
