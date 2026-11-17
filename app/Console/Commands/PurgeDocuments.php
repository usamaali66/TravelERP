<?php

namespace App\Console\Commands;

use App\Services\Documents\DocumentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:purge')]
#[Description('Permanently remove deleted documents older than the purge delay (setting document_purge_days)')]
class PurgeDocuments extends Command
{
    public function handle(DocumentService $documents): int
    {
        $count = $documents->purge();
        $this->info($count === 0 ? 'documents:purge - nothing to purge.' : "documents:purge - purged {$count} document(s).");

        return self::SUCCESS;
    }
}
