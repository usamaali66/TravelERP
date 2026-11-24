<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LookupValue;
use App\Support\Lookup;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/*
| Settings (business numbers live in the database) and lookups (dropdown lists as data).
*/

/**
 * The current settings as the form would post them, with overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function settingsInput(array $overrides = []): array
{
    $values = [];
    foreach (config('yourflights.settings') as $key => [$default, $type]) {
        if ($type !== 'image') {
            $values[$key] = Settings::string($key, (string) $default);
        }
    }

    return ['settings' => [...$values, ...$overrides]];
}

test('every setting is seeded with its default', function () {
    foreach (config('yourflights.settings') as $key => [$default]) {
        expect(Settings::string($key))->toBe((string) $default, "Setting {$key}");
    }

    expect(Settings::int('reminder_min_days'))->toBe(1)
        ->and(Settings::int('reminder_max_days'))->toBe(3)
        ->and(Settings::intList('reminder_send_days'))->toBe([3, 1])
        ->and(Settings::int('working_days_per_month'))->toBe(26)
        ->and(Settings::string('invoice_prefix'))->toBe('YFHL')
        ->and(Settings::bool('animations_enabled'))->toBeTrue()
        ->and(Settings::timezone())->toBe('Asia/Karachi');
})->group('SET-01');

test('the creator can change settings and the change is audited', function () {
    $creator = actingAsRole('creator');

    $this->get(route('admin.settings.edit'))->assertOk()->assertSee('Working days per month');

    $this->put(route('admin.settings.update'), settingsInput(['working_days_per_month' => '24', 'company_name' => 'Sky Travel']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.index'));

    expect(Settings::int('working_days_per_month'))->toBe(24)
        ->and(Settings::string('company_name'))->toBe('Sky Travel');

    $entry = AuditLog::query()->where('auditable_label', 'Working days per month')->latest('id')->firstOrFail();
    expect($entry->user_id)->toBe($creator->id)
        ->and($entry->old_values['value'])->toBe('26')
        ->and($entry->new_values['value'])->toBe('24');

    // Unchanged settings are not rewritten, so they leave no audit noise.
    expect(AuditLog::query()->where('auditable_label', 'Rows per page')->exists())->toBeFalse();
})->group('SET-01', 'AUD-01');

test('the company name from settings is shown in the page shell', function () {
    actingAsRole('creator');
    Settings::set('company_name', 'Sky Travel');

    $this->get(route('profile.show'))->assertOk()->assertSee('Sky Travel');
})->group('NAV-01');

test('the live clock runs in the company time zone from settings', function () {
    actingAsRole('agent');
    $this->travelTo(Carbon::parse('2026-11-17 21:30:00', 'UTC'));

    $this->get(route('dashboard'))->assertOk()->assertSee('data-clock="Asia/Karachi"', false)->assertSee('18 Nov 2026');

    Settings::set('timezone', 'Europe/London');
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('data-clock="Europe/London"', false)
        ->assertSee('17 Nov 2026')
        ->assertSee('clock-digit', false);

    expect(File::get(public_path('assets/app/app.js')))->toContain('timeZone: zone')->toContain('setInterval(update, 1000)');
})->group('NAV-04');

test('invalid settings are refused', function (array $overrides, string $field) {
    actingAsRole('creator');

    $this->put(route('admin.settings.update'), settingsInput($overrides))->assertSessionHasErrors($field);
})->with([
    'unknown time zone' => [['timezone' => 'Mars/Olympus'], 'settings.timezone'],
    'unknown attendance time zone' => [['attendance_timezone' => 'Mars/Olympus'], 'settings.attendance_timezone'],
    'window ends before it starts' => [['reminder_min_days' => '5', 'reminder_max_days' => '2'], 'settings.reminder_max_days'],
    'send days not a list' => [['reminder_send_days' => 'three,one'], 'settings.reminder_send_days'],
    'working days out of range' => [['working_days_per_month' => '0'], 'settings.working_days_per_month'],
    'negative bonus' => [['profit_bonus_amount_pkr' => '-5'], 'settings.profit_bonus_amount_pkr'],
    'empty invoice prefix' => [['invoice_prefix' => ''], 'settings.invoice_prefix'],
    'unknown currency' => [['base_currency' => 'XXX'], 'settings.base_currency'],
])->group('SET-01');

test('lookup lists are seeded and read in order', function () {
    expect(Lookup::options('titles'))->toBe(['mr' => 'Mr', 'mrs' => 'Mrs', 'miss' => 'Miss', 'ms' => 'Ms', 'dr' => 'Dr', 'prof' => 'Prof'])
        ->and(Lookup::options('booking_classes'))->toHaveCount(4)
        ->and(Lookup::options('payment_methods'))->toBe(['card_charge' => 'Card Charge', 'payment_link' => 'Payment Link', 'bank_transfer' => 'Bank Transfer'])
        ->and(Lookup::options('payment_sources'))->toBe(['paypal' => 'PayPal', 'teya' => 'Teya', 'bank_transfer' => 'Bank Transfer', 'other' => 'Other'])
        ->and(Lookup::label('flight_types', 'round'))->toBe('Round');
})->group('LKP-01', 'PAY-01', 'PAY-06');

test('a new lookup value appears in the list without a code change', function () {
    actingAsRole('creator');

    $this->post(route('admin.lookups.store'), ['group' => 'booking_classes', 'label' => 'Premium Business', 'is_active' => '1', 'sort' => '25'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.lookups.index'));

    expect(Lookup::options('booking_classes'))->toHaveKey('premium_business')
        ->and(array_keys(Lookup::options('booking_classes'))[2])->toBe('premium_business');
})->group('LKP-01');

test('a lookup can be renamed and deactivated but its key never changes', function () {
    actingAsRole('creator');
    $value = LookupValue::query()->where(['group' => 'payment_sources', 'key' => 'other'])->firstOrFail();

    $this->put(route('admin.lookups.update', $value->id), ['label' => 'Something else', 'key' => 'renamed', 'group' => 'titles', 'is_active' => '0'])
        ->assertSessionHasNoErrors();

    $fresh = $value->fresh();
    expect($fresh->label)->toBe('Something else')
        ->and($fresh->key)->toBe('other')
        ->and($fresh->group)->toBe('payment_sources')
        ->and($fresh->is_active)->toBeFalse()
        ->and(Lookup::options('payment_sources'))->not->toHaveKey('other')
        // A record that already uses the value keeps showing it.
        ->and(Lookup::options('payment_sources', 'other'))->toHaveKey('other')
        ->and(Lookup::label('payment_sources', 'other'))->toBe('Something else');
})->group('LKP-01');

test('duplicate lookup keys in one list are refused', function () {
    actingAsRole('creator');

    $this->post(route('admin.lookups.store'), ['group' => 'titles', 'label' => 'Mr', 'key' => 'mr'])->assertSessionHasErrors('key');
})->group('LKP-01');

test('an unused lookup value can be deleted through the confirmation page', function () {
    actingAsRole('creator');
    $value = LookupValue::query()->create(['group' => 'titles', 'key' => 'sir', 'label' => 'Sir', 'sort' => 70]);

    $this->get(route('admin.lookups.delete', $value->id))->assertOk()->assertSee('Delete Sir?');
    $this->delete(route('admin.lookups.destroy', $value->id))->assertRedirect(route('admin.lookups.index'));

    $this->assertDatabaseMissing('lookup_values', ['id' => $value->id]);
    expect(Lookup::options('titles'))->not->toHaveKey('sir');
})->group('LKP-01');

test('lookups can be reordered by drag and drop', function () {
    actingAsRole('creator');
    $ids = LookupValue::query()->where('group', 'flight_types')->orderBy('sort')->pluck('id')->all();

    $this->postJson(route('admin.lookups.reorder'), ['group' => 'flight_types', 'ids' => array_reverse($ids)])->assertOk();

    expect(array_keys(Lookup::options('flight_types')))->toBe(['round', 'one_way']);
})->group('LKP-01');

test('departments in use cannot be deleted', function () {
    actingAsRole('creator');
    $department = Department::query()->create(['name' => 'Ticketing']);
    userWithRole('agent', ['department_id' => $department->id]);

    $this->get(route('people.departments.delete', $department->id))->assertOk()->assertSee('used by 1 employee');
    $this->delete(route('people.departments.destroy', $department->id))->assertRedirect(route('people.departments.delete', $department->id));
    $this->assertDatabaseHas('departments', ['id' => $department->id]);
})->group('ORG-01');

test('departments and designations follow list, add, edit, delete', function () {
    actingAsRole('creator');

    $this->post(route('people.departments.store'), ['name' => 'Visas'])->assertRedirect(route('people.departments.index'))->assertSessionHas('toast.message', 'Department added');
    $this->post(route('people.departments.store'), ['name' => 'Visas'])->assertSessionHasErrors('name');

    $department = Department::query()->where('name', 'Visas')->firstOrFail();
    $this->put(route('people.departments.update', $department->id), ['name' => 'Visa desk'])->assertSessionHas('toast.message', 'Department updated');
    $this->get(route('people.departments.index', ['q' => 'Visa']))->assertOk()->assertSee('Visa desk');
    $this->delete(route('people.departments.destroy', $department->id))->assertSessionHas('toast.message', 'Department deleted');

    $this->post(route('people.designations.store'), ['name' => 'Senior Agent'])->assertRedirect(route('people.designations.index'));
    $this->assertDatabaseHas('designations', ['name' => 'Senior Agent']);
})->group('ORG-01');
