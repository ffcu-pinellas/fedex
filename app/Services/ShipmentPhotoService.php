<?php

namespace App\Services;

use App\Models\Shipment;
use App\Models\ShipmentPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * C11 — optional package photos (up to 3, JPG/PNG/WEBP, 5 MB each).
 *
 * Shared by the guest wizard and the signed-in shipping form. Photos are
 * uploaded with the form, stored after the shipment row exists, and recorded
 * in `shipment_photos`. Upload problems are logged and skipped so a bad photo
 * never blocks a shipment.
 */
class ShipmentPhotoService
{
    public const MAX_FILES = 3;

    public const MAX_KB = 20480;

    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Validation rules shared by the guest + account shipping forms. */
    public static function rules(): array
    {
        return [
            'package_photos' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'package_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:' . self::MAX_KB],
        ];
    }

    /**
     * Persist uploaded photos for a shipment.
     *
     * @param  array<int, mixed>  $files  UploadedFile[] from `package_photos`
     * @return array<int, ShipmentPhoto>
     */
    public function store(Shipment $shipment, array $files): array
    {
        $saved = [];
        $disk = Storage::disk('local');
        $files = array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile && $file->isValid()));

        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            try {
                $path = $file->store('shipment-photos/' . $shipment->getKey(), 'local');
                if (! is_string($path) || $path === '') {
                    continue;
                }
                app(ImageThumbnailService::class)->makeForPath($path);

                $saved[] = ShipmentPhoto::create([
                    'shipment_id' => $shipment->getKey(),
                    'path' => $path,
                    'original_name' => Str::limit((string) $file->getClientOriginalName(), 240, ''),
                    'mime' => $file->getMimeType() ?: $file->getClientMimeType(),
                    'size' => (int) $file->getSize(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('package photo upload failed', [
                    'shipment_id' => $shipment->getKey(),
                    'error' => Str::limit($e->getMessage(), 200),
                ]);
            }
        }

        // Keep the legacy single-photo column pointing at the first photo.
        if ($saved !== [] && ! $shipment->package_photo_path) {
            $shipment->forceFill(['package_photo_path' => $saved[0]->path])->save();
        }

        return $saved;
    }
}
