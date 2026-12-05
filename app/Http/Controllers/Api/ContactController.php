<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\AuditService;
use App\Services\WaResponderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            'type' => ['required', Rule::in([
                Contact::TYPE_GOVERNMENT,
                Contact::TYPE_VENDOR,
                Contact::TYPE_PARTNER,
                Contact::TYPE_INTERNAL,
            ])],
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
            'type' => ['sometimes', 'required', Rule::in([
                Contact::TYPE_GOVERNMENT,
                Contact::TYPE_VENDOR,
                Contact::TYPE_PARTNER,
                Contact::TYPE_INTERNAL,
            ])],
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
}
