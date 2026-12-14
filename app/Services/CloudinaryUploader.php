<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CloudinaryUploader
{
    /**
     * Upload a file to Cloudinary.
     *
     * $kind: 'image' or 'audio'. Cloudinary stores audio under the
     * "video" resource type, so 'audio' is mapped to that.
     *
     * Returns: ['url' => ..., 'public_id' => ..., 'duration' => float]
     * Throws RuntimeException on any failure (MarketController catches it
     * and answers with a 502).
     */
    public function upload(UploadedFile $file, string $folder, string $kind = 'image'): array
    {
        try {
            $res = cloudinary()->uploadApi()->upload(
                $file->getRealPath(),
                [
                    'folder' => $folder,
                    'resource_type' => $this->resourceType($kind),
                ]
            );

            return [
                'url' => $res['secure_url'],
                'public_id' => $res['public_id'],
                'duration' => (float) ($res['duration'] ?? 0),
            ];
        } catch (Throwable $e) {
            Log::error('Cloudinary upload failed', [
                'folder' => $folder,
                'kind' => $kind,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('Cloudinary upload failed.', 0, $e);
        }
    }

    /**
     * Delete an asset. Never throws: it is called from cleanup paths, so a
     * failed delete must not break the request.
     */
    public function destroy(?string $publicId, string $kind = 'image'): void
    {
        if (!$publicId) {
            return;
        }

        try {
            cloudinary()->uploadApi()->destroy($publicId, [
                'resource_type' => $this->resourceType($kind),
            ]);
        } catch (Throwable $e) {
            Log::warning('Cloudinary delete failed', [
                'public_id' => $publicId,
                'kind' => $kind,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resourceType(string $kind): string
    {
        return $kind === 'audio' ? 'video' : 'image';
    }
}