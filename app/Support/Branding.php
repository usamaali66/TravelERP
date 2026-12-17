<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Company identity on printed documents: the logo from Settings (or the one shipped with the portal) and the contact line.
 */
final class Branding
{
    private const DEFAULT_LOGO = 'assets/img/company-logo.svg';

    /** Image types the PDF renderer can draw. */
    private const MIMES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];

    /**
     * The logo as a data URI, so it prints in a PDF without any web request.
     */
    public static function logo(): string
    {
        $uploaded = Settings::string('company_logo');
        $disk = Storage::disk('public');

        if ($uploaded !== '' && isset(self::MIMES[self::extension($uploaded)]) && $disk->exists($uploaded)) {
            return self::dataUri((string) $disk->get($uploaded), self::MIMES[self::extension($uploaded)]);
        }

        return self::dataUri((string) file_get_contents(public_path(self::DEFAULT_LOGO)), self::MIMES['svg']);
    }

    /** The logo file to embed in e-mails, which do not show SVG pictures. */
    public static function emailLogoPath(): string
    {
        $uploaded = Settings::string('company_logo');
        $disk = Storage::disk('public');

        if ($uploaded !== '' && in_array(self::extension($uploaded), ['png', 'jpg', 'jpeg'], true) && $disk->exists($uploaded)) {
            return $disk->path($uploaded);
        }

        return public_path('assets/img/company-logo.png');
    }

    /** The logo's web address, for an invoice pasted into an e-mail. */
    public static function emailLogoUrl(): string
    {
        $uploaded = Settings::string('company_logo');

        if ($uploaded !== '' && in_array(self::extension($uploaded), ['png', 'jpg', 'jpeg'], true)) {
            return asset('storage/'.$uploaded);
        }

        return asset('assets/img/company-logo.png');
    }

    public static function name(): string
    {
        return Settings::string('company_name', 'Your Flight Hub Ltd');
    }

    /**
     * Phone, e-mail and address, skipping what is not filled in.
     *
     * @return list<string>
     */
    public static function contacts(): array
    {
        return array_values(array_filter([
            Settings::string('company_phone'),
            Settings::string('company_email'),
            Settings::string('company_address'),
        ]));
    }

    public static function dataUri(string $bytes, string $mime): string
    {
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private static function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }
}
