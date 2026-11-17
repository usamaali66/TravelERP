<?php

namespace App\Services\Booking;

use App\Enums\BookingStage;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The booking lists (New, View, Issued, Clear, Flight reminder) with search, filters and sorting.
 * Shared by the list page and the CSV export so both always show the same rows.
 */
class BookingListQuery
{
    public const LISTS = [
        'new' => 'New',
        'view' => 'View',
        'issued' => 'Issued',
        'clear' => 'Clear',
        'reminder' => 'Flight reminder',
    ];

    public const SORTABLE = ['invoice_seq', 'customer_name', 'departure_date', 'return_date', 'sale_price', 'profit', 'received_total', 'remaining', 'due_date', 'created_at'];

    public static function list(Request $request): string
    {
        $list = (string) $request->query('list', 'view');

        return array_key_exists($list, self::LISTS) ? $list : 'view';
    }

    /**
     * @return Builder<Booking>
     */
    public function build(Request $request, User $user): Builder
    {
        $list = self::list($request);
        $query = Booking::query()->visibleTo($user)->with(['creator', 'supplier', 'airline', 'latestNote.author']);

        match ($list) {
            'new' => $query->where('stage', BookingStage::Booking->value),
            'issued' => $query->where('stage', BookingStage::Issued->value),
            'clear' => $query->where('stage', BookingStage::Clear->value),
            'reminder' => $query->inReminderWindow(),
            default => null,
        };

        $query->search($request->query('q'));

        foreach (['created_by' => 'agent', 'supplier_id' => 'supplier', 'airline_id' => 'airline'] as $column => $param) {
            if ($request->filled($param)) {
                $query->where($column, (int) $request->query($param));
            }
        }

        if ($list === 'view' && in_array($request->query('stage'), array_column(BookingStage::cases(), 'value'), true)) {
            $query->where('stage', $request->query('stage'));
        }
        if (in_array($request->query('payment_type'), ['full', 'partial'], true)) {
            $query->where('payment_type', $request->query('payment_type'));
        }
        if ($request->filled('source')) {
            $query->whereHas('payments', fn (Builder $payments) => $payments->where('source', (string) $request->query('source')));
        }
        if ($request->boolean('today')) {
            $query->createdToday();
        }
        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        $dateField = $request->query('date_field') === 'departure' ? 'departure_date' : 'created_at';
        if ($request->filled('from')) {
            $from = (string) $request->query('from');
            $dateField === 'created_at'
                ? $query->where('bookings.created_at', '>=', Carbon::parse($from, company_tz())->startOfDay()->utc())
                : $query->whereDate('departure_date', '>=', $from);
        }
        if ($request->filled('to')) {
            $to = (string) $request->query('to');
            $dateField === 'created_at'
                ? $query->where('bookings.created_at', '<=', Carbon::parse($to, company_tz())->endOfDay()->utc())
                : $query->whereDate('departure_date', '<=', $to);
        }

        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? (string) $request->query('sort') : ($list === 'reminder' ? 'departure_date' : 'created_at');
        $dir = $request->query('dir') === 'asc' || ($list === 'reminder' && ! $request->filled('dir')) ? 'asc' : 'desc';

        return $query->orderBy($sort, $dir)->orderByDesc('id');
    }
}
