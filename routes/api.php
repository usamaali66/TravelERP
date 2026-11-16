<?php

use App\Http\Controllers\Api\PublicInquiryController;
use Illuminate\Support\Facades\Route;

/*
| Public inquiry API. The website posts enquiries here; the request must carry the
| X-Inquiry-Key header (INQUIRY_API_KEY in .env). Throttled to 30 requests a minute.
*/
Route::post('public/inquiries', PublicInquiryController::class)
    ->middleware('throttle:inquiries')
    ->name('api.public.inquiries.store');
