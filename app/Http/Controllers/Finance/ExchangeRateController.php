<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCurrencyRequest;
use App\Http\Requests\SaveExchangeRateRequest;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Services\Currency\RateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manual exchange rates. Rows are never edited: a correction is a new row. No automatic fetch.
 */
class ExchangeRateController extends Controller
{
    public function index(Request $request, RateService $rates): View
    {
        $currencies = Currency::query()->orderByDesc('is_base')->orderBy('code')->get();
        $code = strtoupper((string) $request->query('currency', ''));

        $history = ExchangeRate::query()
            ->with('setter')
            ->when($code !== '', fn ($query) => $query->where('currency_code', $code))
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return view('finance.rates.index', [
            'currencies' => $currencies,
            'current' => $currencies->mapWithKeys(fn (Currency $currency): array => [$currency->code => $rates->find($currency->code)]),
            'history' => $history,
        ]);
    }

    public function create(Request $request): View
    {
        return view('finance.rates.create', [
            'currencies' => Currency::query()->where('is_base', false)->where('is_active', true)->orderBy('code')->pluck('name', 'code'),
            'selected' => strtoupper((string) $request->query('currency', '')),
        ]);
    }

    public function store(SaveExchangeRateRequest $request): RedirectResponse
    {
        ExchangeRate::query()->create([...$request->validated(), 'set_by' => $this->user()->id]);

        return $this->done('finance.rates.index', 'Exchange rate added');
    }

    /**
     * Add a currency (it then needs a rate before it can be used).
     */
    public function currency(SaveCurrencyRequest $request): RedirectResponse
    {
        Currency::query()->create([...$request->validated(), 'is_base' => false, 'is_active' => true]);

        return $this->done('finance.rates.create', 'Currency added. Now add its exchange rate.', ['currency' => $request->validated('code')]);
    }
}
