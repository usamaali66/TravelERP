<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Ledger\WeeklyCostService;
use App\Support\Lookup;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Weekly ticket costs: what each consolidator is owed for the week, and "Mark as paid".
 */
class WeeklyCostController extends Controller
{
    public function __construct(private readonly WeeklyCostService $weekly) {}

    public function index(Request $request): View
    {
        $monday = self::monday($request->query('week'));
        [$from, $to] = self::range($request->query('from'), $request->query('to'));
        $start = $from === null ? $monday : Carbon::parse($from);
        $rows = $this->weekly->week($start, $to === null ? null : Carbon::parse($to));

        return view('finance.ledger.weekly', [
            'rows' => $rows,
            'monday' => $monday,
            'from' => $from,
            'to' => $to,
            'thisWeek' => self::monday(null),
            'total' => Money::round(Money::add('0', ...$rows->pluck('total')->all())),
            'unpaid' => Money::round(Money::add('0', ...$rows->pluck('unpaid')->all())),
            'before' => $this->weekly->unpaidBefore($start),
            'methods' => Lookup::options('payment_methods'),
        ]);
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'week' => ['nullable', 'date_format:Y-m-d'],
            'bookings' => ['nullable', 'array'],
            'bookings.*' => ['integer'],
            'costs' => ['nullable', 'array'],
            'costs.*' => ['integer'],
            'only' => ['nullable', 'string', 'regex:/^(bookings|costs):\d+$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => ['required', 'date'],
            'method' => ['nullable', Rule::in(Lookup::keys('payment_methods'))],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        // "Mark as paid" on one row pays that ticket only, whatever else is ticked.
        if (! empty($data['only'])) {
            [$kind, $id] = explode(':', $data['only']);
            $data = [...$data, 'bookings' => [], 'costs' => [], $kind => [(int) $id]];
        }

        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        $payments = $this->weekly->pay($supplier, $data, $this->user());

        return $this->done(
            'finance.ledger.weekly',
            'Paid '.$supplier->name.': '.$payments->map(fn (SupplierPayment $payment): string => money($payment->amount, $payment->currency))->implode(' and '),
            array_filter(['week' => self::monday($data['week'] ?? null)->toDateString(), 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null]),
        );
    }

    /**
     * The calendar filter. With only one side chosen, the other is filled in: a week after "from", or a week before "to".
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function range(mixed $from, mixed $to): array
    {
        $valid = fn (mixed $date): ?string => is_string($date) && Carbon::hasFormat($date, 'Y-m-d') ? $date : null;
        [$from, $to] = [$valid($from), $valid($to)];

        if ($from === null && $to === null) {
            return [null, null];
        }

        return [
            $from ?? Carbon::parse($to)->subDays(6)->toDateString(),
            $to ?? Carbon::parse($from)->addDays(6)->toDateString(),
        ];
    }

    /**
     * The Monday of the week a date falls in; this week when the date is missing or not a date.
     */
    public static function monday(mixed $date): Carbon
    {
        $valid = is_string($date) && Carbon::hasFormat($date, 'Y-m-d');

        return Carbon::parse($valid ? $date : company_today()->toDateString())->startOfWeek(Carbon::MONDAY);
    }
}
