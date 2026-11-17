<?php

namespace App\Services\Booking;

use Mews\Purifier\Facades\Purifier;

/**
 * Cleans the "Flight Details" rich text before it is stored (no stored XSS).
 * Allow-list: p, br, b, i, u, ul, ol, li, table tags, img, a, h1-h4.
 */
class HtmlSanitizer
{
    private const ALLOWED = 'p,br,b,strong,i,em,u,ul,ol,li,table,thead,tbody,tr,th,td,img[src|alt|width|height],a[href|title|target],h1,h2,h3,h4';

    public function clean(?string $html): ?string
    {
        if ($html === null || trim(strip_tags($html, '<img>')) === '') {
            return null;
        }

        $clean = Purifier::clean($html, [
            'HTML.Allowed' => self::ALLOWED,
            'HTML.TargetBlank' => true,
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],
            'AutoFormat.RemoveEmpty' => true,
            'Cache.SerializerPath' => storage_path('framework/cache'),
        ]);

        return trim((string) $clean) === '' ? null : (string) $clean;
    }
}
