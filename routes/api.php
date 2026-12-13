<?php

use App\Http\Controllers\Api\CronController;
use App\Http\Controllers\Api\PublicInquiryController;
use Illuminate\Support\Facades\Route;

/*
| Public inquiry API. The website posts enquiries here; the request must carry the
| X-Inquiry-Key header (INQUIRY_API_KEY in .env). Throttled to 30 requests a minute.
*/
Route::post('public/inquiries', PublicInquiryController::class)
    ->middleware('throttle:inquiries')
    ->name('api.public.inquiries.store');

/*
| Cron by URL (cron-job.org and similar): GET /api/cron/run?key=CRON_KEY every minute.
| run = due scheduled jobs + queue, queue = queue only, the others run one job now. See CronController.
*/
foreach (['run', 'queue', ...array_keys(CronController::TASKS)] as $task) {
    Route::get('cron/'.$task, CronController::class)
        ->defaults('task', $task)
        ->middleware('throttle:cron')
        ->name('cron.'.$task);
}
