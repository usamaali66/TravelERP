<?php

/**
 * Video-only demo extras for the isolated `yourflights_video` database.
 * Runs after DemoSeeder so every storyboard screen has believable, clearly fake records.
 * Everything goes through the app's own services, so the screens show real app behaviour.
 *
 * Run: node tools/app.mjs artisan tinker --execute "require base_path('video/tools/demo-extras.php');"
 */

use App\Enums\DraftStatus;
use App\Models\Booking;
use App\Models\DraftType;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Booking\DraftService;
use App\Services\Documents\DocumentService;
use App\Services\Leave\AttendanceService;
use App\Services\Leave\LeaveService;
use App\Services\Ledger\LedgerService;
use App\Services\Payment\PaymentService;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

if (config('database.connections.mysql.database') !== 'yourflights_video') {
    throw new RuntimeException('demo-extras only runs against the yourflights_video database.');
}

$creator = User::query()->whereHas('role', fn ($q) => $q->where('slug', Role::CREATOR))->orderBy('id')->firstOrFail();
auth()->setUser($creator);
$tz = Settings::timezone();
$now = Carbon::now($tz);
$user = fn (string $email) => User::query()->where('email', $email)->firstOrFail();
$bilal = $user('demo.agent1@example.test');
$ayesha = $user('demo.agent2@example.test');
$usman = $user('demo.agent3@example.test');
$sana = $user('demo.leader@example.test');
$hamza = $user('demo.manager@example.test');

/* 1. A few bookings created today, so "Today's Booking" and the top-bar chip have rows. */
$todayIds = Booking::query()->whereIn('created_by', [$bilal->id, $ayesha->id, $usman->id])
    ->where('stage', 'booking')->orderBy('id')->limit(5)->pluck('id');
foreach ($todayIds as $n => $id) {
    Booking::query()->whereKey($id)->update(['created_at' => $now->copy()->subMinutes(25 + $n * 47)->utc()]);
}

/* 2. Two weeks of attendance (Mon-Sat) with a few late arrivals and early leavers. */
$attendance = app(AttendanceService::class);
foreach ([$bilal, $ayesha, $usman, $sana, $hamza, $creator] as $k => $person) {
    for ($d = 14; $d >= 1; $d--) {
        $day = $now->copy()->subDays($d);
        if ($day->isSunday()) {
            continue;
        }
        $lateMinutes = (($d + $k) % 5 === 0) ? 18 + $k * 3 : -(5 + ($d * 3 + $k) % 9);
        $in = $day->copy()->setTime(9, 0)->addMinutes($lateMinutes);
        $out = (($d + $k) % 6 === 0) ? $day->copy()->setTime(17, 20 + $k) : $day->copy()->setTime(18, 5 + ($d % 20));
        $attendance->checkIn($person, $in);
        $attendance->checkOut($person, $out);
    }
}

/* 3. Leave: planned days first, then emergency, then unpaid. */
$leaves = app(LeaveService::class);
$leaves->apply($ayesha, $now->copy()->addDays(8)->toDateString(), $now->copy()->addDays(11)->toDateString(), 'Demo: family wedding', $creator);
$leaves->apply($bilal, $now->copy()->addDays(30)->toDateString(), $now->copy()->addDays(32)->toDateString(), 'Demo: winter break', $creator);
$leaves->apply($usman, $now->copy()->subDays(20)->toDateString(), $now->copy()->subDays(19)->toDateString(), 'Demo: unwell', $creator);
$leaves->apply($sana, $now->copy()->addDays(15)->toDateString(), $now->copy()->addDays(15)->toDateString(), 'Demo: personal day', $creator);

/* 4. Generic demo files (no real documents, no faces). */
$tmp = storage_path('app/private/video-demo-files');
if (! is_dir($tmp)) {
    mkdir($tmp, 0775, true);
}
$card = function (string $file, string $label, array $rgb) use ($tmp): string {
    $img = imagecreatetruecolor(900, 600);
    $bg = imagecolorallocate($img, ...$rgb);
    imagefill($img, 0, 0, $bg);
    $white = imagecolorallocate($img, 255, 255, 255);
    imagefilledrectangle($img, 40, 40, 860, 560, imagecolorallocatealpha($img, 255, 255, 255, 100));
    imagestring($img, 5, 70, 80, $label, $white);
    imagestring($img, 4, 70, 120, 'DEMO DOCUMENT - NOT VALID', $white);
    for ($i = 0; $i < 6; $i++) {
        imagefilledrectangle($img, 70, 200 + $i * 50, 600 - $i * 40, 220 + $i * 50, $white);
    }
    $path = $tmp.'/'.$file;
    imagepng($img, $path);
    imagedestroy($img);

    return $path;
};
$pdf = function (string $file, string $title) use ($tmp): string {
    $path = $tmp.'/'.$file;
    file_put_contents($path, Pdf::loadHTML('<h1 style="font-family:sans-serif;color:#2f6fed">'.$title.'</h1><p style="font-family:sans-serif">Demo document for the YourFlights promo video. Not a real ticket or invoice.</p>')->output());

    return $path;
};
$docs = app(DocumentService::class);
$upload = fn (Booking $b, string $path, string $name, string $mime, string $cat, User $by) => $docs->upload($b, new UploadedFile($path, $name, $mime, null, true), $cat, $by);

// The hero booking used across the booking, payments and documents scenes.
$star = Booking::query()->where('invoice_no', 'YFHL4')->firstOrFail();
$hero = User::query()->findOrFail($star->created_by);
$upload($star, $card('passport-1.png', 'PASSPORT', [47, 111, 237]), 'passport-passenger-1.png', 'image/png', 'passport', $hero);
$upload($star, $card('visa-1.png', 'VISA', [90, 180, 255]), 'visa-passenger-1.png', 'image/png', 'visa', $hero);
$upload($star, $pdf('eticket-1.pdf', 'E-ticket '.$star->invoice_no), 'e-ticket-'.$star->invoice_no.'.pdf', 'application/pdf', 'eticket', $hero);
$upload($star, $pdf('receipt-1.pdf', 'Payment receipt '.$star->invoice_no), 'receipt-'.$star->invoice_no.'.pdf', 'application/pdf', 'payment_receipt', $hero);
$upload($star, $pdf('supplier-1.pdf', 'Supplier invoice'), 'supplier-invoice-'.$star->invoice_no.'.pdf', 'application/pdf', 'supplier_invoice', $hero);

/* A second, partial payment from another source on the hero booking (receipt goes to the mail log). */
app(PaymentService::class)->record($star, [
    'amount' => '200.00', 'currency' => 'GBP', 'paid_at' => $now->copy()->subDays(2)->toDateString(),
    'method' => 'card_charge', 'source' => 'paypal', 'reference' => 'DEMO-PP-2041', 'note' => 'Demo second instalment',
], $hero);

/* 5. Drafts: date change and e-ticket, in different statuses. */
$drafts = app(DraftService::class);
$dateChange = DraftType::query()->where('slug', DraftType::DATE_CHANGE)->firstOrFail();
$eticket = DraftType::query()->where('slug', 'e-ticket')->firstOrFail();
$draftBookings = Booking::query()->whereIn('stage', ['booking', 'issued'])->orderBy('id')->limit(6)->get();
foreach ($draftBookings as $i => $booking) {
    $agent = User::query()->findOrFail($booking->created_by);
    $type = $i % 2 === 0 ? $dateChange : $eticket;
    $data = $drafts->defaults($type, $booking->load('passengers'));
    if ($type->is($dateChange)) {
        $data['new_departure_date'] = $booking->departure_date->copy()->addDays(7)->toDateString();
        $data['new_return_date'] = $booking->return_date?->copy()->addDays(7)->toDateString();
        $data['fare_difference'] = 25 + $i * 10;
        $data['change_fee'] = 40;
        $data['supplier_reply'] = 'Demo: new date confirmed by the supplier.';
    } else {
        $data['eticket_numbers'] = 'DEMO-176-00000'.($i + 10);
        $data['baggage'] = '2 x 23 kg';
        $data['issue_date'] = $now->toDateString();
    }
    $draft = $drafts->create($booking, $type, $data, 'Demo draft', $agent);
    $status = [DraftStatus::Draft, DraftStatus::Sent, DraftStatus::Approved, DraftStatus::Sent, DraftStatus::Draft, DraftStatus::Approved][$i];
    if ($status !== DraftStatus::Draft) {
        $drafts->changeStatus($draft, $status);
    }
}

/* 6. A supplier payment, so the ledger shows paid amounts and a running balance. */
$skyline = Supplier::query()->where('name', 'Demo Skyline Consolidators')->firstOrFail();
app(LedgerService::class)->recordPayment($skyline, [
    'paid_on' => $now->copy()->subDays(6)->toDateString(), 'amount' => '2500.00', 'currency' => 'GBP',
    'method' => 'bank_transfer', 'reference' => 'DEMO-SUP-001', 'note' => 'Demo payment',
], Booking::query()->where('supplier_id', $skyline->id)->orderBy('id')->limit(4)->pluck('id')->all(), $creator);

auth()->logout();
echo "Demo extras created.\n";
