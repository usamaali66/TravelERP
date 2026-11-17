<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Audit trail foundation (section 18): every change is recorded with user, role, time and IP;
| only changed fields are stored; secrets are never stored; entries are immutable.
*/

test('creating, updating and deleting a record each write an audit entry', function () {
    $creator = actingAsRole('creator');

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->post(route('people.departments.store'), ['name' => 'Ticketing']);
    $department = Department::query()->where('name', 'Ticketing')->firstOrFail();

    $this->put(route('people.departments.update', $department->id), ['name' => 'Ticketing desk']);
    $this->delete(route('people.departments.destroy', $department->id));

    $events = AuditLog::query()
        ->where('auditable_type', $department->getMorphClass())
        ->where('auditable_id', $department->id)
        ->orderBy('id')
        ->get();

    expect($events->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($events[0]->user_id)->toBe($creator->id)
        ->and($events[0]->user_name)->toBe($creator->name)
        ->and($events[0]->role_name)->toBe('Creator')
        ->and($events[0]->ip_address)->toBe('198.51.100.7')
        // Only the changed field is stored on update.
        ->and($events[1]->old_values)->toBe(['name' => 'Ticketing'])
        ->and($events[1]->new_values)->toBe(['name' => 'Ticketing desk']);
})->group('AUD-01', 'AUD-02');

test('passwords and tokens are never written to the audit trail', function () {
    actingAsRole('creator');

    $this->post(route('people.users.store'), [
        'name' => 'Secret Keeper', 'email' => 'secret@example.test', 'password' => 'super-secret-password',
        'role_id' => roleId('agent'), 'basic_salary' => '1000', 'shift_start' => '09:00', 'shift_end' => '18:00',
    ])->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'secret@example.test')->firstOrFail();
    $this->post(route('people.users.password', $user->id), ['password' => 'another-secret-pass', 'password_confirmation' => 'another-secret-pass']);

    $dump = AuditLog::query()->where('auditable_id', $user->id)->where('auditable_type', $user->getMorphClass())->get()
        ->map(fn (AuditLog $entry) => json_encode([$entry->old_values, $entry->new_values]))->implode(' ');

    expect($dump)->not->toContain('super-secret-password')
        ->and($dump)->not->toContain('another-secret-pass')
        ->and($dump)->not->toContain($user->fresh()->password)
        ->and($dump)->toContain('"password":"changed"');
})->group('AUD-04');

test('an audit entry cannot be updated through the model', function () {
    actingAsRole('creator');
    $this->post(route('people.departments.store'), ['name' => 'Immutable']);
    $entry = AuditLog::query()->latest('id')->firstOrFail();

    expect(fn () => $entry->update(['event' => 'tampered']))->toThrow(LogicException::class);
    expect($entry->fresh()->event)->not->toBe('tampered');
})->group('AUD-05');

test('an audit entry cannot be deleted through the model', function () {
    actingAsRole('creator');
    $this->post(route('people.departments.store'), ['name' => 'Immutable']);
    $entry = AuditLog::query()->latest('id')->firstOrFail();

    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    $this->assertDatabaseHas('audit_logs', ['id' => $entry->id]);
})->group('AUD-05');

test('the database itself rejects update and delete of audit rows', function () {
    actingAsRole('creator');
    $this->post(route('people.departments.store'), ['name' => 'Immutable']);
    $id = AuditLog::query()->max('id');

    expect(fn () => DB::table('audit_logs')->where('id', $id)->update(['event' => 'tampered']))->toThrow(QueryException::class);
    expect(fn () => DB::table('audit_logs')->where('id', $id)->delete())->toThrow(QueryException::class);

    $this->assertDatabaseHas('audit_logs', ['id' => $id]);
    expect(DB::table('audit_logs')->where('id', $id)->value('event'))->not->toBe('tampered');
})->group('AUD-05');

test('no route exists that could change or remove an audit entry', function () {
    $writes = collect(app('router')->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.audit'))
        ->reject(fn ($route) => in_array('GET', $route->methods(), true))
        ->map(fn ($route) => $route->getName())
        ->all();

    expect($writes)->toBe([]);
})->group('AUD-05');

test('signing out and restoring a deleted booking are recorded as their own events', function () {
    $user = actingAsRole('creator');
    $booking = Booking::factory()->create();
    $booking->delete();
    Booking::withTrashed()->findOrFail($booking->id)->restore();

    $this->post(route('logout'))->assertRedirect();

    expect(AuditLog::query()->where('event', 'restored')->where('auditable_id', $booking->id)->where('auditable_type', Booking::class)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'logout')->where('user_id', $user->id)->exists())->toBeTrue();
})->group('AUD-03');
