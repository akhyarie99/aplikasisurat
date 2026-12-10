<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgendaSequence;
use App\Models\AuditLog;
use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\SystemSetting;
use App\Services\AgendaNumberService;
use App\Services\AuditService;
use App\Services\OutgoingPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

    public function letterhead(OutgoingPdfService $pdf): JsonResponse
    {
        $cfg = $pdf->getLetterheadConfig();
        $logoUrl = ! empty($cfg['logo_filename'])
            ? url('/branding/logo/' . basename($cfg['logo_filename']))
            : null;
        $bannerUrl = ! empty($cfg['banner_filename'])
            ? url('/branding/logo/' . basename($cfg['banner_filename']))
            : null;

        return response()->json([
            'data' => array_merge($cfg, [
                'logo_url' => $logoUrl,
                'banner_url' => $bannerUrl,
            ]),
        ]);
    }

    public function updateLetterhead(Request $request, OutgoingPdfService $pdf): JsonResponse
    {
        $data = $request->validate([
            'show_header' => ['nullable', 'boolean'],
            'header_mode' => ['nullable', 'in:builder,image'],
            'banner' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_banner' => ['nullable', 'boolean'],
            'banner_bottom_border' => ['nullable', 'in:none,solid,double'],
            'show_logo' => ['nullable', 'boolean'],
            'org_parent' => ['nullable', 'string', 'max:255'],
            'org_name' => ['nullable', 'string', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'contact_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'show_hijri_date' => ['nullable', 'boolean'],
            'underline_letter_number' => ['nullable', 'boolean'],
            'underline_subject' => ['nullable', 'boolean'],
            'underline_hijri_date' => ['nullable', 'boolean'],
            'border_style' => ['nullable', 'in:double,solid,none'],
            'show_footer' => ['nullable', 'boolean'],
            'footer_align' => ['nullable', 'in:right,left,center,two_column'],
            'footer_place_date' => ['nullable', 'string', 'max:120'],
            'footer_title' => ['nullable', 'string', 'max:120'],
            'footer_signer_role' => ['nullable', 'string', 'max:150'],
            'footer_signer_name' => ['nullable', 'string', 'max:150'],
            'footer_left_title' => ['nullable', 'string', 'max:120'],
            'footer_left_role' => ['nullable', 'string', 'max:150'],
            'footer_left_name' => ['nullable', 'string', 'max:150'],
            'footer_note' => ['nullable', 'string', 'max:255'],
            'qr_position' => ['nullable', 'in:beside_ttd,bottom'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $current = $pdf->getLetterheadConfig();
        $headerMode = (string) ($data['header_mode'] ?? ($current['header_mode'] ?? 'builder'));
        if ($headerMode === 'builder' && trim((string) ($data['org_name'] ?? '')) === '' && ! $request->hasFile('banner')) {
            return response()->json([
                'message' => 'Nama Instansi / Sekolah wajib diisi pada mode Susun Kop.',
                'errors' => ['org_name' => ['Nama Instansi wajib diisi.']],
            ], 422);
        }

        $logoFilename = $current['logo_filename'] ?? null;
        $bannerFilename = $current['banner_filename'] ?? null;

        if ($request->boolean('remove_logo')) {
            $brandLogo = SystemSetting::getValue('org_logo_filename');
            if ($logoFilename && $logoFilename !== $brandLogo && Storage::disk('local')->exists('branding/' . $logoFilename)) {
                Storage::disk('local')->delete('branding/' . $logoFilename);
            }
            $logoFilename = null;
        }

        if ($request->hasFile('logo')) {
            $brandLogo = SystemSetting::getValue('org_logo_filename');
            if ($logoFilename && $logoFilename !== $brandLogo && Storage::disk('local')->exists('branding/' . $logoFilename)) {
                Storage::disk('local')->delete('branding/' . $logoFilename);
            }
            $ext = $request->file('logo')->getClientOriginalExtension() ?: 'png';
            $logoFilename = 'kop-' . Str::random(10) . '.' . $ext;
            $request->file('logo')->storeAs('branding', $logoFilename, 'local');
        }

        if ($request->boolean('remove_banner')) {
            if ($bannerFilename && Storage::disk('local')->exists('branding/' . $bannerFilename)) {
                Storage::disk('local')->delete('branding/' . $bannerFilename);
            }
            $bannerFilename = null;
        }

        if ($request->hasFile('banner')) {
            if ($bannerFilename && Storage::disk('local')->exists('branding/' . $bannerFilename)) {
                Storage::disk('local')->delete('branding/' . $bannerFilename);
            }
            $ext = $request->file('banner')->getClientOriginalExtension() ?: 'png';
            $bannerFilename = 'kop-banner-' . Str::random(10) . '.' . $ext;
            $request->file('banner')->storeAs('branding', $bannerFilename, 'local');
        }

        $updated = [
            'show_header' => $request->has('show_header') ? filter_var($request->input('show_header'), FILTER_VALIDATE_BOOL) : ($current['show_header'] ?? true),
            'header_mode' => $headerMode,
            'banner_filename' => $bannerFilename,
            'banner_bottom_border' => (string) ($data['banner_bottom_border'] ?? ($current['banner_bottom_border'] ?? 'none')),
            'show_logo' => $request->has('show_logo') ? filter_var($request->input('show_logo'), FILTER_VALIDATE_BOOL) : ($current['show_logo'] ?? true),
            'logo_filename' => $logoFilename,
            'org_parent' => (string) ($data['org_parent'] ?? ''),
            'org_name' => (string) (($data['org_name'] ?? '') !== '' ? $data['org_name'] : ($current['org_name'] ?? '')),
            'address_line' => (string) ($data['address_line'] ?? ''),
            'contact_line' => (string) ($data['contact_line'] ?? ''),
            'city' => (string) ($data['city'] ?? ($current['city'] ?? '')),
            'show_hijri_date' => $request->has('show_hijri_date') ? filter_var($request->input('show_hijri_date'), FILTER_VALIDATE_BOOL) : ($current['show_hijri_date'] ?? false),
            'underline_letter_number' => $request->has('underline_letter_number') ? filter_var($request->input('underline_letter_number'), FILTER_VALIDATE_BOOL) : ($current['underline_letter_number'] ?? false),
            'underline_subject' => $request->has('underline_subject') ? filter_var($request->input('underline_subject'), FILTER_VALIDATE_BOOL) : ($current['underline_subject'] ?? false),
            'underline_hijri_date' => $request->has('underline_hijri_date') ? filter_var($request->input('underline_hijri_date'), FILTER_VALIDATE_BOOL) : ($current['underline_hijri_date'] ?? false),
            'border_style' => (string) ($data['border_style'] ?? 'double'),
            'show_footer' => $request->has('show_footer') ? filter_var($request->input('show_footer'), FILTER_VALIDATE_BOOL) : ($current['show_footer'] ?? true),
            'footer_align' => (string) ($data['footer_align'] ?? 'right'),
            'footer_place_date' => (string) ($data['footer_place_date'] ?? ''),
            'footer_title' => (string) ($data['footer_title'] ?? ''),
            'footer_signer_role' => (string) ($data['footer_signer_role'] ?? ''),
            'footer_signer_name' => (string) ($data['footer_signer_name'] ?? ''),
            'footer_left_title' => (string) ($data['footer_left_title'] ?? ''),
            'footer_left_role' => (string) ($data['footer_left_role'] ?? ''),
            'footer_left_name' => (string) ($data['footer_left_name'] ?? ''),
            'footer_note' => (string) ($data['footer_note'] ?? ''),
            'qr_position' => (string) ($data['qr_position'] ?? ($current['qr_position'] ?? 'beside_ttd')),
        ];

        $setting = SystemSetting::setValue('letterhead_config', $updated, 'branding');
        AuditService::log('letterhead.updated', $setting, null, ['org_name' => $updated['org_name'], 'header_mode' => $updated['header_mode']]);

        return $this->letterhead($pdf);
    }

    public function templates(Request $request): JsonResponse
    {
        $query = LetterTemplate::orderBy('name');
        if (! $request->boolean('all')) {
            $query->where('is_active', true);
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', 'unique:letter_templates,code'],
            'header_html' => ['nullable', 'string'],
            'show_header' => ['boolean'],
            'use_global_header' => ['boolean'],
            'body_template' => ['required', 'string'],
            'footer_html' => ['nullable', 'string'],
            'show_footer' => ['boolean'],
            'use_global_footer' => ['boolean'],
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
            'show_header' => ['boolean'],
            'use_global_header' => ['boolean'],
            'body_template' => ['sometimes', 'required', 'string'],
            'footer_html' => ['nullable', 'string'],
            'show_footer' => ['boolean'],
            'use_global_footer' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $old = $letterTemplate->toArray();
        $letterTemplate->update($data);
        AuditService::log('template.updated', $letterTemplate, $old, $letterTemplate->fresh()->toArray());

        return response()->json(['data' => $letterTemplate->fresh()]);
    }

    public function destroyTemplate(LetterTemplate $letterTemplate): JsonResponse
    {
        $old = $letterTemplate->toArray();
        $letterTemplate->delete();
        AuditService::log('template.deleted', $letterTemplate, $old, null);

        return response()->json(['message' => 'Template surat berhasil dihapus.']);
    }

    public function settings(): JsonResponse
    {
        $defaults = [
            'sla_reminders_enabled' => true,
            'sla_escalate_to_leader' => true,
            'sla_max_escalation_level' => 3,
        ];

        $settings = SystemSetting::all()->mapWithKeys(function (SystemSetting $item) {
            $decoded = json_decode((string) $item->value, true);
            $val = json_last_error() === JSON_ERROR_NONE ? $decoded : $item->value;

            if ($item->key === 'wa_crm_api_key' && is_string($val) && strlen($val) > 8) {
                $val = substr($val, 0, 6) . str_repeat('*', max(4, strlen($val) - 10)) . substr($val, -4);
            }

            return [$item->key => $val];
        });

        return response()->json(['data' => array_merge($defaults, $settings->toArray())]);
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
            if (in_array($key, ['sla_reminders_enabled', 'sla_escalate_to_leader'], true)) {
                $value = filter_var($value, FILTER_VALIDATE_BOOL);
            } elseif ($key === 'sla_max_escalation_level') {
                $value = max(0, min(20, (int) $value));
            }
            $group = match (true) {
                str_starts_with($key, 'wa_') => 'wa',
                str_starts_with($key, 'agenda_') => 'agenda',
                str_starts_with($key, 'sla_') => 'sla',
                default => 'general',
            };
            $setting = SystemSetting::setValue((string) $key, $value, $group);
            AuditService::log('setting.updated', $setting, null, ['key' => $key]);
        }

        return response()->json(['message' => 'Pengaturan sistem berhasil disimpan.']);
    }

    public function agendaStatus(Request $request, AgendaNumberService $agenda): JsonResponse
    {
        $status = $agenda->getSequenceStatus();
        $user = $request->user();
        $canViewSecret = $user->hasRole(['super_admin', 'tu', 'sekretaris', 'pimpinan']);

        if (! $canViewSecret) {
            foreach (['incoming', 'outgoing'] as $kind) {
                if (($status[$kind]['latest_letter']['priority'] ?? null) === 'rahasia') {
                    $status[$kind]['latest_letter']['subject'] = '[Dokumen Rahasia]';
                    $status[$kind]['latest_letter']['recipient'] = '[Terbatas]';
                }
            }
        }

        return response()->json(['data' => $status]);
    }

    public function updateAgendaCounter(Request $request, AgendaNumberService $agenda): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:incoming,outgoing'],
            'mode' => ['nullable', 'in:auto,manual'],
            'last_number' => ['required', 'integer', 'min:0', 'max:999999'],
            'format' => ['nullable', 'string', 'max:120'],
        ]);

        if (! empty($data['mode'])) {
            $modeKey = $data['type'] === 'outgoing' ? 'agenda_mode_outgoing' : 'agenda_mode_incoming';
            SystemSetting::setValue($modeKey, $data['mode'], 'agenda');
        }

        if (! empty($data['format'])) {
            $settingKey = $data['type'] === 'outgoing' ? 'agenda_format_outgoing' : 'agenda_format_incoming';
            SystemSetting::setValue($settingKey, trim($data['format']), 'agenda');
        }

        $updated = $agenda->setCounter($data['type'], (int) $data['last_number']);
        $sequenceModel = AgendaSequence::where('sequence_key', $updated['sequence_key'])->first();
        AuditService::log('agenda_counter.updated', $sequenceModel, null, [
            'type' => $data['type'],
            'mode' => $updated['mode'],
            'last_number' => (int) $data['last_number'],
            'sequence_key' => $updated['sequence_key'],
        ]);

        return response()->json([
            'message' => 'Nomor urut terakhir berhasil diperbarui.',
            'data' => $agenda->getSequenceStatus(),
        ]);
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
