<?php

namespace App\Http\Controllers\Api;

use App\Enums\InquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePublicInquiryRequest;
use App\Models\Inquiry;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/public/inquiries: the only way an inquiry enters the portal.
 * Protected by the X-Inquiry-Key header (INQUIRY_API_KEY) and throttled to 30 a minute.
 */
class PublicInquiryController extends Controller
{
    public function __invoke(StorePublicInquiryRequest $request): JsonResponse
    {
        $inquiry = Inquiry::query()->create([
            ...$request->validated(),
            'status' => InquiryStatus::New,
        ]);

        return response()->json(['id' => $inquiry->id, 'status' => 'received'], 201);
    }
}
