<?php

namespace App\Services\Invoice;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Document;
use App\Services\Documents\DocumentService;
use App\Support\Branding;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Everything the customer's invoice shows. Supplier cost, card charges and profit are never part of it.
 */
class InvoiceDocument
{
    /** Airline-logo hosts of the PNR converters the agents use. Nothing else is ever fetched. */
    private const LOGO_HOSTS = ['pnrexpert.b-cdn.net', 'www.pnrconverter.com', 'www.pnrdecoder.com'];

    public function __construct(
        private readonly ItineraryParser $itinerary,
        private readonly DocumentService $documents,
    ) {}

    /**
     * @param  bool  $embedImages  true for the PDF: pictures are put inside the file
     * @return array<string, mixed>
     */
    public function data(Booking $booking, bool $embedImages = false): array
    {
        $booking->loadMissing(['passengers', 'airline', 'creator', 'payments']);

        $items = $this->itinerary->parse($booking->flight_details);
        if ($embedImages) {
            foreach ($items as $i => $item) {
                $items[$i]['logo'] = $item['logo'] === '' ? '' : $this->embed($item['logo'], $booking);
            }
        }

        return [
            'booking' => $booking,
            'items' => array_values(array_filter($items, fn (array $item): bool => $item['type'] !== 'image' || $item['logo'] !== '')),
            'ageGroups' => $booking->passengers->mapWithKeys(fn (BookingPassenger $p): array => [$p->id => $this->ageGroup($p, $booking)])->all(),
            'terms' => $this->terms(),
        ];
    }

    /**
     * Itinerary pictures for the copy that is pasted into an e-mail: airline logos keep their public web address,
     * the booking's own uploaded pictures (not public) travel inside the copy.
     *
     * @param  list<array<string, string>>  $items
     * @return list<array<string, string>>
     */
    public function emailItems(Booking $booking, array $items): array
    {
        foreach ($items as $i => $item) {
            $public = in_array((string) parse_url($item['logo'], PHP_URL_HOST), self::LOGO_HOSTS, true);
            $items[$i]['logo'] = $item['logo'] === '' || $public ? $item['logo'] : $this->embed($item['logo'], $booking);
        }

        return array_values(array_filter($items, fn (array $item): bool => $item['type'] !== 'image' || $item['logo'] !== ''));
    }

    /**
     * Age on the departure date: under 2 Infant, under 12 Child, otherwise Adult.
     */
    public function ageGroup(BookingPassenger $passenger, Booking $booking): string
    {
        $age = (int) $passenger->date_of_birth->diffInYears($booking->departure_date);

        return match (true) {
            $age < 2 => 'Infant',
            $age < 12 => 'Child',
            default => 'Adult',
        };
    }

    /**
     * The terms from Settings: a line starting with "## " is a heading, every other line a paragraph.
     *
     * @return list<array{heading: string, paragraphs: list<string>}>
     */
    private function terms(): array
    {
        $sections = [];

        foreach (preg_split('/\R/', Settings::string('invoice_terms')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '##')) {
                $sections[] = ['heading' => trim($line, '# '), 'paragraphs' => []];

                continue;
            }
            if ($sections === []) {
                $sections[] = ['heading' => '', 'paragraphs' => []];
            }
            $sections[array_key_last($sections)]['paragraphs'][] = $line;
        }

        return $sections;
    }

    /**
     * A picture as a data URI, or '' when it cannot be read: a missing logo never blocks an invoice.
     */
    private function embed(string $source, Booking $booking): string
    {
        $host = (string) parse_url($source, PHP_URL_HOST);

        if (in_array($host, self::LOGO_HOSTS, true)) {
            $key = 'yf.airline-logo.'.md5($source);
            $logo = Cache::get($key);
            if (! is_string($logo)) {
                $logo = $this->download($source);
                // A failed download is tried again after an hour, not on every invoice.
                Cache::put($key, $logo, $logo === '' ? now()->addHour() : now()->addDays(30));
            }

            return $logo;
        }

        if (preg_match('~/documents/(\d+)/preview~', $source, $m)) {
            $document = Document::query()->whereMorphedTo('documentable', $booking)->find((int) $m[1]);
            $bytes = $document !== null ? $this->documents->read($document) : null;

            return $bytes === null ? '' : $this->picture($bytes);
        }

        return '';
    }

    private function download(string $url): string
    {
        try {
            $response = Http::timeout(4)->connectTimeout(2)->withoutRedirecting()->get($url);

            return $response->successful() ? $this->picture($response->body()) : '';
        } catch (Throwable) {
            return '';
        }
    }

    private function picture(string $bytes): string
    {
        $info = strlen($bytes) <= 3 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;

        return $info === false ? '' : Branding::dataUri($bytes, $info['mime']);
    }
}
