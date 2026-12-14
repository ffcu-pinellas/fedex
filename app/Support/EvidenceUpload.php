<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Shared validation + private-storage helper for claim evidence and support
 * ticket attachments. Accepts photos (jpg/png/webp) and documents
 * (jpg/png/webp/pdf), each up to 10 MB, with separate camera-friendly fields.
 *
 * Forms may send:
 *   photos[]        images only, stored with kind "photo"
 *   documents[]     images or PDF, kind from document_kind (invoice|receipt)
 *   attachments[]   generic images/PDF, kind from attachment_kind (or inferred)
 */
class EvidenceUpload
{
    public const MAX_FILES = 8;

    public const MAX_KB = 10240;

    public const IMAGE_MIMES = 'jpg,jpeg,png,webp';

    public const FILE_MIMES = 'jpg,jpeg,png,webp,pdf';

    public static function rules(): array
    {
        return [
            'photos' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'photos.*' => ['file', 'mimes:' . self::IMAGE_MIMES, 'max:' . self::MAX_KB],
            'documents' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'documents.*' => ['file', 'mimes:' . self::FILE_MIMES, 'max:' . self::MAX_KB],
            'attachments' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'attachments.*' => ['file', 'mimes:' . self::FILE_MIMES, 'max:' . self::MAX_KB],
            'document_kind' => ['nullable', 'in:invoice,receipt'],
            'attachment_kind' => ['nullable', 'in:photo,invoice,receipt'],
        ];
    }

    /**
     * @return array<int, array{file: UploadedFile, kind: string}>
     */
    public static function files(Request $request): array
    {
        $entries = [];

        foreach (self::uploaded($request, 'photos') as $file) {
            $entries[] = ['file' => $file, 'kind' => 'photo'];
        }

        $docKind = in_array($request->input('document_kind'), ['invoice', 'receipt'], true)
            ? (string) $request->input('document_kind')
            : 'invoice';
        foreach (self::uploaded($request, 'documents') as $file) {
            $entries[] = ['file' => $file, 'kind' => $docKind];
        }

        $attKind = in_array($request->input('attachment_kind'), ['photo', 'invoice', 'receipt'], true)
            ? (string) $request->input('attachment_kind')
            : 'photo';
        foreach (self::uploaded($request, 'attachments') as $file) {
            $kind = $attKind;
            if ($kind === 'photo' && (string) $file->getMimeType() === 'application/pdf') {
                $kind = 'invoice';
            }
            $entries[] = ['file' => $file, 'kind' => $kind];
        }

        return array_slice($entries, 0, self::MAX_FILES);
    }

    /**
     * Store the uploaded files on the private local disk and return rows ready
     * to insert into claim_attachments / ticket_attachments.
     *
     * @return array<int, array{path: string, original_name: string, mime: string, size: int, kind: string}>
     */
    public static function store(Request $request, string $directory, string $disk = 'local'): array
    {
        $stored = [];
        foreach (self::files($request) as $entry) {
            $file = $entry['file'];
            $path = $file->store($directory, $disk);
            if (! is_string($path) || $path === '') {
                continue;
            }
            $name = $file->getClientOriginalName() ?: basename($path);
            $stored[] = [
                'path' => $path,
                'original_name' => Str::limit($name, 200, ''),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => (int) $file->getSize(),
                'kind' => $entry['kind'],
            ];
        }

        return $stored;
    }

    /** @return UploadedFile[] */
    private static function uploaded(Request $request, string $key): array
    {
        $value = $request->file($key);
        if ($value instanceof UploadedFile) {
            return [$value];
        }
        if (is_array($value)) {
            return array_values(array_filter($value, fn ($file) => $file instanceof UploadedFile));
        }

        return [];
    }
}
