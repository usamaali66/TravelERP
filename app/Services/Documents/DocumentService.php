<?php

namespace App\Services\Documents;

use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\Document;
use App\Models\Penalty;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Stores, replaces, removes and purges documents through the configured DocumentStorage driver
 * (Cloudinary or the local private disk). Files are always served through the app, never by URL.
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
        'pdf' => 'application/pdf',
    ];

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

        if ($old[2] === $this->storage->driver()) {
            $this->storage->delete($old[0], $old[1]);
        }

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
        return $this->storage->read($document->path, $document->resource_type);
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
                    $this->storage->delete($document->path, $document->resource_type);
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

    private function folder(?Model $owner, string $category): string
    {
        $base = match (true) {
            $owner instanceof Booking => 'bookings/'.$owner->invoice_no,
            $owner instanceof BookingDraft => 'bookings/'.($owner->booking?->invoice_no ?? 'unknown').'/drafts',
            $owner instanceof Penalty => 'penalties/'.$owner->getKey(),
            default => 'other',
        };

        return 'yourflights/'.$base.'/'.preg_replace('/[^a-z0-9_-]/i', '', $category);
    }
}
