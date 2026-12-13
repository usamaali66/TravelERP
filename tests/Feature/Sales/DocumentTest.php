<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Services\Documents\DocumentStorage;
use App\Services\Documents\LocalDocumentStorage;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Documents (section 17): local driver fallback, scope, real MIME check, preview, purge, audited passports.
*/

test('without cloudinary settings the local private disk is used', function () {
    expect(app(DocumentStorage::class))->toBeInstanceOf(LocalDocumentStorage::class);
})->group('DOC-01');

test('the documents panel upload script runs as a script instead of showing as page text', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $html = $this->get(route('sales.bookings.show', $booking->id))->assertOk()->getContent();

    expect($html)->toMatch('/<script>\s*\/\* Upload zone:/');
})->group('DOC-05');

test('uploading stores files under random names in the booking folder', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->post(route('sales.documents.store', $booking->id), [
        'category' => 'visa',
        'files' => [UploadedFile::fake()->image('visa-scan.jpg'), UploadedFile::fake()->create('ticket.pdf', 120, 'application/pdf')],
    ])->assertRedirect(route('sales.bookings.show', $booking->id).'#tab-documents');

    $documents = $booking->documents()->get();
    expect($documents)->toHaveCount(2)
        ->and($documents->first()->driver)->toBe('local')
        ->and($documents->first()->path)->toStartWith('yourflights/bookings/'.$booking->invoice_no.'/visa/')
        ->and($documents->first()->path)->not->toContain('visa-scan')
        ->and($documents->first()->original_name)->toBe('visa-scan.jpg');

    Storage::disk('local')->assertExists($documents->first()->path);
})->group('DOC-01', 'SEC-09');

test('a file whose real type is not allowed is rejected even with an allowed extension', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    // A real file on disk, so the MIME type is read from its content (as in a real request).
    $path = tempnam(sys_get_temp_dir(), 'yf');
    file_put_contents($path, '<?php echo "pwned"; ?>');
    $fake = new UploadedFile($path, 'passport.jpg', null, null, true);

    $this->post(route('sales.documents.store', $booking->id), ['category' => 'passport', 'files' => [$fake]])->assertSessionHasErrors('files.0');
    expect($booking->documents()->count())->toBe(0);
})->group('SEC-09', 'DOC-07');

test('the upload size limit comes from the settings', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    Settings::set('upload_max_mb', 1);

    $this->post(route('sales.documents.store', $booking->id), ['category' => 'visa', 'files' => [UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf')]])
        ->assertSessionHasErrors('files.0');
})->group('SEC-09', 'SET-01');

test('documents are streamed by the app and passport views are audited', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $this->post(route('sales.documents.store', $booking->id), ['category' => 'passport', 'files' => [UploadedFile::fake()->image('passport.png')]]);
    $document = $booking->documents()->firstOrFail();

    $this->get(route('sales.documents.preview', $document->id))->assertOk()->assertHeader('content-type', 'image/png')->assertHeader('x-content-type-options', 'nosniff');
    $this->get(route('sales.documents.show', $document->id))->assertOk()->assertHeader('content-disposition', 'attachment; filename="passport.png"');

    expect(AuditLog::query()->where('event', 'document_viewed')->where('auditable_id', $document->id)->count())->toBe(2);
})->group('DOC-03', 'DOC-06', 'AUD-01');

test('an agent cannot reach documents of another agent\'s booking', function () {
    $other = Booking::factory()->ownedBy(userWithRole('agent'))->create();
    $document = app(DocumentService::class)->upload($other, UploadedFile::fake()->image('p.jpg'), 'passport', null);

    actingAsRole('agent');
    $this->assertDenied($this->get(route('sales.documents.show', $document->id)));
    $this->assertDenied($this->get(route('sales.documents.preview', $document->id)));
    $this->assertDenied($this->post(route('sales.documents.store', $other->id), ['category' => 'visa', 'files' => [UploadedFile::fake()->image('x.jpg')]]));
})->group('DOC-06', 'SEC-08');

test('read-only staff can view documents but cannot upload, replace or delete', function () {
    $user = actingAsRole('read-only');
    $booking = Booking::factory()->ownedBy($user)->create();
    $document = app(DocumentService::class)->upload($booking, UploadedFile::fake()->image('v.jpg'), 'visa', null);

    $this->get(route('sales.documents.preview', $document->id))->assertOk();
    $this->assertDenied($this->post(route('sales.documents.store', $booking->id), ['category' => 'visa', 'files' => [UploadedFile::fake()->image('x.jpg')]]));
    $this->assertDenied($this->get(route('sales.documents.edit', $document->id)));
    $this->assertDenied($this->delete(route('sales.documents.destroy', $document->id)));
})->group('DOC-05');

test('replacing a document swaps the file and removes the old one', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $this->post(route('sales.documents.store', $booking->id), ['category' => 'eticket', 'files' => [UploadedFile::fake()->image('old.jpg')]]);
    $document = $booking->documents()->firstOrFail();
    $oldPath = $document->path;

    $this->put(route('sales.documents.update', $document->id), ['category' => 'eticket', 'file' => UploadedFile::fake()->image('new.jpg')])->assertRedirect();

    expect($document->fresh()->original_name)->toBe('new.jpg');
    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertExists($document->fresh()->path);
})->group('DOC-05');

test('a deleted document is hidden at once and purged after the delay', function () {
    $creator = actingAsRole('creator');
    $booking = Booking::factory()->create();
    $this->post(route('sales.documents.store', $booking->id), ['category' => 'visa', 'files' => [UploadedFile::fake()->image('gone.jpg')]]);
    $document = $booking->documents()->firstOrFail();

    $this->get(route('sales.documents.delete', $document->id))->assertOk()->assertSee('purged after 30 days');
    $this->delete(route('sales.documents.destroy', $document->id))->assertRedirect();
    $this->assertSoftDeleted('documents', ['id' => $document->id]);
    Storage::disk('local')->assertExists($document->path);

    $this->artisan('documents:purge')->assertSuccessful();
    $this->assertSoftDeleted('documents', ['id' => $document->id]);

    $this->travel(31)->days();
    $this->artisan('documents:purge')->expectsOutputToContain('purged 1 document')->assertSuccessful();
    $this->assertDatabaseMissing('documents', ['id' => $document->id]);
    Storage::disk('local')->assertMissing($document->path);

    // Running it again is safe.
    $this->artisan('documents:purge')->expectsOutputToContain('nothing to purge')->assertSuccessful();
})->group('DOC-05', 'DOC-04');

test('flight details images go through the document storage', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $response = $this->postJson(route('sales.documents.flight-image', $booking->id), ['image' => UploadedFile::fake()->image('map.png')])->assertOk();
    $document = Document::query()->where('category', 'flight_details')->firstOrFail();

    expect($response->json('url'))->toBe(route('sales.documents.preview', $document->id));

    // The image is not listed among the customer documents.
    $this->get(route('sales.bookings.show', $booking->id))->assertDontSee('folder-title', false)->assertSee('No documents yet');
})->group('DOC-02');

test('after switching to cloudinary, old local files stay readable and the move command uploads them', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $this->post(route('sales.documents.store', $booking->id), ['category' => 'visa', 'files' => [UploadedFile::fake()->create('visa.pdf', 20, 'application/pdf')]]);
    $document = $booking->documents()->firstOrFail();
    $localPath = $document->path;

    // Cloudinary stand-in: keeps files in memory.
    $cloud = new class implements DocumentStorage
    {
        /** @var array<string, string> */
        public array $files = [];

        public function driver(): string
        {
            return 'cloudinary';
        }

        public function put(UploadedFile $file, string $folder): array
        {
            $path = $folder.'/cloud-'.count($this->files);
            $this->files[$path] = (string) file_get_contents($file->getRealPath());

            return ['path' => $path, 'resource_type' => 'raw'];
        }

        public function read(string $path, string $resourceType = 'raw'): ?string
        {
            return $this->files[$path] ?? null;
        }

        public function delete(string $path, string $resourceType = 'raw'): bool
        {
            unset($this->files[$path]);

            return true;
        }

        public function exists(string $path, string $resourceType = 'raw'): bool
        {
            return isset($this->files[$path]);
        }
    };
    app()->instance(DocumentStorage::class, $cloud);

    $this->get(route('sales.documents.show', $document->id))->assertOk();

    $this->artisan('documents:move-to-cloudinary')->expectsOutputToContain('moved 1, file missing 0, failed 0')->assertSuccessful();
    $document->refresh();
    expect($document->driver)->toBe('cloudinary')
        ->and($document->path)->toStartWith('yourflights/bookings/'.$booking->invoice_no.'/visa/')
        ->and($cloud->files)->toHaveKey($document->path);
    Storage::disk('local')->assertExists($localPath);
    $this->get(route('sales.documents.show', $document->id))->assertOk();

    // Running it again is safe.
    $this->artisan('documents:move-to-cloudinary')->expectsOutputToContain('moved 0')->assertSuccessful();
})->group('DOC-08', 'DOC-01');

test('the move command refuses to run while cloudinary is not active', function () {
    $this->artisan('documents:move-to-cloudinary')->expectsOutputToContain('Cloudinary is not active')->assertFailed();
})->group('DOC-08');
