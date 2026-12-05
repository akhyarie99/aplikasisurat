<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\SystemSetting;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasterConfigController extends Controller
{
    public function classifications(Request $request): JsonResponse
    {
        $query = ClassificationCode::orderBy('code');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('paginate') || $request->has('page')) {
            $perPage = max(5, min(100, (int) $request->query('per_page', 10)));

            return response()->json($query->paginate($perPage));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function storeClassification(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:classification_codes,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'retention_active_years' => ['required', 'integer', 'min:1', 'max:50'],
            'retention_inactive_years' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        $item = ClassificationCode::create($data);
        AuditService::log('classification.created', $item, null, $item->toArray());

        return response()->json(['data' => $item], 201);
    }

    public function updateClassification(Request $request, ClassificationCode $classificationCode): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:50', 'unique:classification_codes,code,' . $classificationCode->id],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'retention_active_years' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'retention_inactive_years' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'is_active' => ['boolean'],
        ]);

        $old = $classificationCode->toArray();
        $classificationCode->update($data);
        AuditService::log('classification.updated', $classificationCode, $old, $classificationCode->fresh()->toArray());

        return response()->json(['data' => $classificationCode->fresh()]);
    }

    public function destroyClassification(ClassificationCode $classificationCode): JsonResponse
    {
        $old = $classificationCode->toArray();
        $classificationCode->delete();
        AuditService::log('classification.deleted', $classificationCode, $old, null);

        return response()->json(['message' => 'Kode klasifikasi berhasil dihapus.']);
    }

    public function templates(): JsonResponse
    {
        return response()->json([
            'data' => LetterTemplate::orderBy('name')->get(),
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', 'unique:letter_templates,code'],
            'header_html' => ['nullable', 'string'],
            'body_template' => ['required', 'string'],
            'footer_html' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $template = LetterTemplate::create($data);
        AuditService::log('template.created', $template, null, $template->toArray());

        return response()->json(['data' => $template], 201);
    }

    public function updateTemplate(Request $request, LetterTemplate $letterTemplate): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:60', 'unique:letter_templates,code,' . $letterTemplate->id],
            'header_html' => ['nullable', 'string'],
            'body_template' => ['sometimes', 'required', 'string'],
            'footer_html' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $old = $letterTemplate->toArray();
        $letterTemplate->update($data);
        AuditService::log('template.updated', $letterTemplate, $old, $letterTemplate->fresh()->toArray());

        return response()->json(['data' => $letterTemplate->fresh()]);
    }

    public function settings(): JsonResponse
    {
        $settings = SystemSetting::all()->mapWithKeys(function (SystemSetting $item) {
            $decoded = json_decode((string) $item->value, true);
            $val = json_last_error() === JSON_ERROR_NONE ? $decoded : $item->value;

            if ($item->key === 'wa_crm_api_key' && is_string($val) && strlen($val) > 8) {
                $val = substr($val, 0, 6) . str_repeat('*', max(4, strlen($val) - 10)) . substr($val, -4);
            }

            return [$item->key => $val];
        });

        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        foreach ($data['settings'] as $key => $value) {
            if ($key === 'wa_crm_api_key' && is_string($value) && str_contains($value, '****')) {
                continue;
            }
            $group = str_starts_with($key, 'wa_') ? 'wa' : (str_starts_with($key, 'agenda_') ? 'agenda' : 'general');
            $setting = SystemSetting::setValue((string) $key, $value, $group);
            AuditService::log('setting.updated', $setting, null, ['key' => $key]);
        }

        return response()->json(['message' => 'Pengaturan sistem berhasil disimpan.']);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::with('user:id,name,email,role')
            ->orderByDesc('id');

        if ($action = $request->query('action')) {
            $query->where('action', 'like', "%{$action}%");
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $perPage = max(5, min(100, (int) $request->query('per_page', 15)));

        return response()->json($query->paginate($perPage));
    }
}
