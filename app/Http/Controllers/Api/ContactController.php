<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\WaResponderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Contact::query()->orderBy('name');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('organization', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($request->boolean('paginate') || $request->has('page')) {
            $perPage = max(5, min(100, (int) $request->query('per_page', 10)));

            return response()->json($query->paginate($perPage));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'type' => ['required', Rule::in(Contact::categoryValues())],
            'address' => ['nullable', 'string'],
        ]);

        $contact = Contact::create($data);

        if ($contact->phone && class_exists(WaResponderService::class)) {
            app(WaResponderService::class)->syncContact($contact);
        }

        AuditService::log('contact.created', $contact, null, $contact->toArray());

        return response()->json(['data' => $contact->fresh()], 201);
    }

    public function update(Request $request, Contact $contact): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(Contact::categoryValues())],
            'address' => ['nullable', 'string'],
        ]);

        $old = $contact->toArray();
        $contact->update($data);

        if ($contact->phone && ! $contact->wa_crm_contact_id && class_exists(WaResponderService::class)) {
            app(WaResponderService::class)->syncContact($contact);
        }

        AuditService::log('contact.updated', $contact, $old, $contact->fresh()->toArray());

        return response()->json(['data' => $contact->fresh()]);
    }

    public function destroy(Contact $contact): JsonResponse
    {
        $old = $contact->toArray();
        $contact->delete();
        AuditService::log('contact.deleted', $contact, $old, null);

        return response()->json(['message' => 'Kontak berhasil dihapus.']);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Contact::categories()]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'value' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9_-]+$/'],
        ]);

        $label = trim($data['label']);
        $value = trim((string) ($data['value'] ?? ''));
        if ($value === '') {
            $value = substr(Str::slug($label, '_'), 0, 30);
        }

        if ($value === '') {
            return response()->json(['message' => 'Nama kategori tidak valid.'], 422);
        }

        $categories = Contact::categories();
        foreach ($categories as $cat) {
            if ($cat['value'] === $value || mb_strtolower($cat['label']) === mb_strtolower($label)) {
                return response()->json(['message' => 'Kategori sudah ada.'], 422);
            }
        }

        $categories[] = ['value' => $value, 'label' => $label];
        $setting = SystemSetting::setValue('contact_categories', $categories, 'contacts');
        AuditService::log('contact_category.created', $setting, null, ['value' => $value, 'label' => $label]);

        return response()->json(['data' => $categories], 201);
    }

    public function updateCategory(Request $request, string $value): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:50'],
        ]);

        $label = trim($data['label']);
        $categories = Contact::categories();
        $foundIndex = null;

        foreach ($categories as $idx => $cat) {
            if ($cat['value'] === $value) {
                $foundIndex = $idx;
            } elseif (mb_strtolower($cat['label']) === mb_strtolower($label)) {
                return response()->json(['message' => 'Nama kategori sudah dipakai oleh kategori lain.'], 422);
            }
        }

        if ($foundIndex === null) {
            return response()->json(['message' => 'Kategori tidak ditemukan.'], 404);
        }

        $old = $categories[$foundIndex];
        $categories[$foundIndex]['label'] = $label;
        $setting = SystemSetting::setValue('contact_categories', array_values($categories), 'contacts');
        AuditService::log('contact_category.updated', $setting, $old, $categories[$foundIndex]);

        return response()->json(['data' => array_values($categories)]);
    }

    public function destroyCategory(string $value): JsonResponse
    {
        $categories = Contact::categories();
        $target = null;
        $remaining = [];

        foreach ($categories as $cat) {
            if ($cat['value'] === $value) {
                $target = $cat;
            } else {
                $remaining[] = $cat;
            }
        }

        if ($target === null) {
            return response()->json(['message' => 'Kategori tidak ditemukan.'], 404);
        }

        if (count($remaining) === 0) {
            return response()->json(['message' => 'Minimal harus tersisa 1 kategori kontak.'], 422);
        }

        $usedCount = Contact::where('type', $value)->count();
        if ($usedCount > 0) {
            return response()->json([
                'message' => "Kategori \"{$target['label']}\" masih dipakai oleh {$usedCount} kontak. Ubah tipe kontak tersebut terlebih dahulu.",
            ], 422);
        }

        $setting = SystemSetting::setValue('contact_categories', $remaining, 'contacts');
        AuditService::log('contact_category.deleted', $setting, $target, null);

        return response()->json(['data' => $remaining]);
    }
}
