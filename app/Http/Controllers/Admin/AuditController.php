<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStage;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit trail (read-only; no route can change or delete an entry).
 * Entries of bookings that reached Clear move to the Archive tab and stay there, read-only.
 */
class AuditController extends Controller
{
    public function index(Request $request): View
    {
        return $this->listing($request, false);
    }

    public function archive(Request $request): View
    {
        return $this->listing($request, true);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->query($request, $request->boolean('archive'))->limit(20000)->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When', 'User', 'Role', 'Event', 'Record type', 'Record', 'Changed fields', 'Old values', 'New values', 'IP address', 'URL']);
            foreach ($rows as $entry) {
                fputcsv($out, [
                    fmt_datetime($entry->created_at), $entry->user_name, $entry->role_name, $entry->event, $entry->subject(),
                    $entry->auditable_label, implode(', ', array_keys($entry->new_values ?? $entry->old_values ?? [])),
                    json_encode($entry->old_values), json_encode($entry->new_values), $entry->ip_address, $entry->url,
                ]);
            }
            fclose($out);
        }, 'audit-trail-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function listing(Request $request, bool $archive): View
    {
        return view('admin.audit.index', [
            'rows' => $this->query($request, $archive)->paginate($this->perPage($request)),
            'archive' => $archive,
            'users' => User::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'types' => AuditLog::query()->whereNotNull('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type')
                ->mapWithKeys(fn (string $type) => [$type => class_basename($type)]),
            'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
        ]);
    }

    /**
     * @return Builder<AuditLog>
     */
    private function query(Request $request, bool $archive): Builder
    {
        $clear = fn (Builder $bookings): Builder => $bookings->withoutGlobalScope(SoftDeletingScope::class)->where('stage', BookingStage::Clear->value);

        return AuditLog::query()
            ->when($archive, fn (Builder $q) => $q->whereHas('booking', $clear))
            ->when(! $archive, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->whereNull('booking_id')->orWhereDoesntHave('booking', $clear)))
            ->when($request->filled('user'), fn (Builder $q) => $q->where('user_id', (int) $request->query('user')))
            ->when($request->filled('type'), fn (Builder $q) => $q->where('auditable_type', (string) $request->query('type')))
            ->when($request->filled('event'), fn (Builder $q) => $q->where('event', (string) $request->query('event')))
            ->when($request->filled('record'), function (Builder $q) use ($request): void {
                $term = trim((string) $request->query('record'));
                $q->where(fn (Builder $inner) => $inner->where('auditable_label', 'like', '%'.$term.'%')->orWhere('auditable_id', ctype_digit($term) ? (int) $term : -1));
            })
            ->when($request->filled('ip'), fn (Builder $q) => $q->where('ip_address', 'like', trim((string) $request->query('ip')).'%'))
            ->when($request->filled('from'), fn (Builder $q) => $q->where('created_at', '>=', Carbon::parse((string) $request->query('from'), company_tz())->startOfDay()->utc()))
            ->when($request->filled('to'), fn (Builder $q) => $q->where('created_at', '<=', Carbon::parse((string) $request->query('to'), company_tz())->endOfDay()->utc()))
            ->latest('id');
    }
}
