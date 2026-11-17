<?php

namespace App\Http\Controllers\Sales;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Services\Followup\InquiryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Website inquiries (created only by the public API), newest first, with All / Unassigned / Mine.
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
            ->with('assignee')
            ->withCount('followUps')
            ->when($filter === 'unassigned', fn (Builder $q) => $q->whereNull('assigned_to'))
            ->when($filter === 'mine', fn (Builder $q) => $q->where('assigned_to', $user->id))
            ->when(in_array($request->query('status'), array_column(InquiryStatus::cases(), 'value'), true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when(trim((string) $request->query('q')) !== '', function (Builder $q) use ($request): void {
                $like = '%'.trim((string) $request->query('q')).'%';
                $q->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('message', 'like', $like));
            })
            ->latest()
            ->latest('id')
            ->paginate($this->perPage($request));

        return view('sales.inquiries.index', ['rows' => $rows, 'filter' => $filter, 'filters' => self::FILTERS]);
    }

    public function show(int $id): View
    {
        $inquiry = $this->find($id);

        return view('sales.inquiries.show', [
            'inquiry' => $inquiry->load(['assignee', 'assigner', 'convertedBooking', 'followUps.assignee']),
            'history' => AuditLog::query()->where('auditable_type', $inquiry->getMorphClass())->where('auditable_id', $inquiry->id)->latest('id')->get(),
        ]);
    }

    public function edit(int $id): View
    {
        $inquiry = $this->find($id);

        return view('sales.inquiries.edit', [
            'inquiry' => $inquiry,
            'assignable' => $this->inquiries->assignableUsers($this->user())->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $inquiry = $this->find($id);
        $data = $request->validate([
            'status' => ['required', Rule::enum(InquiryStatus::class)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ]);

        if (! $request->has('assigned_to')) {
            unset($data['assigned_to']);
        }

        $previousAssignee = $inquiry->assigned_to;
        $this->inquiries->update($inquiry, $data, $this->user());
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
            'summary' => ['Name' => $inquiry->name, 'E-mail' => (string) $inquiry->email, 'Received' => fmt_datetime($inquiry->created_at), 'Status' => $inquiry->status->label()],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->find($id)->delete();

        return $this->done('sales.inquiries.index', 'Inquiry deleted');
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
