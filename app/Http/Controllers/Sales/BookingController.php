<?php

namespace App\Http\Controllers\Sales;

use App\Enums\BookingStage;
use App\Enums\FollowUpStatus;
use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveBookingRequest;
use App\Models\Airline;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\Currency;
use App\Models\DraftType;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Booking\BookingListQuery;
use App\Services\Booking\BookingService;
use App\Services\Booking\CustomerService;
use App\Services\Currency\RateService;
use App\Services\Documents\DocumentService;
use App\Services\Invoice\InvoiceDocument;
use App\Services\Performance\TargetService;
use App\Support\Lookup;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bookings: lists, the booking form, the detail page, the customer's invoice, stage moves, file assign, duplicate file, notes, export.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly BookingListQuery $lists,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request, TargetService $targets): View
    {
        $user = $this->user();
        $list = BookingListQuery::list($request);
        $base = Booking::query()->visibleTo($user);

        return view('sales.bookings.index', [
            'list' => $list,
            'lists' => BookingListQuery::LISTS,
            'counts' => [
                'new' => (clone $base)->where('stage', BookingStage::Booking->value)->count(),
                'issued' => (clone $base)->where('stage', BookingStage::Issued->value)->count(),
                'clear' => (clone $base)->where('stage', BookingStage::Clear->value)->count(),
                'reminder' => (clone $base)->inReminderWindow()->count(),
            ],
            'rows' => $this->lists->build($request, $user)->paginate($this->perPage($request)),
            'agents' => $user->scopeFor('booking')->reachesOthers()
                ? User::query()->visibleTo($user, 'booking')->orderBy('name')->pluck('name', 'id')
                : collect(),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'airlines' => Airline::query()->orderBy('code')->get()->mapWithKeys(fn (Airline $a) => [$a->id => $a->label()]),
            'followUps' => $user->canDo('followup') ? collect(FollowUpStatus::cases())->mapWithKeys(fn (FollowUpStatus $s) => [
                $s->value => FollowUp::query()->visibleTo($user)->withStatus($s)->count(),
            ])->all() : null,
            'target' => $user->canDo('target') ? $targets->progress($user) : null,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->lists->build($request, $this->user())->limit(10000)->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Customer', 'Phone', 'E-mail', 'From', 'To', 'Departure', 'Return', 'PNR', 'Sale (GBP)', 'Supplier cost (GBP)', 'Profit (GBP)', 'Received (GBP)', 'Remaining (GBP)', 'Payment type', 'Due date', 'Agent', 'Stage', 'Supplier', 'Airline', 'Created']);
            foreach ($rows as $b) {
                fputcsv($out, [
                    $b->invoice_no, $b->customer_name, $b->phone, $b->email, $b->departure_airport, $b->destination,
                    $b->departure_date->toDateString(), $b->return_date?->toDateString(), $b->pnr, $b->sale_price,
                    $b->supplier_cost_gbp, $b->profit, $b->received_total, $b->remaining, $b->payment_type->value,
                    $b->due_date?->toDateString(), $b->creator?->name, $b->stage->label(), $b->supplier?->name,
                    $b->airline?->code, fmt_datetime($b->created_at),
                ]);
            }
            fclose($out);
        }, 'bookings-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function create(Request $request): View
    {
        return $this->form(new Booking([
            'flight_type' => 'one_way',
            'stopover_type' => 'direct',
            'passengers_count' => 1,
            'supplier_cost_currency' => 'GBP',
            'payment_type' => 'partial',
            'booking_class' => 'economy',
            ...$this->fromInquiry($request->integer('inquiry')),
        ]));
    }

    public function store(SaveBookingRequest $request): RedirectResponse
    {
        $user = $this->user();
        $data = $request->validated();

        $this->guardInquiry($data['inquiry_id'] ?? null, $user);

        $booking = $this->bookings->create($data, $user, function (Booking $booking) use ($request, $user): void {
            $this->storeUploads($request, $booking, $user);
        });

        return redirect()->route('sales.bookings.index', ['list' => 'new'])
            ->with('toast', ['type' => 'success', 'message' => 'New Booking Added!'])
            ->with('booking_saved', $booking->invoice_no);
    }

    public function show(int $id, CustomerService $customers): View
    {
        $booking = $this->find($id, 'view');
        $booking->load(['passengers', 'payments.receiver', 'payments.documents', 'notes.author', 'stageLogs.user', 'creator', 'supplier', 'airline',
            'customer', 'duplicatedFrom', 'duplicates', 'inquiry', 'documents.uploader', 'drafts.type', 'followUps.assignee']);
        $user = $this->user();

        return view('sales.bookings.show', [
            'booking' => $booking,
            'canEditCore' => $this->bookings->canEditCore($booking, $user),
            'stageMoves' => $this->bookings->stageMoves($booking, $user),
            'history' => AuditLog::query()->where('booking_id', $booking->id)->latest('id')->limit(100)->get(),
            'customerHistory' => $booking->customer ? $customers->history($booking->customer, $booking->id) : collect(),
            'canOpen' => fn (Booking $other) => $other->isVisibleTo($user),
            'paidShare' => Money::isPositive($booking->sale_price) ? min(100, (float) Money::percent($booking->received_total, $booking->sale_price)) : 0,
            'currencies' => Currency::codes(),
            'draftTypes' => DraftType::query()->where('is_active', true)->orderBy('name')->get(),
            'assignable' => Gate::allows('assign', $booking) ? $this->bookings->assignableAgents($user)->pluck('name', 'id') : collect(),
            'drafts' => BookingDraft::query()->where('booking_id', $booking->id)->with('type', 'creator')->latest()->get(),
        ]);
    }

    public function edit(int $id): View
    {
        $booking = $this->find($id, 'edit');
        $booking->load('passengers');

        return $this->form($booking);
    }

    public function update(SaveBookingRequest $request, int $id): RedirectResponse
    {
        $booking = $this->find($id, 'update');
        $user = $this->user();
        $data = $request->validated();

        DB::transaction(function () use ($booking, $data, $user): void {
            $updated = $this->bookings->update($booking, $data, $user);
            if (filled($data['agent_id'] ?? null) && (int) $data['agent_id'] !== (int) $updated->created_by) {
                Gate::authorize('assign', $updated);
                $this->bookings->assign($updated, (int) $data['agent_id'], $user);
            }
        });
        $this->storeUploads($request, $booking, $user);

        return $this->done('sales.bookings.show', 'Booking updated', ['id' => $booking->id]);
    }

    public function delete(int $id): View
    {
        $booking = $this->find($id, 'delete');

        return view('crud.delete', [
            'routeBase' => 'sales.bookings',
            'singular' => 'Booking',
            'plural' => 'Bookings',
            'titleAttribute' => 'invoice_no',
            'record' => $booking,
            'blocked' => null,
            'summary' => [
                'Invoice' => $booking->invoice_no,
                'Customer' => $booking->customer_name,
                'Route' => $booking->route(),
                'Sale price' => money($booking->sale_price),
                'Invoice number' => $booking->invoice_no.' is retired and will never be given to another booking.',
            ],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $booking = $this->find($id, 'delete');
        $this->bookings->delete($booking);

        return $this->done('sales.bookings.index', 'Booking deleted');
    }

    /**
     * Duplicate file: a new booking with a new number, straight into the Edit form.
     */
    public function duplicate(int $id): RedirectResponse
    {
        $original = Booking::query()->with('passengers')->findOrFail($id);
        Gate::authorize('duplicate', $original);

        $copy = $this->bookings->duplicate($original, $this->user());

        return redirect()->route('sales.bookings.edit', $copy->id)
            ->with('toast', ['type' => 'success', 'message' => 'Duplicated from '.$original->invoice_no.' as '.$copy->invoice_no]);
    }

    public function stage(Request $request, int $id): RedirectResponse
    {
        $booking = Booking::query()->findOrFail($id);
        Gate::authorize('stage', $booking);

        $data = $request->validate(['stage' => ['required', Rule::enum(BookingStage::class)]]);
        $this->bookings->moveStage($booking, BookingStage::from($data['stage']), $this->user());

        $message = $booking->invoice_no.' moved to '.$booking->stage->label();

        // Always the booking page: after issuing, the Edit form is locked for the agent.
        return $this->done('sales.bookings.show', $message, ['id' => $booking->id]);
    }

    /**
     * File assign: the booking moves to another agent.
     */
    public function assign(Request $request, int $id): RedirectResponse
    {
        $booking = $this->find($id, 'assign');
        $data = $request->validate(['agent_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')]], [], ['agent_id' => 'agent']);

        $this->bookings->assign($booking, (int) $data['agent_id'], $this->user());

        return $this->done('sales.bookings.show', $booking->invoice_no.' is now with '.$booking->creator?->name, ['id' => $booking->id]);
    }

    /**
     * The customer's invoice in the browser, ready to print.
     */
    public function invoice(int $id, InvoiceDocument $invoice): View
    {
        $booking = $this->find($id, 'view');
        $data = $invoice->data($booking);

        return view('pdf.invoice', [...$data, 'screen' => true, 'emailItems' => $invoice->emailItems($booking, $data['items'])]);
    }

    public function invoicePdf(int $id, InvoiceDocument $invoice): Response
    {
        $booking = $this->find($id, 'view');

        return Pdf::loadView('pdf.invoice', $invoice->data($booking, embedImages: true))
            ->download('invoice-'.$booking->invoice_no.'.pdf');
    }

    /**
     * Anyone who can view the booking can add a note.
     */
    public function notes(Request $request, int $id): RedirectResponse
    {
        $booking = $this->find($id, 'view');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $booking->notes()->create(['body' => $data['body'], 'user_id' => $this->user()->id]);

        return redirect()->to(route('sales.bookings.show', $booking->id).'#tab-notes')->with('toast', ['type' => 'success', 'message' => 'Note added']);
    }

    /**
     * Red badge beside "Flight reminder": bookings departing in the window, in scope, not Clear.
     */
    public function badge(): JsonResponse
    {
        return response()->json(['count' => Booking::query()->visibleTo($this->user())->inReminderWindow()->count()]);
    }

    private function find(int $id, string $ability): Booking
    {
        $booking = Booking::query()->findOrFail($id);
        Gate::authorize($ability, $booking);

        return $booking;
    }

    private function form(Booking $booking): View
    {
        $user = $this->user();
        $rates = app(RateService::class);

        $inquiries = $user->canDo('inquiry')
            ? Inquiry::query()->visibleTo($user)
                ->where(fn (Builder $q) => $q->whereIn('status', [InquiryStatus::Intake->value, InquiryStatus::Engaged->value])
                    ->when($booking->inquiry_id, fn (Builder $inner) => $inner->orWhere('id', $booking->inquiry_id)))
                ->latest()->limit(200)->get()->mapWithKeys(fn (Inquiry $i) => [$i->id => $i->name.' · '.fmt_date($i->inquiry_date)])
            : collect();

        return view('sales.bookings.form', [
            'booking' => $booking,
            'isCreator' => $user->isCreator(),
            'assignable' => $booking->exists && Gate::allows('assign', $booking) ? $this->bookings->assignableAgents($user)->pluck('name', 'id') : collect(),
            'suppliers' => Supplier::query()->where(fn (Builder $q) => $q->where('is_active', true)->when($booking->supplier_id, fn ($inner) => $inner->orWhere('id', $booking->supplier_id)))
                ->orderBy('name')->get(['id', 'name', 'billing_currency']),
            'airlines' => Airline::query()->orderBy('code')->get()->mapWithKeys(fn (Airline $a) => [$a->id => $a->label()]),
            'titles' => Lookup::options('titles', $booking->title),
            'flightTypes' => Lookup::options('flight_types', $booking->flight_type),
            'classes' => Lookup::options('booking_classes', $booking->booking_class),
            'methods' => Lookup::options('payment_methods', $booking->payment_method),
            'sources' => Lookup::options('payment_sources'),
            'categories' => Lookup::options('document_categories'),
            'currencies' => Currency::codes(),
            'rates' => collect(Currency::codes())->mapWithKeys(fn (string $code) => [$code => $rates->find($code)])->all(),
            'methodSource' => config('yourflights.method_source'),
            'inquiries' => $inquiries,
            'passengers' => old('passengers', $booking->exists ? $booking->passengers->map(fn ($p) => [
                ...$p->only(['title', 'first_name', 'middle_name', 'surname', 'eticket_number']),
                'date_of_birth' => $p->date_of_birth->toDateString(),
                'fare' => $p->fare, 'admin_fees' => $p->admin_fees, 'additional_taxes' => $p->additional_taxes,
                'card_charges_deduction' => $p->card_charges_deduction, 'payment_received_from_card' => $p->payment_received_from_card,
            ])->all() : [[]]),
        ]);
    }

    /**
     * "Convert to booking": the new booking form starts with what the inquiry already knows.
     *
     * @return array<string, mixed>
     */
    private function fromInquiry(int $inquiryId): array
    {
        $user = $this->user();
        $inquiry = $inquiryId > 0 && $user->canDo('inquiry') ? Inquiry::query()->visibleTo($user)->find($inquiryId) : null;

        if ($inquiry === null) {
            return [];
        }

        return [
            'inquiry_id' => $inquiry->id,
            'customer_name' => $inquiry->name,
            'phone' => $inquiry->phone,
            'email' => $inquiry->email,
            'departure_airport' => $inquiry->departure,
            'destination' => $inquiry->destination,
            'departure_date' => $inquiry->departure_date,
            'return_date' => $inquiry->return_date,
            'flight_type' => $inquiry->return_date !== null ? 'round' : 'one_way',
        ];
    }

    /**
     * Converting an inquiry needs booking Create (the form) and inquiry View, inside the user's scope.
     */
    private function guardInquiry(?int $inquiryId, User $user): void
    {
        if ($inquiryId === null) {
            return;
        }

        $inquiry = Inquiry::query()->find($inquiryId);
        if ($inquiry === null || ! $user->canDo('inquiry') || ! $inquiry->isVisibleTo($user)) {
            $this->deny();
        }
    }

    private function storeUploads(SaveBookingRequest $request, Booking $booking, User $user): void
    {
        if (($request->hasFile('passports') || $request->hasFile('documents')) && ! $user->canDo('document', 'create')) {
            return;
        }

        foreach ((array) $request->file('passports', []) as $file) {
            $this->documents->upload($booking, $file, 'passport', $user);
        }
        foreach ((array) $request->file('documents', []) as $file) {
            $this->documents->upload($booking, $file, (string) $request->input('documents_category', 'other'), $user);
        }
    }
}
