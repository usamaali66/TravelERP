<?php

namespace App\Http\Controllers\Sales;

use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Services\Followup\FollowUpService;
use App\Services\Followup\InquiryService;
use App\Support\Lookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The follow-up dashboard and call list with the green / yellow / red tags.
 */
class FollowUpController extends Controller
{
    public function __construct(
        private readonly FollowUpService $followUps,
        private readonly InquiryService $inquiries,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $status = FollowUpStatus::tryFrom((string) $request->query('status'));
        // Management may look at one agent's calls; the filter only narrows what the user can already see.
        $agents = $this->inquiries->assignableUsers($user, 'followup')->pluck('name', 'id');
        $agent = $request->integer('agent') ?: null;
        $scoped = fn (): Builder => FollowUp::query()->visibleTo($user)->when($agent, fn (Builder $q) => $q->where('assigned_to', $agent));

        $rows = $scoped()
            ->with(['assignee', 'inquiry', 'booking'])
            ->when($status, fn (Builder $q) => $q->withStatus($status))
            ->when(in_array($request->query('type'), array_column(FollowUpType::cases(), 'value'), true), fn (Builder $q) => $q->where('type', $request->query('type')))
            ->orderByRaw('case when completed_at is null then 0 else 1 end')
            ->orderBy('scheduled_at')
            ->paginate($this->perPage($request));

        return view('sales.followups.index', [
            'rows' => $rows,
            'counts' => collect(FollowUpStatus::cases())->mapWithKeys(fn (FollowUpStatus $s) => [$s->value => $scoped()->withStatus($s)->count()])->all(),
            'active' => $status?->value,
            'agents' => $agents,
            'agent' => $agent,
        ]);
    }

    public function create(Request $request): View
    {
        $followUp = new FollowUp([
            'inquiry_id' => $request->integer('inquiry') ?: null,
            'booking_id' => $request->integer('booking') ?: null,
            'type' => $request->integer('booking') ? FollowUpType::PaymentCall : FollowUpType::InquiryCall,
            'assigned_to' => $this->user()->id,
            'scheduled_at' => Carbon::now(company_tz())->addHour()->startOfHour(),
        ]);
        $this->guardSubject($followUp->inquiry_id, $followUp->booking_id);

        // Filled in from the booking or inquiry, and free to change.
        $followUp->loadMissing(['booking', 'inquiry']);
        $followUp->passenger_name = $followUp->booking->customer_name ?? $followUp->inquiry->name ?? null;
        $followUp->passenger_phone = $followUp->booking->phone ?? $followUp->inquiry->phone ?? null;

        return $this->form($followUp);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $this->guardSubject($data['inquiry_id'] ?? null, $data['booking_id'] ?? null);

        $followUp = $this->followUps->create($data, $this->user());

        return $this->back($followUp, 'Follow-up scheduled');
    }

    public function edit(int $id): View
    {
        return $this->form($this->find($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $followUp = $this->find($id);
        $this->followUps->update($followUp, $this->validated($request, false), $this->user());

        return $this->back($followUp, 'Follow-up updated');
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $followUp = $this->find($id);
        $data = $request->validate([
            'outcome' => ['nullable', Rule::in(Lookup::keys('followup_outcomes'))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->followUps->complete($followUp, $this->user(), $data['outcome'] ?? null, $data['notes'] ?? null);

        return $this->back($followUp, 'Call completed')->with('completed_follow_up', $followUp->id);
    }

    public function delete(int $id): View
    {
        $followUp = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'sales.followups', 'singular' => 'Follow-up', 'plural' => 'Follow-ups', 'titleAttribute' => 'id',
            'record' => $followUp, 'blocked' => null,
            'summary' => ['Call' => $followUp->type->label(), 'About' => $followUp->subject(), 'Scheduled' => fmt_datetime($followUp->scheduled_at), 'Assigned to' => (string) $followUp->assignee?->name],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->find($id)->delete();

        return $this->done('sales.followups.index', 'Follow-up deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'inquiry_id' => [$creating ? 'nullable' : 'prohibited', 'integer', Rule::exists('inquiries', 'id')],
            'booking_id' => [$creating ? 'nullable' : 'prohibited', 'integer', Rule::exists('bookings', 'id')],
            'type' => ['required', Rule::enum(FollowUpType::class)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'scheduled_at' => ['required', 'date'],
            'passenger_name' => ['nullable', 'string', 'max:150'],
            'passenger_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        // The form shows company time; store UTC.
        $data['scheduled_at'] = Carbon::parse($data['scheduled_at'], company_tz())->utc();

        return $data;
    }

    private function find(int $id): FollowUp
    {
        $followUp = FollowUp::query()->with(['inquiry', 'booking', 'assignee'])->findOrFail($id);

        if (! $followUp->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $followUp;
    }

    /**
     * A follow-up may only be attached to an inquiry or booking the user can see.
     */
    private function guardSubject(?int $inquiryId, ?int $bookingId): void
    {
        $user = $this->user();

        if ($inquiryId !== null) {
            $inquiry = Inquiry::query()->find($inquiryId);
            if ($inquiry === null || ! $inquiry->isVisibleTo($user)) {
                $this->deny();
            }
        }

        if ($bookingId !== null) {
            $booking = Booking::query()->find($bookingId);
            if ($booking === null || ! $booking->isVisibleTo($user)) {
                $this->deny();
            }
        }
    }

    private function form(FollowUp $followUp): View
    {
        $assignable = $this->inquiries->assignableUsers($this->user(), 'followup')->pluck('name', 'id');
        if (! $assignable->has($this->user()->id)) {
            $assignable->prepend($this->user()->name, $this->user()->id);
        }

        return view('sales.followups.form', [
            'followUp' => $followUp,
            'assignable' => $assignable,
            'types' => collect(FollowUpType::cases())->mapWithKeys(fn (FollowUpType $t) => [$t->value => $t->label()])->all(),
            'outcomes' => Lookup::options('followup_outcomes'),
        ]);
    }

    private function back(FollowUp $followUp, string $message): RedirectResponse
    {
        $url = match (true) {
            $followUp->booking_id !== null => route('sales.bookings.show', $followUp->booking_id).'#tab-followups',
            $followUp->inquiry_id !== null => route('sales.inquiries.show', $followUp->inquiry_id),
            default => route('sales.followups.index'),
        };

        return redirect()->to($url)->with('toast', ['type' => 'success', 'message' => $message]);
    }
}
