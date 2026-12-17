<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The company logo as a picture, for invoices pasted into an e-mail. It is the logo already printed on every invoice,
 * and it is served by the portal itself so it works whichever folder the web host serves files from.
 */
class BrandLogoController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        return response()->file(Branding::emailLogoPath(), ['Cache-Control' => 'public, max-age=3600']);
    }
}
