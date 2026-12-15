<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DraftStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\DraftType;
use App\Models\User;
use App\Services\Booking\DraftService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * All drafts of all bookings in one section. Agents work on drafts of their own bookings;
 * draft types are defined by the Creator only.
 */
class DraftController extends Controller
{
    public function __construct(private readonly DraftService $drafts) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        [$sort, $dir] = $this->sorting($request, ['draft_no', 'status', 'updated_at', 'created_at'], 'updated_at');

        $rows = BookingDraft::query()
            ->visibleTo($user)
            ->with(['type', 'booking', 'creator'])
            ->when($request->filled('type'), fn (Builder $q) => $q->where('draft_type_id', (int) $request->query('type')))
            ->when(in_array($request->query('status'), array_column(DraftStatus::cases(), 'value'), true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->filled('agent'), fn (Builder $q) => $q->where('created_by', (int) $request->query('agent')))
            ->when(trim((string) $request->query('q')) !== '', function (Builder $q) use ($request): void {
                $like = '%'.trim((string) $request->query('q')).'%';
                $q->where(fn (Builder $inner) => $inner->where('draft_no', 'like', $like)
                    ->orWhereHas('booking', fn (Builder $b) => $b->where('invoice_no', 'like', $like)->orWhere('customer_name', 'like', $like)));
            })
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', (string) $request->query('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', (string) $request->query('to')))
            ->orderBy($sort, $dir)
            ->paginate($this->perPage($request));

        return view('sales.drafts.index', [
            'rows' => $rows,
            'types' => DraftType::query()->orderBy('name')->pluck('name', 'id'),
            'agents' => $user->scopeFor('booking_draft')->reachesOthers() ? User::query()->visibleTo($user, 'booking_draft')->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    /**
     * Opened from a booking's Drafts tab the booking and type are known; from the Booking drafts page they are chosen first.
     */
    public function create(Request $request): View
    {
        if (! $request->filled('booking') || ! $request->filled('type')) {
            return view('sales.drafts.choose', [
                'bookings' => Booking::query()->visibleTo($this->user(), 'booking_draft')->latest('id')->get(['id', 'invoice_no', 'customer_name', 'pnr'])
                    ->mapWithKeys(fn (Booking $b): array => [$b->id => $b->invoice_no.' · '.$b->customer_name.' · '.$b->pnr]),
                'types' => DraftType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
                'selected' => $request->integer('booking') ?: null,
            ]);
        }

        $booking = $this->booking((int) $request->query('booking'));
        $type = DraftType::query()->where('is_active', true)->findOrFail((int) $request->query('type'));

        return view('sales.drafts.form', [
            'draft' => new BookingDraft(['data' => $this->drafts->defaults($type, $booking->load('passengers'))]),
            'booking' => $booking,
            'type' => $type,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $booking = $this->booking((int) $request->input('booking_id'));
        $type = DraftType::query()->where('is_active', true)->findOrFail((int) $request->input('draft_type_id'));
        $validated = $request->validate([...$this->drafts->rules($type), 'notes' => ['nullable', 'string', 'max:5000']]);

        $draft = $this->drafts->create($booking, $type, $validated['data'] ?? [], $validated['notes'] ?? null, $this->user(), $this->files($request, $type));

        return $this->done('sales.drafts.show', $type->name.' '.$draft->draft_no.' created', ['id' => $draft->id]);
    }

    public function show(int $id): View
    {
        $draft = $this->find($id);

        return view('sales.drafts.show', [
            'draft' => $draft->load(['type', 'booking.passengers', 'creator', 'documents']),
            'history' => AuditLog::query()->where('auditable_type', $draft->getMorphClass())->where('auditable_id', $draft->id)->latest('id')->get(),
        ]);
    }

    public function edit(int $id): View
    {
        $draft = $this->find($id);

        return view('sales.drafts.form', ['draft' => $draft, 'booking' => $draft->booking, 'type' => $draft->type]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $draft = $this->find($id);
        $validated = $request->validate([...$this->drafts->rules($draft->type), 'notes' => ['nullable', 'string', 'max:5000']]);

        $this->drafts->update($draft, $validated['data'] ?? [], $validated['notes'] ?? null, $this->user(), $this->files($request, $draft->type));

        return $this->done('sales.drafts.show', 'Draft updated', ['id' => $draft->id]);
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $draft = $this->find($id);
        $data = $request->validate(['status' => ['required', Rule::enum(DraftStatus::class)]]);

        $this->drafts->changeStatus($draft, DraftStatus::from($data['status']));

        return back()->with('toast', ['type' => 'success', 'message' => $draft->draft_no.' is now '.$draft->status->label()]);
    }

    /**
     * Apply a date-change draft (needs booking_draft Update and booking Edit; both checked by the gate).
     */
    public function apply(int $id): RedirectResponse
    {
        $draft = $this->find($id);

        if (! $draft->booking->isVisibleTo($this->user())) {
            $this->deny();
        }

        $booking = $this->drafts->apply($draft);

        return $this->done('sales.drafts.show', 'Applied: '.$booking->invoice_no.' now departs '.fmt_date($booking->departure_date), ['id' => $draft->id]);
    }

    public function print(int $id): Response
    {
        $draft = $this->find($id)->load(['type', 'booking.passengers', 'creator']);

        return Pdf::loadView('pdf.draft', ['draft' => $draft])->download($draft->draft_no.'.pdf');
    }

    public function email(int $id): RedirectResponse
    {
        $draft = $this->find($id);
        $sent = $this->drafts->email($draft);

        return back()->with('toast', $sent
            ? ['type' => 'success', 'message' => 'Draft e-mailed to '.$draft->booking->email]
            : ['type' => 'error', 'message' => blank($draft->booking->email) ? 'This booking has no e-mail address.' : 'The e-mail could not be sent. Check the mail settings.']);
    }

    public function delete(int $id): View
    {
        $draft = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'sales.drafts', 'singular' => 'Draft', 'plural' => 'Booking drafts', 'titleAttribute' => 'draft_no',
            'record' => $draft, 'blocked' => null,
            'summary' => ['Draft' => $draft->draft_no, 'Type' => $draft->type->name, 'Booking' => $draft->booking->invoice_no, 'Status' => $draft->status->label()],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->find($id)->delete();

        return $this->done('sales.drafts.index', 'Draft deleted');
    }

    private function find(int $id): BookingDraft
    {
        $draft = BookingDraft::query()->with(['type', 'booking'])->findOrFail($id);

        if (! $draft->isVisibleTo($this->user()) || $draft->booking === null) {
            $this->deny();
        }

        return $draft;
    }

    /**
     * Agents create drafts on their own bookings; wider scopes on their team's or everyone's.
     */
    private function booking(int $id): Booking
    {
        $booking = Booking::query()->findOrFail($id);

        if (! $booking->isVisibleTo($this->user(), 'booking_draft')) {
            $this->deny();
        }

        return $booking;
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function files(Request $request, DraftType $type): array
    {
        $files = [];
        foreach ($type->fields() as $field) {
            $file = $field['type'] === 'file' ? $request->file('data.'.$field['key']) : null;
            if ($file instanceof UploadedFile) {
                $files[$field['key']] = $file;
            }
        }

        return $files;
    }
}
