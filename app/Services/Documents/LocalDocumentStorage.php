<?php

namespace App\Services\Documents;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Private local disk (storage/app/private). The fallback that keeps development and
 * unconfigured installs working without Cloudinary.
 */
class LocalDocumentStorage implements DocumentStorage
{
    public function driver(): string
    {
        return 'local';
    }

    public function put(UploadedFile $file, string $folder): array
    {
        $extension = strtolower($file->guessExtension() ?: 'bin');
        $name = Str::random(40).'.'.$extension;
        $path = trim($folder, '/').'/'.$name;

        $this->disk()->putFileAs(trim($folder, '/'), $file, $name);

        return ['path' => $path, 'resource_type' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'raw'];
    }

    public function read(string $path, string $resourceType = 'raw'): ?string
    {
        return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    public function delete(string $path, string $resourceType = 'raw'): bool
    {
        return ! $this->disk()->exists($path) || $this->disk()->delete($path);
    }

    public function exists(string $path, string $resourceType = 'raw'): bool
    {
        return $this->disk()->exists($path);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
