<?php

use App\Models\Airline;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Supplier;
use App\Services\Booking\CustomerService;

/*
| Phase 2: suppliers, airlines, currencies, exchange rates, customers.
*/

test('suppliers follow list, add, edit and delete with confirmation', function () {
    actingAsRole('creator');

    $this->post(route('sales.suppliers.store'), ['name' => 'Sky Consolidators', 'billing_currency' => 'PKR', 'is_active' => '1'])
        ->assertRedirect(route('sales.suppliers.index'))->assertSessionHas('toast.message', 'Supplier added');
    $this->post(route('sales.suppliers.store'), ['name' => 'Sky Consolidators', 'billing_currency' => 'GBP'])->assertSessionHasErrors('name');
    $this->post(route('sales.suppliers.store'), ['name' => 'Bad Currency', 'billing_currency' => 'EUR'])->assertSessionHasErrors('billing_currency');

    $supplier = Supplier::query()->where('name', 'Sky Consolidators')->firstOrFail();
    $this->put(route('sales.suppliers.update', $supplier->id), ['name' => 'Sky Consolidators Ltd', 'billing_currency' => 'USD', 'is_active' => '0'])
        ->assertSessionHas('toast.message', 'Supplier updated');
    expect($supplier->fresh()->billing_currency)->toBe('USD')->and($supplier->fresh()->is_active)->toBeFalse();

    $this->get(route('sales.suppliers.export'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $this->get(route('sales.suppliers.delete', $supplier->id))->assertOk()->assertSee('Delete Sky Consolidators Ltd?');
    $this->delete(route('sales.suppliers.destroy', $supplier->id))->assertRedirect(route('sales.suppliers.index'));
    $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
})->group('LST-01');

test('airline codes are unique and upper-cased', function () {
    actingAsRole('creator');

    $this->post(route('sales.airlines.store'), ['code' => 'ek', 'name' => 'Emirates', 'via_note' => 'via Dubai'])->assertSessionHasNoErrors();
    expect(Airline::query()->where('code', 'EK')->exists())->toBeTrue();

    $this->post(route('sales.airlines.store'), ['code' => 'EK', 'name' => 'Duplicate'])->assertSessionHasErrors('code');
})->group('LST-01');

test('agents can see suppliers and airlines but cannot change them', function () {
    actingAsRole('agent');

    $this->get(route('sales.suppliers.index'))->assertOk()->assertDontSee('Add supplier');
    $this->assertDenied($this->post(route('sales.suppliers.store'), ['name' => 'X', 'billing_currency' => 'GBP']));
    $this->assertDatabaseMissing('suppliers', ['name' => 'X']);
})->group('ROL-08');

test('the creator adds exchange rates and rows are never edited', function () {
    $creator = actingAsRole('creator');

    $this->post(route('finance.rates.store'), ['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => '2026-03-01'])
        ->assertRedirect(route('finance.rates.index'))->assertSessionHas('toast.message', 'Exchange rate added');
    $this->post(route('finance.rates.store'), ['currency_code' => 'GBP', 'rate_to_gbp' => '2', 'effective_date' => '2026-03-01'])
        ->assertSessionHasErrors('currency_code');
    $this->post(route('finance.rates.store'), ['currency_code' => 'USD', 'rate_to_gbp' => '0', 'effective_date' => '2026-03-01'])
        ->assertSessionHasErrors('rate_to_gbp');

    $rate = ExchangeRate::query()->where('currency_code', 'PKR')->firstOrFail();
    expect($rate->set_by)->toBe($creator->id);

    $this->get(route('finance.rates.index'))->assertOk()->assertSee('0.0028');

    // There is no edit or delete route for rates.
    expect(app('router')->has('finance.rates.edit'))->toBeFalse()
        ->and(app('router')->has('finance.rates.destroy'))->toBeFalse();
})->group('CUR-01', 'CUR-03');

test('a new currency can be added and then given a rate', function () {
    actingAsRole('creator');

    $this->post(route('finance.rates.currency'), ['code' => 'eur', 'name' => 'Euro', 'symbol' => '€'])
        ->assertRedirect(route('finance.rates.create', ['currency' => 'EUR']));
    $this->post(route('finance.rates.store'), ['currency_code' => 'EUR', 'rate_to_gbp' => '0.85', 'effective_date' => '2026-03-01'])->assertSessionHasNoErrors();

    expect(Currency::codes())->toContain('EUR');
})->group('CUR-01');

test('exchange rates are only for the creator by default', function () {
    actingAsRole('team-manager');

    $this->assertDenied($this->get(route('finance.rates.index')));
})->group('ROL-08');

test('customers are matched by normalized phone or e-mail, never by name', function () {
    $service = app(CustomerService::class);

    $first = $service->findOrCreate(['name' => 'Ali Khan', 'phone' => '+44 7700 900123', 'email' => 'ali@example.test']);
    $same = $service->findOrCreate(['name' => 'Ali K.', 'phone' => '07700 900123']);
    $byEmail = $service->findOrCreate(['name' => 'Ali Khan', 'email' => ' ALI@example.test ']);
    $namesake = $service->findOrCreate(['name' => 'Ali Khan', 'phone' => '+44 7700 900999']);

    expect($same->id)->toBe($first->id)
        ->and($byEmail->id)->toBe($first->id)
        ->and($namesake->id)->not->toBe($first->id)
        ->and(Customer::query()->count())->toBe(2);
})->group('CUS-03');

test('a creator can manage customers and see the history page', function () {
    actingAsRole('creator');

    $this->post(route('sales.customers.store'), ['title' => 'mrs', 'name' => 'Hina Shah', 'phone' => '+92 300 1234567'])->assertSessionHasNoErrors();
    $customer = Customer::query()->where('name', 'Hina Shah')->firstOrFail();

    $this->get(route('sales.customers.show', $customer->id))->assertOk()->assertSee('Customer history')->assertSee('Mrs Hina Shah');
    $this->post(route('sales.customers.store'), ['name' => 'No Contact'])->assertSessionHasErrors(['phone', 'email']);
})->group('CUS-04');

test('the creator gets customer suggestions from everyone', function () {
    actingAsRole('creator');
    Customer::query()->create(['name' => 'Zara Ahmed', 'phone' => '+44 7700 900111', 'email' => 'zara@example.test']);
    Customer::query()->create(['name' => 'Omar Farooq', 'phone' => '+44 7700 900222']);

    $this->getJson(route('sales.customers.suggest', ['q' => 'zara']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zara Ahmed');
    $this->getJson(route('sales.customers.suggest', ['q' => '900222']))->assertOk()->assertJsonPath('data.0.name', 'Omar Farooq');
    $this->getJson(route('sales.customers.suggest', ['q' => 'z']))->assertOk()->assertJsonCount(0, 'data');
})->group('CUS-02');

test('an agent gets no suggestions for customers outside their bookings', function () {
    actingAsRole('agent');
    Customer::query()->create(['name' => 'Zara Ahmed', 'phone' => '+44 7700 900111']);

    $this->getJson(route('sales.customers.suggest', ['q' => 'zara']))->assertOk()->assertJsonCount(0, 'data');
    $this->get(route('sales.customers.index'))->assertOk()->assertDontSee('Zara Ahmed');
})->group('CUS-02', 'ROL-02');
