@extends('layouts.local-tours')

@section('title', 'New Local Tour Booking - AMEGA')

{{--
    A new local tour booking in the ticketing wizard's stepper: Step 0 - Overview (the tours, the steps a booking goes
    through, the reminders), then Step 1 - Availability & Rates, where the client's request is taken down and the
    booking is opened. It opens on Step 1 after a failed save, or when a tour was picked on Suppliers & Procedures.
--}}
@php
    $startStep = ($errors->any() || request()->filled('tour')) ? 1 : 0;
@endphp

@section('content')
<form method="POST" action="{{ route('local-tours.bookings.store') }}" class="space-y-6"
      x-data="{ step: {{ $startStep }} }"
      x-init="$watch('step', () => { window.scrollTo({ top: 0, behavior: 'instant' }); $nextTick(() => window.lucide && lucide.createIcons()); })">
    @csrf
    <a href="{{ route('local-tours.dashboard') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-900">
        <i data-lucide="arrow-left" class="w-4 h-4"></i>
        <span>Local tour bookings</span>
    </a>

    @include('local-tours._stepper', ['pillIcon' => 'map', 'pillText' => 'New local tour booking', 'reached' => 0])

    <section x-show="step === 0" @if ($startStep !== 0) style="display: none" @endif>
        @include('local-tours._overview')
    </section>

    <section x-show="step === 1" @if ($startStep !== 1) style="display: none" @endif class="space-y-6">
        <p class="text-sm text-slate-500">Take down what the client asked for. Opening the booking starts it at the supplier's availability and rates.</p>
        @include('local-tours._form', ['booking' => $booking])
    </section>

    {{-- Back / Continue, as in the ticketing wizard; Step 1 opens the booking. --}}
    <div class="flex items-center justify-between gap-3 pt-2">
        <div>
            <a x-show="step === 0" @if ($startStep !== 0) style="display: none" @endif href="{{ route('local-tours.dashboard') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gray-100 hover:bg-gray-200 text-slate-900 font-bold text-xs">Cancel</a>
            <button type="button" x-show="step === 1" @click="step = 0" @if ($startStep !== 1) style="display: none" @endif
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gray-100 hover:bg-gray-200 text-slate-900 font-bold text-xs">
                <i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span>
            </button>
        </div>
        <button type="button" x-show="step === 0" @click="step = 1" @if ($startStep !== 0) style="display: none" @endif
                class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-primary hover:bg-navy text-white font-bold text-xs shadow-md">
            <span>Continue to Availability &amp; Rates</span><i data-lucide="arrow-right" class="w-4 h-4"></i>
        </button>
        <button type="submit" x-show="step === 1" @if ($startStep !== 1) style="display: none" @endif
                class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-primary hover:bg-navy text-white font-bold text-xs shadow-md">
            <i data-lucide="check" class="w-4 h-4"></i><span>Open booking</span>
        </button>
    </div>
</form>
@endsection
