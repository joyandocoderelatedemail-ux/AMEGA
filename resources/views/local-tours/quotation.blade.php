{{-- The quotation for a local tour, to print or hand to the client: the booking as quoted, and how long the price holds. --}}
@extends('local-tours._print')
@use('App\Support\LocalTours')

@section('title', 'Quotation '.$booking->reference.' - '.$booking->lead_guest_name)
@section('heading', 'Quotation')
@section('meta')
    <p><strong>{{ $booking->reference }}</strong></p>
    <p>Date: {{ now()->format('F j, Y') }}</p>
    <p>Valid until: {{ now()->addDays(LocalTours::QUOTATION_VALID_DAYS)->format('F j, Y') }}</p>
@endsection

@section('content')
    <p class="note" style="margin-top:5mm;">Dear {{ $booking->lead_guest_name }}, thank you for choosing AMEGA Travel and Tours. Here is our quotation for your tour.</p>

    @include('local-tours._booking-details')

    <h2>Terms of this quotation</h2>
    <ul>
        <li>This quotation is valid for {{ LocalTours::QUOTATION_VALID_DAYS }} days, until {{ now()->addDays(LocalTours::QUOTATION_VALID_DAYS)->format('F j, Y') }}, and is subject to the operator's confirmation of availability.</li>
        <li>The price may change if the travel date, the number of guests or the arrangements change.</li>
        <li>To book, sign AMEGA's Local Tour Booking Agreement. The booking is confirmed once the operator confirms it and AMEGA releases the booking voucher.</li>
        <li>Full payment is made to AMEGA's cashier, against an official receipt, before the voucher is released.</li>
    </ul>

    <div class="sign">
        <div>{{ $booking->creator?->name ?? auth()->user()?->name }}<br>Prepared by, Amega Travel and Tours Services</div>
        <div>{{ $booking->lead_guest_name }}<br>Received by the client</div>
    </div>
@endsection
