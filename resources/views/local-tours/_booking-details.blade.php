{{-- The booking as quoted, shared by the quotation and the booking agreement: the tour, the guests, the trip, the price. --}}
@use('App\Support\LocalTours')
@php
    $info = $booking->tourInfo();
    $pickupTime = $booking->pickup_time ? \Illuminate\Support\Carbon::parse($booking->pickup_time)->format('g:i A') : null;
@endphp
<h2>Tour</h2>
<table>
    <tr><th>Tour</th><td>{{ $booking->tourLabel() }}</td></tr>
    <tr><th>Travel date</th><td>{{ $booking->travel_date?->format('l, F j, Y') ?? '—' }}</td></tr>
    <tr><th>{{ $booking->tour === 'angeles_city' ? 'Tour guide' : 'Operator' }}</th><td>{{ $info['supplier'] }}</td></tr>
    @if ($booking->attractions)
        <tr><th>Places to visit</th><td>{!! nl2br(e($booking->attractions)) !!}</td></tr>
    @endif
</table>

<h2>Guests</h2>
<table>
    <tr><th>Lead guest</th><td>{{ $booking->lead_guest_name }}</td></tr>
    <tr><th>Number of guests</th><td>{{ $booking->guestsLabel() }}{{ $booking->children_ages ? ' (ages '.$booking->children_ages.')' : '' }}</td></tr>
    @if ($booking->nationality)
        <tr><th>Nationality</th><td>{{ $booking->nationality }}</td></tr>
    @endif
    <tr><th>Contact</th><td>{{ collect([$booking->contact_phone, $booking->contact_email])->filter()->implode(' · ') ?: '—' }}</td></tr>
    @if ($booking->special_requests)
        <tr><th>Special requests</th><td>{!! nl2br(e($booking->special_requests)) !!}</td></tr>
    @endif
</table>

<h2>Transportation</h2>
<table>
    <tr><th>Arrangement</th><td>{{ LocalTours::TRANSPORT[$booking->transport] ?? $booking->transport }}</td></tr>
    <tr><th>Pick-up</th><td>{{ collect([$booking->pickup_location, $pickupTime])->filter()->implode(' · ') ?: 'To be confirmed' }}</td></tr>
    <tr><th>Drop-off</th><td>{{ $booking->dropoff_location ?: 'To be confirmed' }}</td></tr>
</table>

<h2>Price</h2>
<table>
    <tr><th>Total package price</th><td class="total">₱{{ number_format((float) $booking->total_amount, 2) }}</td></tr>
    <tr><th>Covers</th><td>{{ $booking->guestsLabel() }}{{ $booking->transport === 'amega' ? ', with AMEGA transportation' : '' }}</td></tr>
</table>
