<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Correspondence;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileStreamController extends Controller
{
    public function showCorrespondenceFile(Request $request, Correspondence $correspondence): StreamedResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Tautan dokumen kedaluwarsa atau tidak valid.');
        }

        $disk = config('correspondence.storage_disk', 'private');
        if (! $correspondence->file_path || ! Storage::disk($disk)->exists($correspondence->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        AuditService::log('document.downloaded', $correspondence, null, [
            'file_path' => $correspondence->file_path,
        ], $request->user()?->id, $request->ip());

        return Storage::disk($disk)->response($correspondence->file_path);
    }

    public function showAttachment(Request $request): StreamedResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Tautan lampiran kedaluwarsa atau tidak valid.');
        }

        $path = base64_decode((string) $request->query('path'), true);
        $disk = config('correspondence.storage_disk', 'private');

        $isSafePrefix = $path && (
            str_starts_with($path, 'incoming/')
            || str_starts_with($path, 'outgoing/')
            || str_starts_with($path, 'follow-ups/')
        );

        if (! $path || str_contains($path, '..') || str_contains($path, "\0") || ! $isSafePrefix || ! Storage::disk($disk)->exists($path)) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        return Storage::disk($disk)->response($path);
    }
}
