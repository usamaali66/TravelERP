<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Services\Documents\DocumentStorage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('documents:move-to-cloudinary {--remove-local : Delete each local file once it is on Cloudinary}')]
#[Description('Upload documents saved on the local disk to Cloudinary (DOCUMENT_DISK=cloudinary) and point them there')]
class MoveDocumentsToCloudinary extends Command
{
    public function handle(DocumentService $documents, DocumentStorage $storage): int
    {
        if ($storage->driver() !== 'cloudinary') {
            $this->error('Cloudinary is not active. Set DOCUMENT_DISK=cloudinary and CLOUDINARY_URL=cloudinary://API_KEY:API_SECRET@CLOUD_NAME in .env first.');

            return self::FAILURE;
        }

        $moved = $missing = $failed = 0;

        Document::query()->where('driver', 'local')->chunkById(50, function ($batch) use ($documents, &$moved, &$missing, &$failed): void {
            foreach ($batch as $document) {
                try {
                    $documents->moveToActiveStorage($document, (bool) $this->option('remove-local')) ? $moved++ : $missing++;
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                    $this->warn("#{$document->id} {$document->original_name}: {$e->getMessage()}");
                }
            }
        });

        $this->info("documents:move-to-cloudinary - moved {$moved}, file missing {$missing}, failed {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
