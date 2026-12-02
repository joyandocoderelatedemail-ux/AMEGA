{{-- The Local Tour Booking Agreement: the booking as quoted, AMEGA's terms (LocalTours::AGREEMENT_TERMS) and the signatures.
     Signed by the client at Quotation & Agreement, then filed under Documents as a Signed booking agreement. --}}
@extends('local-tours._print')
@use('App\Support\LocalTours')

@section('title', 'Booking Agreement '.$booking->reference.' - '.$booking->lead_guest_name)
@section('heading', 'Local Tour Booking Agreement')
@section('meta')
    <p><strong>{{ $booking->reference }}</strong></p>
    <p>Date: {{ ($booking->agreement_at ?? now())->format('F j, Y') }}</p>
@endsection

@section('content')
    <p class="note" style="margin-top:5mm;">This agreement is between <strong>Amega Travel and Tours Services</strong> ("AMEGA") and <strong>{{ $booking->lead_guest_name }}</strong> (the "client"), for the client and the guests named below, for the local tour described here.</p>

    @include('local-tours._booking-details')

    <h2>Terms and conditions</h2>
    <ol>
        @foreach (LocalTours::AGREEMENT_TERMS as $heading => $text)
            <li><strong>{{ $heading }}.</strong> {{ $text }}</li>
        @endforeach
    </ol>

    <p class="note" style="margin-top:5mm;">By signing below, the client confirms that the booking details above are correct, that the terms were explained, and that the client agrees to them on behalf of all the guests.</p>

    <div class="sign">
        <div>{{ $booking->lead_guest_name }}<br>Client's signature over printed name / Date</div>
        <div>{{ $booking->creator?->name ?? auth()->user()?->name }}<br>For Amega Travel and Tours Services / Date</div>
    </div>
@endsection
