<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DataScope;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Document;
use App\Models\Penalty;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\DocumentService;
use App\Support\Lookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Booking documents. Files are streamed by the app after the switch and scope checks;
 * the browser never gets a storage URL. Viewing a passport is written to the audit trail.
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request, int $booking): RedirectResponse
    {
        $model = $this->booking($booking);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            // Payment receipts may also be Word files or any image, whatever the general upload setting says.
            'files.*' => $request->input('category') === 'payment_receipt' ? DocumentService::receiptFileRules() : DocumentService::fileRules(),
            'category' => ['required', Rule::in(Lookup::keys('document_categories'))],
        ]);

        foreach ($request->file('files') as $file) {
            $this->documents->upload($model, $file, $data['category'], $this->user());
        }

        return redirect()->to(route('sales.bookings.show', $model->id).'#tab-documents')
            ->with('toast', ['type' => 'success', 'message' => count($data['files']).' '.str('document')->plural(count($data['files'])).' uploaded'])
            ->with('documents_added', true);
    }

    /**
     * An image pasted or uploaded into the Flight Details editor.
     */
    public function flightImage(Request $request, int $booking): JsonResponse
    {
        $model = $this->booking($booking);
        $request->validate(['image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:'.(max(1, (int) setting('upload_max_mb', 10)) * 1024)]]);

        $document = $this->documents->upload($model, $request->file('image'), 'flight_details', $this->user());

        return response()->json(['url' => route('sales.documents.preview', $document->id)]);
    }

    /**
     * Download.
     */
    public function show(int $id): Response
    {
        return $this->stream($this->document($id), 'attachment');
    }

    /**
     * Inline preview (images and PDF open in the browser).
     */
    public function preview(int $id): Response
    {
        return $this->stream($this->document($id), 'inline');
    }

    public function edit(int $id): View
    {
        $document = $this->document($id);

        return view('sales.documents.edit', [
            'document' => $document,
            'categories' => Lookup::options('document_categories', $document->category),
        ]);
    }

    /**
     * Replace the file (and optionally the category).
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $document = $this->document($id);
        $data = $request->validate([
            'file' => ['nullable', ...DocumentService::fileRules()],
            'category' => ['required', Rule::in([...Lookup::keys('document_categories'), $document->category])],
        ]);

        if ($request->hasFile('file')) {
            $this->documents->replace($document, $request->file('file'), $data['category']);
        } else {
            $document->update(['category' => $data['category']]);
        }

        return $this->backToOwner($document, 'Document updated');
    }

    public function delete(int $id): View
    {
        $document = $this->document($id);
        $booking = $document->booking();

        return view('crud.delete', [
            'routeBase' => 'sales.documents',
            'singular' => 'Document',
            'plural' => 'Documents',
            'titleAttribute' => 'original_name',
            'record' => $document,
            'blocked' => null,
            'indexUrl' => route('sales.bookings.index'),
            'cancelUrl' => $booking ? route('sales.bookings.show', $booking->id).'#tab-documents' : route('sales.bookings.index'),
            'summary' => [
                'File' => $document->original_name,
                'Category' => Lookup::label('document_categories', $document->category),
                'Booking' => (string) $booking?->invoice_no,
                'What happens' => 'The file is hidden at once and permanently purged after '.setting('document_purge_days', 30).' days.',
            ],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $document = $this->document($id);
        $this->documents->delete($document);

        return $this->backToOwner($document, 'Document deleted');
    }

    /**
     * The document's booking must be inside the user's scope (the switch is checked by the gate).
     */
    private function document(int $id): Document
    {
        $document = Document::query()->findOrFail($id);
        $owner = $document->documentable;
        $user = $this->user();

        // Penalty evidence follows the penalty's own scope (restrictions and fines).
        if ($owner instanceof Penalty) {
            $visible = $owner->user_id === null
                ? $user->scopeFor('restriction') === DataScope::All
                : $owner->isVisibleTo($user);

            if (! $visible || ! $user->canDo('restriction')) {
                $this->deny();
            }

            return $document;
        }

        $booking = $document->booking();

        if ($booking === null || ! $booking->isVisibleTo($user)) {
            $this->deny();
        }

        return $document;
    }

    private function booking(int $id): Booking
    {
        $booking = Booking::query()->findOrFail($id);

        if (! $booking->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $booking;
    }

    private function stream(Document $document, string $disposition): Response
    {
        if ($document->category === Document::CATEGORY_PASSPORT) {
            $this->audit->record('document_viewed', $document, null, ['file' => $document->original_name, 'as' => $disposition]);
        }

        $content = $this->documents->read($document);
        abort_if($content === null, 404);

        $name = str_replace(['"', "\r", "\n"], '', $document->original_name);

        return response($content, 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => $disposition.'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function backToOwner(Document $document, string $message): RedirectResponse
    {
        $booking = $document->booking();

        return redirect()->to($booking ? route('sales.bookings.show', $booking->id).'#tab-documents' : route('sales.bookings.index'))
            ->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
