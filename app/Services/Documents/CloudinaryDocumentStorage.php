<?php

namespace App\Services\Documents;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cloudinary with private ("authenticated") delivery. Files are fetched server-side with a
 * signed URL and streamed by the app, so a Cloudinary URL never reaches the browser.
 */
class CloudinaryDocumentStorage implements DocumentStorage
{
    private Cloudinary $client;

    public function __construct(string $cloudinaryUrl)
    {
        $this->client = new Cloudinary($cloudinaryUrl);
    }

    public function driver(): string
    {
        return 'cloudinary';
    }

    public function put(UploadedFile $file, string $folder): array
    {
        $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
        $resourceType = $isImage ? 'image' : 'raw';
        $publicId = Str::random(40).($isImage ? '' : '.'.strtolower($file->guessExtension() ?: 'bin'));

        $result = $this->client->uploadApi()->upload($file->getRealPath(), [
            'folder' => trim($folder, '/'),
            'public_id' => $publicId,
            'resource_type' => $resourceType,
            'type' => 'authenticated',
            'overwrite' => false,
        ]);

        return ['path' => (string) $result['public_id'], 'resource_type' => $resourceType];
    }

    public function read(string $path, string $resourceType = 'raw'): ?string
    {
        try {
            $asset = $resourceType === 'image' ? $this->client->image($path) : $this->client->raw($path);
            $url = (string) $asset->deliveryType('authenticated')->signUrl()->toUrl();
            $response = Http::timeout(20)->get($url);

            // Cloudinary refuses to deliver PDF and ZIP files unless the account allows it (Settings > Security);
            // the signed download through the API is not affected, so fall back to it.
            if (! $response->successful()) {
                $response = Http::timeout(30)->get($this->client->uploadApi()->privateDownloadUrl($path, '', ['resource_type' => $resourceType, 'type' => 'authenticated']));
            }

            return $response->successful() ? $response->body() : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function delete(string $path, string $resourceType = 'raw'): bool
    {
        try {
            $this->client->uploadApi()->destroy($path, ['resource_type' => $resourceType, 'type' => 'authenticated']);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function exists(string $path, string $resourceType = 'raw'): bool
    {
        try {
            $this->client->adminApi()->asset($path, ['resource_type' => $resourceType, 'type' => 'authenticated']);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
