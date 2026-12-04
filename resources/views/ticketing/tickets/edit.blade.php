@extends('layouts.ticketing')

@section('title', 'Edit Booking - ' . $ticket->booking_reference)

@php
    $input = 'w-full h-10 px-3 rounded-lg bg-white border border-slate-300 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-navy-600 focus:border-navy-600';
    $textarea = 'w-full px-3 py-2 rounded-lg bg-white border border-slate-300 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-navy-600 focus:border-navy-600';
    $fieldLabel = 'block text-xs font-semibold text-slate-600 mb-1';
    // The New Ticket wizard's step card and heading, so editing looks like booking.
    $card = 'bg-white rounded-3xl p-6 sm:p-10 border border-gray-200 shadow-card space-y-5';
    $stepTitle = 'border-b border-gray-100 pb-4 text-lg font-heading font-bold text-dark';
    $backButton = 'inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-gray-200 text-dark/70 font-bold text-xs hover:bg-gray-50 transition-colors';
    $nextButton = 'inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-primary text-white font-heading font-bold text-xs hover:bg-navy transition-colors shadow-md';
    $time = fn (?string $value): string => $value ? \Illuminate\Support\Str::substr($value, 0, 5) : '';
    $money = fn ($value): string => number_format((float) $value, 2, '.', '');

    $steps = [
        'travellers' => 'Travellers',
        'documents' => 'Documents',
        'destination' => 'Destination & Flight',
        'restrictions' => 'Restrictions',
        'passengers' => 'Passengers',
        'contact' => 'Contact & Extras',
        'pricing' => 'Pricing',
    ];
    $fareTypes = $ticket->fareTypeLabels();
    $breakdown = $ticket->fare_breakdown ?: [];
    // Priced before PWD / SC became a discount: that booking keeps its own PWD / SC fare.
    $legacyPwdFare = isset($breakdown['pwd_sc']);
    $stepFor = function (string $field): int {
        return match (true) {
            $field === 'travel_type' => 1,
            str_starts_with($field, 'airline_restrictions') => 4,
            str_starts_with($field, 'passengers') => 5,
            str_starts_with($field, 'contact_') || str_starts_with($field, 'emergency_') || str_starts_with($field, 'special_') => 6,
            (bool) preg_match('/^(origin|destination|trip_type|departure|return|arrival|airline|flight|travel_class|preferred|multi_city)/', $field) => 3,
            default => 7,
        };
    };
    $startStep = $errors->any() ? min(array_map($stepFor, $errors->keys())) : 1;
    $blankLeg = ['from' => '', 'to' => '', 'date' => '', 'airline_id' => '', 'flight_number' => '', 'departure_time' => '', 'arrival_time' => ''];
    $legs = old('multi_city_segments', $ticket->multi_city_segments ?: [$blankLeg, $blankLeg]);
    // Each leg has its own flight; a file saved before that kept the first leg's flight on the booking.
    $legs = collect($legs)->values()->map(function ($leg, int $index) use ($blankLeg, $ticket, $time) {
        $leg = array_merge($blankLeg, (array) $leg);
        $leg['airline_id'] = (string) ($leg['airline_id'] ?? ''); // the picker's values are strings
        if ($index === 0 && $ticket->trip_type === 'multi_city' && blank($leg['flight_number']) && blank($leg['departure_time']) && blank($leg['arrival_time'])) {
            $leg['flight_number'] = (string) $ticket->flight_number;
            $leg['departure_time'] = $time($ticket->departure_time);
            $leg['arrival_time'] = $time($ticket->arrival_time);
        }

        return $leg;
    })->all();
@endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-6"
     x-data="{
        step: {{ $startStep }},
        stepTitles: {{ Js::from(array_values($steps)) }},
        go(n) {
            this.step = Math.min(Math.max(n, 1), this.stepTitles.length);
            this.$nextTick(() => { window.scrollTo({ top: 0, behavior: 'instant' }); window.lucide && lucide.createIcons(); });
        },
        travelType: {{ Js::from(old('travel_type', $ticket->travel_type)) }},
        tripType: {{ Js::from(old('trip_type', $ticket->trip_type)) }},
        legs: {{ Js::from(array_values($legs)) }},
        restrictions: {{ Js::from(array_values(old('airline_restrictions', $ticket->airline_restrictions ?? []))) }},
        fare: {{ Js::from($breakdown ? null : (float) old('estimated_fare', $ticket->estimated_fare)) }},
        farePrices: {{ Js::from(collect($breakdown)->map(fn ($row, $type) => (float) old('fare_prices.'.$type, $row['price'] ?? 0))) }},
        fareQty: {{ Js::from(collect($breakdown)->map(fn ($row) => (int) ($row['qty'] ?? 0))) }},
        // A type split per passenger is edited passenger by passenger.
        fareItems: {{ Js::from(collect($breakdown)->filter(fn ($row) => ! empty($row['split']))->map(fn ($row, $type) => array_map('floatval', (array) old('fare_items.'.$type, $row['prices'] ?? [])))) }},
        // As saved: an unchanged price keeps its row exactly (a total shared to the centavo), as on the server.
        saved: {{ Js::from(collect($breakdown)->map(fn ($row) => ['price' => (float) ($row['price'] ?? 0), 'subtotal' => (float) ($row['subtotal'] ?? 0), 'prices' => $row['prices'] ?? null, 'pwd' => $row['pwd'] ?? []])) }},
        fareUnchanged(type) {
            return this.saved[type]?.prices && Math.round((parseFloat(this.farePrices[type]) || 0) * 100) === Math.round(this.saved[type].price * 100);
        },
        fareSubtotal(type) {
            if (this.fareItems[type]) return this.fareItems[type].reduce((sum, price) => sum + (parseFloat(price) || 0), 0);
            if (this.fareUnchanged(type)) return this.saved[type].subtotal;
            return (parseFloat(this.farePrices[type]) || 0) * (this.fareQty[type] || 0);
        },
        /** The fares of the passengers ticked as PWD / SC when the booking was priced (TicketBooking::pwdScTickedPrices). */
        pwdTickedPrices() {
            return Object.keys(this.saved).flatMap(type => (this.saved[type].pwd || []).map(i => {
                if (this.fareItems[type]) return parseFloat(this.fareItems[type][i]) || 0;
                return this.fareUnchanged(type) ? (this.saved[type].prices[i] || 0) : (parseFloat(this.farePrices[type]) || 0);
            }));
        },
        charges: {
            taxes: {{ Js::from((float) old('taxes_amount', $ticket->taxes_amount)) }},
            visa: {{ Js::from((float) old('visa_assistance_fee', $ticket->visa_assistance_fee)) }},
            insurance: {{ Js::from((float) old('insurance_fee', $ticket->insurance_fee)) }},
            other: {{ Js::from((float) old('other_charges', $ticket->other_charges)) }},
            service: {{ Js::from((float) old('service_fee', $ticket->service_fee)) }},
            package: {{ Js::from((float) old('package_amount', $ticket->package_amount)) }},
        },
        // Corporate bookings: a service tax of 1 to 10% on the Amega Service Fee.
        corporate: {{ Js::from((bool) $ticket->corporateAccount?->takesServiceTax()) }},
        taxRate: {{ Js::from(old('service_tax_rate', $ticket->service_tax_rate !== null ? (float) $ticket->service_tax_rate : '')) }},
        serviceTax() {
            const rate = parseFloat(this.taxRate) || 0;
            return this.corporate && rate > 0 ? Math.round((parseFloat(this.charges.service) || 0) * Math.min(rate, 10)) / 100 : 0;
        },
        // The part of the total not itemised below (services and requests, a lump-sum price or an agreed adjustment).
        base: {{ Js::from(round((float) $ticket->total_amount - (float) $ticket->estimated_fare - (float) $ticket->taxes_amount - (float) $ticket->visa_assistance_fee - (float) $ticket->insurance_fee - (float) $ticket->other_charges - (float) $ticket->service_fee - (float) $ticket->package_amount - (float) $ticket->service_tax_amount + (float) $ticket->pwd_sc_discount, 2)) }},
        // PWD / Senior Citizen discount: count × (adult fare + package per person) × rate, as on the server.
        pax: {{ Js::from((int) $ticket->total_passengers) }},
        pwdCount: {{ Js::from((int) old('pwd_sc_count', $ticket->pwd_sc_count)) }},
        pwdRate: {{ Js::from(old('pwd_sc_rate', $ticket->pwd_sc_rate !== null ? (float) $ticket->pwd_sc_rate : ($legacyPwdFare ? '' : \App\Models\TicketBooking::PWD_SC_DEFAULT_RATE))) }},
        legacyPwdFare: {{ Js::from($legacyPwdFare) }},
        pwdMode: {{ Js::from(old('pwd_sc_mode', $ticket->pwd_sc_amount !== null ? 'amount' : 'percent')) }},
        pwdAmount: {{ Js::from(old('pwd_sc_amount', $ticket->pwd_sc_amount !== null ? (float) $ticket->pwd_sc_amount : '')) }},
        discountable: {{ Js::from(\App\Models\TicketBooking::PWD_SC_DISCOUNTABLE) }},
        pwdDiscount() {
            const ticked = this.pwdTickedPrices();
            const count = ticked.length || Math.min(Math.max(parseInt(this.pwdCount) || 0, 0), this.pax);
            const rate = Math.min(Math.max(parseFloat(this.pwdRate) || 0, 0), 100);
            if (this.legacyPwdFare || count === 0) return 0;
            if (this.pwdMode === 'amount') return Math.round(count * Math.max(parseFloat(this.pwdAmount) || 0, 0) * 100) / 100;
            if (rate === 0) return 0;
            const pax = Math.max(1, this.pax);
            const parts = {
                fare: ticked.length ? ticked.reduce((sum, price) => sum + price, 0) / ticked.length
                    : (this.fareQty.adult || 0) > 0 ? this.fareSubtotal('adult') / this.fareQty.adult : this.fareTotal() / pax,
                package: (parseFloat(this.charges.package) || 0) / pax,
            };
            const perPerson = this.discountable.reduce((sum, part) => sum + (parts[part] || 0), 0);
            return Math.round(count * perPerson * rate) / 100;
        },
        paid: {{ Js::from((float) $ticket->amount_paid) }},
        fareTotal() {
            if (this.fare !== null) return parseFloat(this.fare) || 0;
            return Object.keys(this.farePrices).reduce((sum, type) => sum + this.fareSubtotal(type), 0);
        },
        total() {
            return Math.max(0, this.base + this.fareTotal() + Object.values(this.charges).reduce((sum, value) => sum + (parseFloat(value) || 0), 0) + this.serviceTax() - this.pwdDiscount());
        },
        peso(value) {
            return '₱' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        addLeg() {
            const last = this.legs[this.legs.length - 1];
            this.legs.push({ from: last ? last.to : '', to: '', date: '', airline_id: '', flight_number: '', departure_time: '', arrival_time: '' });
        },
     }">

    <a href="{{ route('ticketing.tickets.show', $ticket) }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-900">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        <span>Back to ticket</span>
    </a>

    {{-- The New Ticket wizard's step bar: Step N - Title, Step N of 7, one bar per step (any step can be opened). --}}
    <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-heading font-extrabold uppercase tracking-wider whitespace-nowrap"
                          :class="travelType === 'international' ? 'bg-accent/15 text-dark' : 'bg-primary/10 text-primary'">
                        <i :data-lucide="travelType === 'international' ? 'globe' : 'palmtree'" class="w-3.5 h-3.5"></i>
                        <span x-text="travelType === 'international' ? 'International Tour Booking' : 'Domestic Tour Booking'"></span>
                    </span>
                    <span class="text-[11px] font-bold text-dark/50 whitespace-nowrap">
                        Editing <span class="font-mono text-dark/70">{{ $ticket->booking_reference }}</span>
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-heading font-black text-dark tracking-tight mt-1.5">
                    <span x-text="'Step ' + step + ' - ' + stepTitles[step - 1]">Edit Booking</span>
                </h1>
                <p class="text-xs text-dark/50 mt-1">{{ $ticket->origin ? $ticket->origin.' to ' : '' }}{{ $ticket->destination }}</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-3">
                <a href="{{ route('ticketing.tickets.show', $ticket) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-rose-200 text-rose-700 font-bold text-xs whitespace-nowrap hover:bg-rose-50 transition-colors">
                    <i data-lucide="x-circle" class="w-4 h-4"></i>
                    <span>Discard Changes</span>
                </a>
                <div class="flex items-center gap-2 whitespace-nowrap">
                    <span class="text-xs font-bold uppercase tracking-wider text-dark/40">Step</span>
                    <span class="w-8 h-8 rounded-full bg-primary text-white font-heading font-extrabold text-sm flex items-center justify-center shadow-md shadow-primary/30" x-text="step">1</span>
                    <span class="text-xs font-bold text-dark/40" x-text="'of ' + stepTitles.length">of {{ count($steps) }}</span>
                </div>
            </div>
        </div>

        <div class="grid gap-1.5" style="grid-template-columns: repeat({{ count($steps) }}, minmax(0, 1fr))">
            @foreach ($steps as $title)
                <button type="button" @click="go({{ $loop->iteration }})" class="flex flex-col gap-1.5 text-left" aria-label="Step {{ $loop->iteration }}: {{ $title }}">
                    <span class="h-2 rounded-full transition-all duration-300"
                          :class="step === {{ $loop->iteration }} ? 'bg-accent' : (step > {{ $loop->iteration }} ? 'bg-primary' : 'bg-gray-200')"></span>
                    <span class="text-[9px] font-bold uppercase tracking-wider truncate hidden lg:block"
                          :class="step === {{ $loop->iteration }} ? 'text-dark' : (step > {{ $loop->iteration }} ? 'text-primary' : 'text-dark/40')">{{ $title }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3" role="alert">
            <p class="text-sm font-semibold text-rose-900">This booking was not saved.</p>
            <ul class="mt-1 text-sm text-rose-900 list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('ticketing.tickets.update', $ticket) }}" class="space-y-6" novalidate
          @submit="const bad = $el.querySelector(':invalid'); if (bad) { $event.preventDefault(); go(Number(bad.closest('[data-step]')?.dataset.step || step)); $nextTick(() => bad.reportValidity()); }">
        @csrf
        @method('PUT')

        {{-- 1. Travellers --}}
        <section id="step-travellers" data-step="1" x-show="step === 1" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 1: Travellers</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <fieldset>
                    <legend class="{{ $fieldLabel }}">Travel type</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['domestic' => 'Domestic', 'international' => 'International'] as $value => $text)
                            <label class="flex items-center gap-2 h-10 px-3 rounded-lg border cursor-pointer text-sm"
                                   :class="travelType === '{{ $value }}' ? 'border-navy-700 bg-navy-50 font-semibold text-slate-900' : 'border-slate-300 text-slate-700 hover:bg-slate-50'">
                                <input type="radio" name="travel_type" value="{{ $value }}" x-model="travelType" class="sr-only">
                                <span>{{ $text }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div>
                    <span class="{{ $fieldLabel }}">Travellers</span>
                    <p class="h-10 px-3 flex items-center rounded-lg bg-slate-50 text-sm text-slate-900">
                        {{ collect(['Adult' => $ticket->adults_count, 'Child' => $ticket->children_count, 'Infant' => $ticket->infants_count])->filter()->map(fn ($n, $t) => $n.' '.\Illuminate\Support\Str::plural($t, $n))->implode(', ') ?: '—' }}
                    </p>
                </div>
            </div>
            <p class="text-xs text-slate-500">The number of travellers stays as booked. To add or remove someone, cancel this booking and make a new one.</p>
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <span></span>
                <button type="button" @click="go(2)" class="{{ $nextButton }}"><span>Continue to Documents</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 2. Documents --}}
        <section id="step-documents" data-step="2" x-show="step === 2" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 2: Documents</h2>
            @if ($ticket->passengers->isEmpty())
                <p class="text-sm text-slate-500">No passengers on this booking.</p>
            @else
                <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200">
                    @foreach ($ticket->passengers as $passenger)
                        @php $missing = $passenger->missingDocuments(); @endphp
                        <li class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-900">{{ $passenger->passenger_number }}. {{ $passenger->full_name }}</span>
                            @if ($missing)
                                <span class="text-xs font-semibold text-amber-700">Missing: {{ implode(', ', $missing) }}</span>
                            @else
                                <span class="text-xs font-semibold text-emerald-700">All documents uploaded</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('ticketing.tickets.show', $ticket) }}#passengers" class="inline-flex items-center gap-1.5 text-sm font-semibold text-navy-700 hover:underline">
                    <i class="fa-solid fa-upload" aria-hidden="true"></i>
                    <span>Upload or replace documents on the ticket page</span>
                </a>
            @endif
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(1)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="button" @click="go(3)" class="{{ $nextButton }}"><span>Continue to Destination &amp; Flight</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 3. Destination & flight --}}
        <section id="step-destination" data-step="3" x-show="step === 3" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 3: Destination &amp; Flight</h2>

            <fieldset>
                <legend class="{{ $fieldLabel }}">Trip type</legend>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    @foreach (['round_trip' => 'Round Trip', 'one_way' => 'One Way', 'multi_city' => 'Multi-City'] as $value => $text)
                        <label class="flex items-center gap-2 h-10 px-3 rounded-lg border cursor-pointer text-sm"
                               :class="tripType === '{{ $value }}' ? 'border-navy-700 bg-navy-50 font-semibold text-slate-900' : 'border-slate-300 text-slate-700 hover:bg-slate-50'">
                            <input type="radio" name="trip_type" value="{{ $value }}" x-model="tripType" class="sr-only">
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="preferred_flight_time" class="{{ $fieldLabel }}">Preferred flight time</label>
                    <select id="preferred_flight_time" name="preferred_flight_time" class="{{ $input }}">
                        @foreach (['anytime' => 'Anytime', 'morning' => 'Morning', 'afternoon' => 'Afternoon', 'evening' => 'Evening'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('preferred_flight_time', $ticket->preferred_flight_time ?: 'anytime') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="travel_class" class="{{ $fieldLabel }}">Cabin class</label>
                    <select id="travel_class" name="travel_class" class="{{ $input }}">
                        @foreach (\App\Models\TravelPackage::CABIN_CLASSES as $value => $text)
                            <option value="{{ $value }}" @selected(old('travel_class', $ticket->travel_class ?: 'economy') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="origin" class="{{ $fieldLabel }}">Origin airport / city *</label>
                    <input type="text" id="origin" name="origin" required maxlength="255" value="{{ old('origin', $ticket->origin) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="destination" class="{{ $fieldLabel }}">Destination *</label>
                    <input type="text" id="destination" name="destination" required maxlength="255" value="{{ old('destination', $ticket->destination) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="departure_date" class="{{ $fieldLabel }}">Departure date *</label>
                    <input type="date" id="departure_date" name="departure_date" required min="{{ now()->toDateString() }}" value="{{ old('departure_date', $ticket->departure_date?->toDateString()) }}" class="{{ $input }}">
                </div>
                <div x-show="tripType === 'round_trip'">
                    <label for="return_date" class="{{ $fieldLabel }}">Return date *</label>
                    <input type="date" id="return_date" name="return_date" :required="tripType === 'round_trip'" :disabled="tripType !== 'round_trip'" value="{{ old('return_date', $ticket->return_date?->toDateString()) }}" class="{{ $input }}">
                </div>
            </div>

            {{-- Multi-city legs --}}
            <div x-show="tripType === 'multi_city'" x-cloak class="rounded-lg border border-slate-200 p-4 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-900">Multi-city legs</p>
                    <button type="button" @click="addLeg()" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add leg</span>
                    </button>
                </div>
                <template x-for="(leg, index) in legs" :key="index">
                    <div class="space-y-2 pb-3 border-b border-slate-100 last:border-0 last:pb-0">
                    <div class="grid grid-cols-1 sm:grid-cols-[1fr,1fr,10rem,auto] items-center gap-2">
                        <input type="text" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][from]' : null" x-model="leg.from" maxlength="100" placeholder="From" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' from'">
                        <input type="text" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][to]' : null" x-model="leg.to" maxlength="100" placeholder="To" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' to'">
                        <input type="date" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][date]' : null" x-model="leg.date" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' date'">
                        <button type="button" @click="legs.length > 2 && legs.splice(index, 1)" :disabled="legs.length <= 2" class="w-10 h-10 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 disabled:opacity-30" :aria-label="'Remove leg ' + (index + 1)">
                            <span aria-hidden="true" class="text-xl leading-none">&times;</span>
                        </button>
                    </div>
                    {{-- This leg's own flight --}}
                    <div class="grid grid-cols-1 sm:grid-cols-4 items-center gap-2">
                        <select :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][airline_id]' : null" x-model="leg.airline_id" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' airline'">
                            <option value="">Same as main airline</option>
                            @foreach ($airlines as $airline)
                                <option value="{{ $airline->id }}">{{ $airline->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][flight_number]' : null" x-model="leg.flight_number" maxlength="20" placeholder="Flight no." class="{{ $input }} uppercase font-mono" :aria-label="'Leg ' + (index + 1) + ' flight number'">
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-600"><span class="w-14 shrink-0">Departs</span>
                            <input type="time" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][departure_time]' : null" x-model="leg.departure_time" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' departs'">
                        </label>
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-600"><span class="w-14 shrink-0">Arrives</span>
                            <input type="time" :name="tripType === 'multi_city' ? 'multi_city_segments[' + index + '][arrival_time]' : null" x-model="leg.arrival_time" class="{{ $input }}" :aria-label="'Leg ' + (index + 1) + ' arrives'">
                        </label>
                    </div>
                    </div>
                </template>
            </div>

            {{-- International destination details --}}
            <div x-show="travelType === 'international'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 border-t border-slate-200">
                <div>
                    <label for="destination_country" class="{{ $fieldLabel }}">Destination country *</label>
                    <input type="text" id="destination_country" name="destination_country" maxlength="255" :required="travelType === 'international'" value="{{ old('destination_country', $ticket->destination_country) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="destination_city" class="{{ $fieldLabel }}">Destination city *</label>
                    <input type="text" id="destination_city" name="destination_city" maxlength="255" :required="travelType === 'international'" value="{{ old('destination_city', $ticket->destination_city) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="arrival_airport" class="{{ $fieldLabel }}">Arrival airport *</label>
                    <input type="text" id="arrival_airport" name="arrival_airport" maxlength="255" :required="travelType === 'international'" value="{{ old('arrival_airport', $ticket->arrival_airport) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="preferred_airline" class="{{ $fieldLabel }}">Preferred airline</label>
                    <input type="text" id="preferred_airline" name="preferred_airline" maxlength="255" value="{{ old('preferred_airline', $ticket->preferred_airline) }}" class="{{ $input }}">
                </div>
            </div>

            {{-- The flight booked on the airline's site --}}
            <div class="pt-4 border-t border-slate-200 space-y-4">
                <p class="text-sm font-semibold text-slate-900">Selected flight</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="airline_id" class="{{ $fieldLabel }}">Airline</label>
                        <select id="airline_id" name="airline_id" class="{{ $input }}">
                            <option value="">Not booked yet</option>
                            @foreach ($airlines as $airline)
                                <option value="{{ $airline->id }}" @selected((string) old('airline_id', $ticket->airline_id) === (string) $airline->id)>{{ $airline->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="airline_pnr" class="{{ $fieldLabel }}">Booking code (PNR)</label>
                        <input type="text" id="airline_pnr" name="airline_pnr" maxlength="20" value="{{ old('airline_pnr', $ticket->airline_pnr) }}" class="{{ $input }} uppercase font-mono">
                    </div>
                    <div class="hidden sm:block"></div>
                    <p x-show="tripType === 'multi_city'" class="sm:col-span-3 text-xs text-slate-500">Each leg's flight no. and times are under Multi-city legs above.</p>
                    <template x-if="tripType !== 'multi_city'">
                    <div class="contents">
                    <div>
                        <label for="flight_number" class="{{ $fieldLabel }}">Departing flight no.</label>
                        <input type="text" id="flight_number" name="flight_number" maxlength="20" value="{{ old('flight_number', $ticket->flight_number) }}" class="{{ $input }} uppercase">
                    </div>
                    <div>
                        <label for="departure_time" class="{{ $fieldLabel }}">Departs</label>
                        <input type="time" id="departure_time" name="departure_time" value="{{ old('departure_time', $time($ticket->departure_time)) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="arrival_time" class="{{ $fieldLabel }}">Arrives</label>
                        <input type="time" id="arrival_time" name="arrival_time" value="{{ old('arrival_time', $time($ticket->arrival_time)) }}" class="{{ $input }}">
                    </div>
                    </div>
                    </template>
                    <template x-if="tripType === 'round_trip'">
                        <div class="contents">
                            <div>
                                <label for="return_flight_number" class="{{ $fieldLabel }}">Returning flight no.</label>
                                <input type="text" id="return_flight_number" name="return_flight_number" maxlength="20" value="{{ old('return_flight_number', $ticket->return_flight_number) }}" class="{{ $input }} uppercase">
                            </div>
                            <div>
                                <label for="return_departure_time" class="{{ $fieldLabel }}">Departs</label>
                                <input type="time" id="return_departure_time" name="return_departure_time" value="{{ old('return_departure_time', $time($ticket->return_departure_time)) }}" class="{{ $input }}">
                            </div>
                            <div>
                                <label for="return_arrival_time" class="{{ $fieldLabel }}">Arrives</label>
                                <input type="time" id="return_arrival_time" name="return_arrival_time" value="{{ old('return_arrival_time', $time($ticket->return_arrival_time)) }}" class="{{ $input }}">
                            </div>
                        </div>
                    </template>
                </div>
            </div>
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(2)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="button" @click="go(4)" class="{{ $nextButton }}"><span>Continue to Restrictions</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 4. Airline restrictions --}}
        <section id="step-restrictions" data-step="4" x-show="step === 4" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 4: Airline Restrictions</h2>
            <p x-show="!restrictions.length" class="text-sm text-slate-500">None added.</p>
            <template x-for="(restriction, index) in restrictions" :key="index">
                <div class="flex items-center gap-2">
                    <input type="text" name="airline_restrictions[]" x-model="restrictions[index]" maxlength="500" class="{{ $input }}" :aria-label="'Restriction ' + (index + 1)">
                    <button type="button" @click="restrictions.splice(index, 1)" class="w-10 h-10 shrink-0 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50" :aria-label="'Remove restriction ' + (index + 1)">
                        <span aria-hidden="true" class="text-xl leading-none">&times;</span>
                    </button>
                </div>
            </template>
            <button type="button" @click="restrictions.push('')" class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-dashed border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add restriction</span>
            </button>
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(3)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="button" @click="go(5)" class="{{ $nextButton }}"><span>Continue to Passengers</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 5. Passengers --}}
        <section id="step-passengers" data-step="5" x-show="step === 5" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 5: Passengers</h2>
            @forelse ($ticket->passengers as $i => $passenger)
                <div class="rounded-lg border border-slate-200 p-4 space-y-3">
                    <input type="hidden" name="passengers[{{ $i }}][id]" value="{{ $passenger->id }}">
                    <p class="text-sm font-semibold text-slate-900">
                        Passenger {{ $passenger->passenger_number }}
                        <span class="ml-1 px-2 py-0.5 rounded-full bg-slate-100 text-xs font-semibold text-slate-600">{{ ucfirst($passenger->passenger_type) }}</span>
                    </p>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="{{ $fieldLabel }}">First name *</label>
                            <input type="text" name="passengers[{{ $i }}][first_name]" required maxlength="255" value="{{ old("passengers.$i.first_name", $passenger->first_name) }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Middle name</label>
                            <input type="text" name="passengers[{{ $i }}][middle_name]" maxlength="255" value="{{ old("passengers.$i.middle_name", $passenger->middle_name) }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Last name *</label>
                            <input type="text" name="passengers[{{ $i }}][last_name]" required maxlength="255" value="{{ old("passengers.$i.last_name", $passenger->last_name) }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Suffix</label>
                            <input type="text" name="passengers[{{ $i }}][suffix]" maxlength="20" value="{{ old("passengers.$i.suffix", $passenger->suffix) }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Gender</label>
                            <select name="passengers[{{ $i }}][gender]" class="{{ $input }}">
                                <option value="">Not stated</option>
                                @foreach (\App\Models\User::GENDERS as $value => $text)
                                    <option value="{{ $value }}" @selected(old("passengers.$i.gender", $passenger->gender) === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Nationality</label>
                            <select name="passengers[{{ $i }}][nationality_type]" class="{{ $input }}">
                                <option value="filipino" @selected(old("passengers.$i.nationality_type", $passenger->nationality_type) === 'filipino')>Filipino (PH)</option>
                                <option value="foreign_national" @selected(old("passengers.$i.nationality_type", $passenger->nationality_type) === 'foreign_national')>Foreign national</option>
                            </select>
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Date of birth</label>
                            <input type="date" name="passengers[{{ $i }}][date_of_birth]" max="{{ now()->subDay()->toDateString() }}" value="{{ old("passengers.$i.date_of_birth", $passenger->date_of_birth?->toDateString()) }}" class="{{ $input }}">
                        </div>
                        <div class="hidden sm:block"></div>
                        <div>
                            <label class="{{ $fieldLabel }}">Passport number</label>
                            <input type="text" name="passengers[{{ $i }}][passport_number]" maxlength="50" value="{{ old("passengers.$i.passport_number", $passenger->passport_number) }}" class="{{ $input }} uppercase">
                        </div>
                        <div>
                            <label class="{{ $fieldLabel }}">Passport expiration date @unless ($ticket->isQuotation())<span x-show="travelType === 'international'">*</span><span x-show="travelType !== 'international'" class="font-normal text-slate-400">(foreign nationals; Filipinos fly domestic on a government ID)</span>@endunless</label>
                            <input type="date" name="passengers[{{ $i }}][passport_expiry_date]" value="{{ old("passengers.$i.passport_expiry_date", $passenger->passport_expiry_date?->toDateString()) }}" class="{{ $input }}">
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">No passengers on this booking.</p>
            @endforelse
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(4)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="button" @click="go(6)" class="{{ $nextButton }}"><span>Continue to Contact &amp; Extras</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 6. Contact & extras --}}
        <section id="step-contact" data-step="6" x-show="step === 6" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 6: Contact &amp; Extras</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="contact_name" class="{{ $fieldLabel }}">Booker name *</label>
                    <input type="text" id="contact_name" name="contact_name" required maxlength="255" value="{{ old('contact_name', $ticket->contact_name) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="contact_email" class="{{ $fieldLabel }}">Email{{ $ticket->isQuotation() ? '' : ' *' }}</label>
                    <input type="email" id="contact_email" name="contact_email" @required(! $ticket->isQuotation()) maxlength="255" value="{{ old('contact_email', $ticket->contact_email) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="contact_phone" class="{{ $fieldLabel }}">Phone{{ $ticket->isQuotation() ? '' : ' *' }}</label>
                    <input type="text" id="contact_phone" name="contact_phone" @required(! $ticket->isQuotation()) maxlength="50" value="{{ old('contact_phone', $ticket->contact_phone) }}" class="{{ $input }}">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-4 border-t border-slate-200">
                <div>
                    <label for="emergency_contact_name" class="{{ $fieldLabel }}">Emergency contact<span x-show="travelType === 'international'"> *</span></label>
                    <input type="text" id="emergency_contact_name" name="emergency_contact_name" maxlength="255" value="{{ old('emergency_contact_name', $ticket->emergency_contact_name) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="emergency_contact_relationship" class="{{ $fieldLabel }}">Relationship<span x-show="travelType === 'international'"> *</span></label>
                    <input type="text" id="emergency_contact_relationship" name="emergency_contact_relationship" maxlength="100" value="{{ old('emergency_contact_relationship', $ticket->emergency_contact_relationship) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="emergency_contact_phone" class="{{ $fieldLabel }}">Phone<span x-show="travelType === 'international'"> *</span></label>
                    <input type="text" id="emergency_contact_phone" name="emergency_contact_phone" maxlength="50" value="{{ old('emergency_contact_phone', $ticket->emergency_contact_phone) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="emergency_contact_email" class="{{ $fieldLabel }}">Email</label>
                    <input type="email" id="emergency_contact_email" name="emergency_contact_email" maxlength="255" value="{{ old('emergency_contact_email', $ticket->emergency_contact_email) }}" class="{{ $input }}">
                </div>
            </div>
            <div>
                <label for="special_requests" class="{{ $fieldLabel }}">Special instructions</label>
                <textarea id="special_requests" name="special_requests" rows="3" maxlength="2000" class="{{ $textarea }}">{{ old('special_requests', $ticket->special_requests) }}</textarea>
            </div>
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(5)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="button" @click="go(7)" class="{{ $nextButton }}"><span>Continue to Pricing</span><i data-lucide="arrow-right" class="w-4 h-4"></i></button>
            </div>
        </section>

        {{-- 7. Pricing --}}
        <section id="step-pricing" data-step="7" x-show="step === 7" class="{{ $card }}">
            <h2 class="{{ $stepTitle }}">Step 7: Pricing</h2>

            @if ($breakdown)
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    @foreach ($breakdown as $type => $row)
                        @if (! empty($row['split']))
                            {{-- Priced passenger by passenger: a box each. --}}
                            @php $names = $ticket->farePassengerNames($type); @endphp
                            @foreach ((array) ($row['prices'] ?? []) as $i => $price)
                                <div>
                                    <label for="fare_{{ $type }}_{{ $i }}" class="{{ $fieldLabel }}">{{ filled($names[$i] ?? null) ? $names[$i].' ('.($fareTypes[$type] ?? ucfirst($type)).')' : ($fareTypes[$type] ?? ucfirst($type)).' '.($i + 1) }} fare{{ in_array($i, (array) ($row['pwd'] ?? []), true) ? ' (PWD / SC)' : '' }}</label>
                                    <input type="number" step="0.01" min="0" id="fare_{{ $type }}_{{ $i }}" name="fare_items[{{ $type }}][]" x-model="fareItems['{{ $type }}'][{{ $i }}]" value="{{ $money(old('fare_items.'.$type.'.'.$i, $price)) }}" class="{{ $input }}">
                                </div>
                            @endforeach
                        @else
                            <div>
                                <label for="fare_{{ $type }}" class="{{ $fieldLabel }}">{{ $fareTypes[$type] ?? ucfirst($type) }} fare &times; {{ (int) ($row['qty'] ?? 0) }}</label>
                                <input type="number" step="0.01" min="0" id="fare_{{ $type }}" name="fare_prices[{{ $type }}]" x-model="farePrices['{{ $type }}']" value="{{ $money(old('fare_prices.'.$type, $row['price'] ?? 0)) }}" class="{{ $input }}">
                            </div>
                        @endif
                    @endforeach
                </div>
            @else
                <div class="sm:w-1/2">
                    <label for="estimated_fare" class="{{ $fieldLabel }}">Fare</label>
                    <input type="number" step="0.01" min="0" id="estimated_fare" name="estimated_fare" x-model="fare" value="{{ $money(old('estimated_fare', $ticket->estimated_fare)) }}" class="{{ $input }}">
                </div>
            @endif

            @if ($ticket->travel_package_id || (float) $ticket->package_amount > 0)
                <div class="sm:w-1/2">
                    <label for="package_amount" class="{{ $fieldLabel }}">Tour package{{ $ticket->package_name ? ': '.$ticket->package_name : '' }}</label>
                    <input type="number" step="0.01" min="0" id="package_amount" name="package_amount" x-model="charges.package" value="{{ $money(old('package_amount', $ticket->package_amount)) }}" class="{{ $input }}">
                </div>
            @endif

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                @foreach (['taxes_amount' => ['Taxes / fees', 'taxes'], 'visa_assistance_fee' => ['Visa assistance', 'visa'], 'insurance_fee' => ['Insurance', 'insurance'], 'other_charges' => ['Other charges', 'other'], 'service_fee' => ['Amega service fee', 'service']] as $name => [$text, $key])
                    <div>
                        <label for="{{ $name }}" class="{{ $fieldLabel }}">{{ $text }}</label>
                        <input type="number" step="0.01" min="0" id="{{ $name }}" name="{{ $name }}" x-model="charges.{{ $key }}" value="{{ $money(old($name, $ticket->{$name})) }}" class="{{ $input }}">
                    </div>
                @endforeach
            </div>

            {{-- A company's booking only: a group's carries no service tax. --}}
            @if ($ticket->corporateAccount?->takesServiceTax())
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                    <div>
                        <label for="service_tax_rate" class="{{ $fieldLabel }}">Service tax (%)</label>
                        <input type="number" step="0.01" min="1" max="10" id="service_tax_rate" name="service_tax_rate" x-model="taxRate" placeholder="1 – 10" class="{{ $input }}">
                        <p class="mt-1 text-xs text-slate-500" x-text="serviceTax() > 0 ? '+ ' + peso(serviceTax()) + ' on the service fee' : 'Of the Amega service fee'"></p>
                    </div>
                </div>
            @endif

            @unless ($legacyPwdFare)
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                    <div>
                        <label for="pwd_sc_count" class="{{ $fieldLabel }}">{{ $ticket->travel_type === 'international' ? 'PWD' : 'PWD / SC' }} discount: passengers</label>
                        @if (\App\Models\TicketBooking::pwdScTickedPrices($breakdown) !== [])
                            {{-- The passengers ticked when the booking was priced are the PWD / SC passengers. --}}
                            <input type="number" id="pwd_sc_count" name="pwd_sc_count" value="{{ count(\App\Models\TicketBooking::pwdScTickedPrices($breakdown)) }}" readonly class="{{ $input }} bg-gray-100">
                        @else
                            <input type="number" min="0" max="{{ (int) $ticket->total_passengers }}" step="1" id="pwd_sc_count" name="pwd_sc_count" x-model="pwdCount" class="{{ $input }}">
                        @endif
                        <p x-show="(parseInt(pwdCount) || 0) > pax" x-cloak class="mt-1 text-xs font-semibold text-rose-600" x-text="'Cannot exceed total passengers (' + pax + ').'"></p>
                    </div>
                    <div>
                        <label for="pwd_sc_mode" class="{{ $fieldLabel }}">Discount as</label>
                        <select id="pwd_sc_mode" name="pwd_sc_mode" x-model="pwdMode" class="{{ $input }}">
                            <option value="percent">Percentage (%)</option>
                            <option value="amount">Peso amount each (₱)</option>
                        </select>
                    </div>
                    <div x-show="pwdMode !== 'amount'">
                        <label for="pwd_sc_rate" class="{{ $fieldLabel }}">Discount rate (%)</label>
                        <input type="number" min="0" max="100" step="0.01" id="pwd_sc_rate" name="pwd_sc_rate" x-model="pwdRate" class="{{ $input }}">
                        <p class="mt-1 text-xs text-emerald-700" x-show="pwdDiscount() > 0" x-text="'– ' + peso(pwdDiscount())"></p>
                    </div>
                    <div x-show="pwdMode === 'amount'" x-cloak>
                        <label for="pwd_sc_amount" class="{{ $fieldLabel }}">Discount per passenger (₱)</label>
                        <input type="number" min="0" step="0.01" id="pwd_sc_amount" name="pwd_sc_amount" x-model="pwdAmount" class="{{ $input }}">
                        <p class="mt-1 text-xs text-emerald-700" x-show="pwdDiscount() > 0" x-text="'– ' + peso(pwdDiscount())"></p>
                    </div>
                </div>
            @endunless

            <dl class="rounded-lg bg-slate-50 divide-y divide-slate-200 text-sm">
                <div x-show="pwdDiscount() > 0" class="flex justify-between px-4 py-2"><dt class="text-slate-500">PWD / SC discount</dt><dd class="font-semibold text-emerald-700" x-text="'– ' + peso(pwdDiscount())"></dd></div>
                <div x-show="Math.abs(base) >= 0.01" class="flex justify-between px-4 py-2"><dt class="text-slate-500">Services, requests &amp; other items</dt><dd class="font-semibold text-slate-900" x-text="peso(base)"></dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="font-semibold text-slate-900">New total</dt><dd class="font-bold text-slate-900" x-text="peso(total())"></dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Already paid</dt><dd class="font-semibold text-slate-900" x-text="peso(paid)"></dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Balance after saving</dt><dd class="font-semibold" :class="total() - paid > 0 ? 'text-amber-700' : 'text-emerald-700'" x-text="peso(Math.max(total() - paid, 0))"></dd></div>
            </dl>
            @if ($ticket->bookingAgreement)
                <p class="text-xs text-slate-500">The booking agreement keeps its own prices: edit it too if they change.</p>
            @endif
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <button type="button" @click="go(6)" class="{{ $backButton }}"><i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span></button>
                <button type="submit" class="inline-flex items-center gap-2 px-8 py-3.5 rounded-2xl bg-accent text-dark font-heading font-black text-xs sm:text-sm uppercase tracking-wider hover:bg-accent-dark shadow-xl shadow-accent/25 transition-all"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Save changes</span></button>
            </div>
        </section>

    </form>
</div>
@endsection
