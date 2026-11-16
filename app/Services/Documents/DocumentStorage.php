<?php

namespace App\Services\Documents;

use Illuminate\Http\UploadedFile;

/**
 * Where booking documents are kept. Drivers: Cloudinary (production) and the local private
 * disk (used automatically when Cloudinary is not configured). The browser never gets a
 * storage URL: files are always streamed through the app after authorization.
 */
interface DocumentStorage
{
    /** Driver name stored on the document row ("local" or "cloudinary"). */
    public function driver(): string;

    /**
     * Store an upload under a random name.
     *
     * @return array{path: string, resource_type: string}
     */
    public function put(UploadedFile $file, string $folder): array;

    /** Raw bytes of a stored file, or null when it no longer exists. */
    public function read(string $path, string $resourceType = 'raw'): ?string;

    public function delete(string $path, string $resourceType = 'raw'): bool;

    public function exists(string $path, string $resourceType = 'raw'): bool;
}
