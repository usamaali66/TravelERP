<?php

namespace App\Http\Controllers\Sales;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveInquiryRequest;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Services\Followup\InquiryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inquiries from the website and those added by staff, newest first, with All / Unassigned / Mine.
 */
class InquiryController extends Controller
{
    public const FILTERS = ['all' => 'All', 'unassigned' => 'Unassigned', 'mine' => 'Mine'];

    public function __construct(private readonly InquiryService $inquiries) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $filter = array_key_exists((string) $request->query('filter'), self::FILTERS) ? (string) $request->query('filter') : 'all';

        $rows = Inquiry::query()->visibleTo($user)
            ->with(['assignee', 'latestNote.author'])
            ->withCount('followUps')
            ->when($filter === 'unassigned', fn (Builder $q) => $q->whereNull('assigned_to'))
            ->when($filter === 'mine', fn (Builder $q) => $q->where('assigned_to', $user->id))
            // The agent filter only narrows what the user may already see.
            ->when($request->integer('agent') > 0, fn (Builder $q) => $q->where('assigned_to', $request->integer('agent')))
            ->when(in_array($request->query('status'), array_column(InquiryStatus::cases(), 'value'), true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when(trim((string) $request->query('q')) !== '', function (Builder $q) use ($request): void {
                $like = '%'.trim((string) $request->query('q')).'%';
                $q->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhereHas('notes', fn (Builder $notes) => $notes->where('body', 'like', $like))
                    ->orWhere('departure', 'like', $like)->orWhere('destination', 'like', $like));
            })
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('inquiry_date', '>=', (string) $request->query('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('inquiry_date', '<=', (string) $request->query('to')))
            ->latest('inquiry_date')
            ->latest('id')
            ->paginate($this->perPage($request));

        return view('sales.inquiries.index', [
            'rows' => $rows, 'filter' => $filter, 'filters' => self::FILTERS,
            'agents' => $this->inquiries->assignableUsers($user)->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Inquiry(['inquiry_date' => company_today(), 'status' => InquiryStatus::Intake]));
    }

    public function store(SaveInquiryRequest $request): RedirectResponse
    {
        $inquiry = $this->inquiries->create($request->validated(), $this->user());

        return $this->done('sales.inquiries.index', 'Inquiry for '.$inquiry->name.' added');
    }

    public function show(int $id): View
    {
        $inquiry = $this->find($id);

        return view('sales.inquiries.show', [
            'inquiry' => $inquiry->load(['assignee', 'assigner', 'creator', 'convertedBooking', 'followUps.assignee', 'notes.author']),
            'history' => AuditLog::query()->where('auditable_type', $inquiry->getMorphClass())->where('auditable_id', $inquiry->id)->latest('id')->get(),
        ]);
    }

    /**
     * Add a note to an inquiry. Anyone who can see the inquiry can add one, as on bookings.
     */
    public function notes(Request $request, int $id): RedirectResponse
    {
        $inquiry = $this->find($id);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $inquiry->notes()->create(['body' => $data['body'], 'user_id' => $this->user()->id]);

        return redirect()->to(route('sales.inquiries.show', $inquiry->id).'#inquiry-notes')->with('toast', ['type' => 'success', 'message' => 'Note added']);
    }

    public function edit(int $id): View
    {
        return $this->form($this->find($id));
    }

    public function update(SaveInquiryRequest $request, int $id): RedirectResponse
    {
        $inquiry = $this->find($id);

        $previousAssignee = $inquiry->assigned_to;
        $this->inquiries->update($inquiry, $request->validated(), $this->user());
        $response = $this->done('sales.inquiries.show', 'Inquiry updated', ['id' => $inquiry->id]);

        // The new assignee's avatar glides in on the next page.
        if ($inquiry->assigned_to !== null && $inquiry->assigned_to !== $previousAssignee) {
            $response->with('inquiry_assigned', $inquiry->id);
        }

        return $response;
    }

    public function delete(int $id): View
    {
        $inquiry = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'sales.inquiries', 'singular' => 'Inquiry', 'plural' => 'Inquiries', 'titleAttribute' => 'name',
            'record' => $inquiry, 'blocked' => null,
            'summary' => ['Name' => $inquiry->name, 'E-mail' => (string) $inquiry->email, 'Date' => fmt_date($inquiry->inquiry_date), 'Stage' => $inquiry->status->label()],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->find($id)->delete();

        return $this->done('sales.inquiries.index', 'Inquiry deleted');
    }

    private function form(Inquiry $inquiry): View
    {
        return view('sales.inquiries.form', [
            'inquiry' => $inquiry,
            'assignable' => $this->inquiries->assignableUsers($this->user())->pluck('name', 'id'),
        ]);
    }

    private function find(int $id): Inquiry
    {
        $inquiry = Inquiry::query()->findOrFail($id);

        if (! $inquiry->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $inquiry;
    }
}
