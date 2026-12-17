{{-- The Creator's month at a glance: the whole business, not one person's target. --}}
<section class="glass-card business-strip" data-anim="fade-up" aria-label="Business this month">
    <div class="card-heading">
        <h2>Business this month <span class="muted">({{ $monthLabel }})</span></h2>
        <span class="muted">All agents</span>
    </div>
    <table class="business-table">
        <thead>
            <tr><th scope="col"><span class="sr-only">Figure</span></th><th scope="col" class="num">All bookings</th><th scope="col" class="num">Of these, issued</th></tr>
        </thead>
        <tbody>
            @foreach ([
                ['coins', 'Total sales', money($business['sales']), money($business['issuedSales'])],
                ['plane', 'Bookings', number_format($business['bookings']), number_format($business['issuedBookings'])],
                ['chart', 'Profit', money($business['profit']), money($business['issuedProfit'])],
            ] as [$icon, $label, $booked, $issued])
                <tr>
                    <th scope="row"><x-icon :name="$icon" /> {{ $label }}</th>
                    <td class="num"><strong>{{ $booked }}</strong></td>
                    <td class="num"><strong>{{ $issued }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="muted business-note">Counted by booking date. Issued bookings are the ones that count towards targets.</p>
</section>
