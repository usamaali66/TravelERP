<?php

namespace App\Http\Controllers\Api;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicInquiryRequest;
use App\Models\Inquiry;
use App\Services\Notifications\DiscordAlerts;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/public/inquiries: inquiries sent by the website (staff add their own on the Inquiries page).
 * Protected by the X-Inquiry-Key header (INQUIRY_API_KEY) and throttled to 30 a minute.
 * Each one is posted to the #new-leads Discord channel.
 */
class PublicInquiryController extends Controller
{
    public function __invoke(StorePublicInquiryRequest $request, DiscordAlerts $discord): JsonResponse
    {
        $inquiry = Inquiry::query()->create([
            ...$request->validated(),
            'status' => InquiryStatus::Intake,
        ]);

        $discord->newLead($inquiry);

        return response()->json(['id' => $inquiry->id, 'status' => 'received'], 201);
    }
}
