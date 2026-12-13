<?php

namespace App\Services\Documents;

use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\BookingPayment;
use App\Models\Document;
use App\Models\Penalty;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores, replaces, removes and purges documents through the configured DocumentStorage driver
 * (Cloudinary or the local private disk); each file is read back from the storage it was saved to.
 * Files are always served through the app, never by URL.
 */
class DocumentService
{
    /** MIME types matched to the allowed extensions (the real type is checked, not the name). */
    public const MIME_BY_EXTENSION = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'bmp' => 'image/bmp',
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
        'heic' => 'image/heic',
        'heif' => 'image/heif',
        'avif' => 'image/avif',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** A payment receipt may be a PDF, any common image or a Word file, whatever the general upload setting says. */
    public const RECEIPT_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'avif', 'doc', 'docx'];

    public function __construct(private readonly DocumentStorage $storage) {}

    public function upload(Model $owner, UploadedFile $file, string $category, ?User $user): Document
    {
        $stored = $this->storage->put($file, $this->folder($owner, $category));

        return Document::query()->create([
            'documentable_type' => $owner->getMorphClass(),
            'documentable_id' => $owner->getKey(),
            'category' => $category,
            'driver' => $this->storage->driver(),
            'path' => $stored['path'],
            'resource_type' => $stored['resource_type'],
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $user?->id,
        ]);
    }

    /**
     * Replace the file of a document; the old file is removed from storage.
     */
    public function replace(Document $document, UploadedFile $file, ?string $category = null): Document
    {
        $owner = $document->documentable;
        $old = [$document->path, $document->resource_type, $document->driver];
        $stored = $this->storage->put($file, $this->folder($owner, $category ?? $document->category));

        $document->update([
            'category' => $category ?? $document->category,
            'driver' => $this->storage->driver(),
            'path' => $stored['path'],
            'resource_type' => $stored['resource_type'],
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ]);

        $this->storageFor($old[2])?->delete($old[0], $old[1]);

        return $document;
    }

    /**
     * Hidden at once, purged after the document_purge_days setting.
     */
    public function delete(Document $document): void
    {
        $document->forceFill(['purge_after' => now()->addDays(max(0, Settings::int('document_purge_days', 30)))])->saveQuietly();
        $document->delete();
    }

    public function read(Document $document): ?string
    {
        return $this->storageFor($document->driver)?->read($document->path, $document->resource_type);
    }

    /**
     * Permanently remove soft-deleted documents whose purge date has passed.
     */
    public function purge(): int
    {
        $count = 0;

        Document::onlyTrashed()
            ->whereNotNull('purge_after')
            ->where('purge_after', '<=', now())
            ->chunkById(100, function ($documents) use (&$count): void {
                foreach ($documents as $document) {
                    $this->storageFor($document->driver)?->delete($document->path, $document->resource_type);
                    Document::withoutEvents(fn () => $document->forceDelete());
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Validation rules for an upload, from the settings (size limit and allowed types).
     *
     * @return list<string>
     */
    public static function fileRules(): array
    {
        $types = array_filter(array_map('trim', explode(',', strtolower(Settings::string('upload_allowed_types', 'jpg,jpeg,png,webp,pdf')))));
        $mimes = array_values(array_unique(array_filter(array_map(fn (string $type): ?string => self::MIME_BY_EXTENSION[$type] ?? null, $types))));

        return ['file', 'mimetypes:'.implode(',', $mimes ?: ['application/pdf']), 'max:'.(max(1, Settings::int('upload_max_mb', 10)) * 1024)];
    }

    /**
     * Validation rules for a payment receipt: PDF, any common image or Word, within the upload size limit.
     *
     * @return list<string>
     */
    public static function receiptFileRules(): array
    {
        $mimes = array_values(array_unique(array_map(fn (string $type): string => self::MIME_BY_EXTENSION[$type], self::RECEIPT_TYPES)));

        // Some systems report Word files by their container type; the extension rule keeps those to doc/docx.
        return ['file', 'mimetypes:'.implode(',', [...$mimes, 'application/zip', 'application/CDFV2']), 'extensions:'.implode(',', self::RECEIPT_TYPES), 'max:'.(max(1, Settings::int('upload_max_mb', 10)) * 1024)];
    }

    /**
     * Copy a document saved on the local disk to the active storage (Cloudinary) and point the record at it.
     * The local file is kept unless $removeLocal is true. Returns false when the local file is missing.
     */
    public function moveToActiveStorage(Document $document, bool $removeLocal = false): bool
    {
        if ($document->driver === $this->storage->driver()) {
            return true;
        }

        $local = new LocalDocumentStorage;
        $oldPath = $document->path;
        if ($document->driver !== $local->driver() || ! $local->exists($oldPath)) {
            return false;
        }

        $file = new UploadedFile(Storage::disk('local')->path($oldPath), $document->original_name, $document->mime, null, true);
        $stored = $this->storage->put($file, Str::beforeLast($oldPath, '/'));
        $document->forceFill(['driver' => $this->storage->driver(), 'path' => $stored['path'], 'resource_type' => $stored['resource_type']])->saveQuietly();

        if ($removeLocal) {
            $local->delete($oldPath);
        }

        return true;
    }

    /**
     * The storage a document was saved to: files saved before a switch to Cloudinary stay readable.
     */
    private function storageFor(?string $driver): ?DocumentStorage
    {
        if ($driver === null || $driver === $this->storage->driver()) {
            return $this->storage;
        }

        return match ($driver) {
            'local' => new LocalDocumentStorage,
            'cloudinary' => filled(config('yourflights.cloudinary_url')) ? new CloudinaryDocumentStorage((string) config('yourflights.cloudinary_url')) : null,
            default => null,
        };
    }

    private function folder(?Model $owner, string $category): string
    {
        $base = match (true) {
            $owner instanceof Booking => 'bookings/'.$owner->invoice_no,
            $owner instanceof BookingDraft => 'bookings/'.($owner->booking->invoice_no ?? 'unknown').'/drafts',
            $owner instanceof BookingPayment => 'bookings/'.($owner->booking->invoice_no ?? 'unknown').'/payments',
            $owner instanceof Penalty => 'penalties/'.$owner->getKey(),
            default => 'other',
        };

        return 'yourflights/'.$base.'/'.preg_replace('/[^a-z0-9_-]/i', '', $category);
    }
}
