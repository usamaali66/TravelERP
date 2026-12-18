<?php

use App\Models\BankAccount;
use App\Models\Booking;
use App\Models\Role;
use App\Notifications\PortalNotification;
use App\Services\Payment\PaymentService;

/*
| An admin (the Creator role) is told, in a prominent way, whenever a payment is added, with a link to match it in
| Bank reconciliation. Nobody else gets this notification.
*/

function paymentData(string $amount = '250.00'): array
{
    return ['amount' => $amount, 'currency' => 'GBP', 'paid_at' => company_today()->toDateString(), 'method' => 'bank_transfer', 'source' => 'bank_transfer', 'reference' => 'REF-1'];
}

test('every admin is told when a payment is added, with a link to bank reconciliation', function () {
    $admin = userWithRole('creator');
    $otherAdmin = userWithRole('creator');
    $agent = userWithRole('agent', ['name' => 'Elsa Agent']);
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Bravey Murindagomo']);

    $payment = app(PaymentService::class)->record($booking, paymentData(), $agent, sendReceipt: false);

    foreach ([$admin, $otherAdmin] as $recipient) {
        $item = $recipient->notifications()->first();
        expect($recipient->notifications)->toHaveCount(1)
            ->and($item->data['kind'])->toBe(PortalNotification::PAYMENT_ADDED)
            ->and($item->data['priority'])->toBeTrue()
            ->and($item->data['title'])->toContain('GBP 250.00')
            ->and($item->data['message'])->toContain('Elsa Agent')->toContain($booking->invoice_no)->toContain('Bravey Murindagomo')->toContain('Bank reconciliation')
            ->and($item->data['url'])->toBe(route('finance.reconciliation.index').'#receipt-'.$payment->id)
            ->and($item->data['payment_id'])->toBe($payment->id);
    }
})->group('NTF-PAY');

test('only admins get the payment notification, not agents or the person who added it', function () {
    $agent = userWithRole('agent');
    $leader = userWithRole('team-leader');
    $manager = userWithRole('team-manager');
    $admin = userWithRole('creator');
    $inactive = userWithRole('creator', ['is_active' => false]);
    $booking = Booking::factory()->ownedBy($agent)->create();

    app(PaymentService::class)->record($booking, paymentData(), $agent, sendReceipt: false);
    app(PaymentService::class)->record($booking, paymentData('10.00'), $admin, sendReceipt: false);

    expect($agent->notifications)->toHaveCount(0)
        ->and($leader->notifications)->toHaveCount(0)
        ->and($manager->notifications)->toHaveCount(0)
        ->and($inactive->notifications)->toHaveCount(0)
        ->and($admin->notifications)->toHaveCount(1); // the first payment; the admin's own is not announced to the admin
})->group('NTF-PAY');

test('a payment typed in while making a booking is announced too', function () {
    $admin = userWithRole('creator');
    $agent = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    app(PaymentService::class)->record($booking, paymentData('99.00'), $agent, sendReceipt: false);

    expect($admin->notifications()->count())->toBe(1);
})->group('NTF-PAY');

test('the feed hands the admin the unread payment alerts for the pop-up, sound and desktop notification', function () {
    $admin = userWithRole('creator');
    $agent = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    app(PaymentService::class)->record($booking, paymentData(), $agent, sendReceipt: false);
    $this->actingAs($admin);

    $alerts = $this->getJson(route('notifications.feed'))->assertOk()->json('alerts');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toContain('GBP 250.00')
        ->and($alerts[0]['url'])->toBe(route('notifications.open', $alerts[0]['id']))
        ->and($alerts[0]['age'])->toBeLessThan(60);

    // Opening it marks it read, and it is not offered again.
    $this->get($alerts[0]['url'])->assertRedirect();
    expect($this->getJson(route('notifications.feed'))->json('alerts'))->toBe([]);
})->group('NTF-PAY');

test('an ordinary notification is not a prominent alert', function () {
    $agent = userWithRole('agent');
    $agent->notify(new PortalNotification(PortalNotification::FLIGHT_REMINDER, 'Flight tomorrow', 'YFHL1 flies tomorrow'));
    $this->actingAs($agent);

    expect($this->getJson(route('notifications.feed'))->json('alerts'))->toBe([]);
})->group('NTF-PAY');

test('the page of an admin polls for alerts and shows the sound and desktop tools, other pages do not', function () {
    actingAsRole('creator');
    $this->get(route('dashboard'))->assertOk()->assertSee('yf-priority-poll', false)->assertSee('data-alert-tools', false);

    $this->actingAs(userWithRole('agent'));
    $this->get(route('dashboard'))->assertOk()->assertDontSee('yf-priority-poll', false)->assertDontSee('data-alert-tools', false);
})->group('NTF-PAY');

test('the bell and the list show an unread payment alert prominently', function () {
    $admin = userWithRole('creator');
    $agent = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    app(PaymentService::class)->record($booking, paymentData(), $agent, sendReceipt: false);
    $this->actingAs($admin);

    $this->get(route('dashboard'))->assertSee('header-notification is-unread is-priority', false);
    $this->get(route('notifications.index'))->assertSee('row-priority', false)->assertSee('Payment received');
})->group('NTF-PAY');

test('the unmatched receipt a notification points to can be found on the reconciliation page', function () {
    BankAccount::factory()->create(['currency' => 'GBP', 'is_active' => true]);
    $agent = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $payment = app(PaymentService::class)->record($booking, paymentData(), $agent, sendReceipt: false);
    actingAsRole('creator');

    $this->get(route('finance.reconciliation.index'))->assertOk()->assertSee('id="receipt-'.$payment->id.'"', false);
})->group('NTF-PAY');
