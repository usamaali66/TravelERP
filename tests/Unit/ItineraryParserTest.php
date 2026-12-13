<?php

use App\Services\Invoice\ItineraryParser;

/*
| Pasted "Flight Details" become clean rows on the customer's invoice.
*/

function flightsIn(string $html): array
{
    return array_values(array_filter((new ItineraryParser)->parse($html), fn (array $item): bool => $item['type'] === 'flight'));
}

test('the two usual converter wordings are read into flight rows', function (string $html, array $expected) {
    expect(flightsIn($html)[0])->toMatchArray($expected);
})->with([
    'departs / arrives' => [
        '<p>Mon, 14 Dec 2026 - ET719 - 7h 30m</p><p>Departs: 10:00 from London Gatwick Airport (LGW),</p><p>Arrives: 20:30 at Bole Intl Airport (ADD)</p>',
        ['text' => 'Mon, 14 Dec 2026 · ET719', 'duration' => '7h 30m', 'depart_time' => '10:00', 'depart' => 'London Gatwick Airport (LGW)', 'arrive_time' => '20:30', 'arrive' => 'Bole Intl Airport (ADD)'],
    ],
    'departing / arriving' => [
        '<table><tr><td>Wed, 23 Sept - Ethiopian Airlines 701 - 7h 45m</td></tr><tr><td>Departing: London Heathrow Airport (LHR) at 9:00 pm</td></tr><tr><td>Arriving: Bole Intl Airport (ADD) at 6:45 am (on the 24 Sept)</td></tr></table>',
        ['depart_time' => '9:00 pm', 'depart' => 'London Heathrow Airport (LHR)', 'arrive_time' => '6:45 am (on the 24 Sept)', 'arrive' => 'Bole Intl Airport (ADD)'],
    ],
    'time without a joining word' => [
        '<p>Mon, 14 Dec 2026 - TK1986 - 4h</p><p>Departs: 18:30 Manchester Airport (MAN)</p><p>Arrives: 23:30 Istanbul Airport (IST)</p>',
        ['depart_time' => '18:30', 'depart' => 'Manchester Airport (MAN)', 'arrive_time' => '23:30', 'arrive' => 'Istanbul Airport (IST)'],
    ],
]);

test('what is not a flight row is kept, and leftovers of the converter page are dropped', function () {
    $items = (new ItineraryParser)->parse('<p>Edit Formatting &amp; Styles</p><p>Please be at the airport early</p><p>Transit Time: 3h 15m</p><p>DOE/JOHN MR(ADT)</p>');

    expect(array_map(fn (array $item): array => [$item['type'], $item['text']], $items))->toBe([
        ['text', 'Please be at the airport early'],
        ['transit', 'Transit Time: 3h 15m'],
    ])->and((new ItineraryParser)->parse(null))->toBe([]);
});
