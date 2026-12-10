@extends('layouts.admin')

@section('title', 'Admin Dashboard - Amega Travel and Tours Services')
@section('page_title', 'Dashboard Overview')

@php
    /**
     * Shared presentation tokens for this screen.
     *
     * Cards are rounded-2xl, controls rounded-lg. Colour is bounded: emerald = settled or up,
     * amber = needs action, rose = failed, cancelled or down, navy = neutral brand. Every figure comes from the database; where there is none,
     * the card renders an empty state rather than a plausible-looking placeholder.
     */
    $card = 'bg-white rounded-2xl border border-slate-200 shadow-card';
    $cardHead = 'flex flex-wrap items-start justify-between gap-3 px-5 pt-5';
    $title = 'font-heading text-[15px] font-bold text-slate-900';
    $sub = 'text-xs text-slate-500 mt-0.5';
    $link = 'inline-flex items-center gap-1 text-xs font-semibold text-navy-700 hover:text-navy-900 whitespace-nowrap';
    $pill = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap';

    $statusTone = [
        'pending'   => ['pill' => 'bg-amber-50 text-amber-700',     'bar' => 'bg-amber-500'],
        'confirmed' => ['pill' => 'bg-navy-50 text-navy-700',       'bar' => 'bg-navy-700'],
        'issued'    => ['pill' => 'bg-emerald-50 text-emerald-700', 'bar' => 'bg-emerald-500'],
        'cancelled' => ['pill' => 'bg-rose-50 text-rose-700',       'bar' => 'bg-rose-500'],
    ];
    $paymentTone = [
        'fully_paid'   => ['label' => 'Fully paid',   'pill' => 'bg-emerald-50 text-emerald-700', 'bar' => 'bg-emerald-500'],
        'deposit_paid' => ['label' => 'Deposit paid', 'pill' => 'bg-amber-50 text-amber-700',     'bar' => 'bg-amber-500'],
        'unpaid'       => ['label' => 'Unpaid',       'pill' => 'bg-rose-50 text-rose-700',       'bar' => 'bg-rose-500'],
    ];

    $money = fn (string $currency, float $amount): string => ($amount < 0 ? '−' : '').(['PHP' => '₱', 'USD' => 'US$'][$currency] ?? $currency.' ').number_format(abs($amount), 0);
    $initials = fn (?string $name): string => Str::upper(collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($part) => Str::substr($part, 0, 1))->implode('')) ?: '?';
    $inRange = $range->isAllTime() ? '' : ' in this period';
@endphp

@section('content')
{{-- Amounts are blurred until Unhide is clicked, so they are not read over a shoulder by accident. The choice is kept in
     this browser until Hide is clicked. --}}
<style>
    .money-hidden .money-blur { filter: blur(7px); user-select: none; }
    .money-blur { transition: filter .15s ease; }
</style>
<div class="money-hidden space-y-5 sm:space-y-6" data-money-root
     x-data="{ shown: localStorage.getItem('amega.dashboard.amounts') === 'shown',
               toggle() { this.shown = ! this.shown; localStorage.setItem('amega.dashboard.amounts', this.shown ? 'shown' : 'hidden') } }"
     :class="{ 'money-hidden': ! shown }">

    @include('admin.partials._date-range', ['range' => $range, 'action' => route('admin.dashboard'), 'keep' => request()->only('service', 'staff', 'staff_role')])

    {{-- The six service desks: what each earned in the period. Clicking one shows its own analytics below. --}}
    <section aria-labelledby="services-heading">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
            <h2 id="services-heading" class="{{ $title }}">Service Desks</h2>
            <div class="flex flex-wrap items-center gap-3">
                <p class="text-xs text-slate-500">Total revenue received from clients{{ auth()->user()->isAdmin() ? '' : ', on the files you can see' }} &middot; click a service for its analytics</p>
                <button type="button" @click="toggle()" :aria-pressed="shown.toString()" data-money-toggle
                        class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <span x-show="! shown" class="inline-flex items-center gap-1.5"><i data-lucide="eye" class="w-3.5 h-3.5"></i> Unhide amounts</span>
                    <span x-show="shown" style="display: none" class="inline-flex items-center gap-1.5"><i data-lucide="eye-off" class="w-3.5 h-3.5"></i> Hide amounts</span>
                </button>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach ($services as $item)
                @php $isOpen = ($service['key'] ?? null) === $item['key']; $extra = collect($item['revenue'])->except('PHP'); @endphp
                <a href="{{ route('admin.dashboard', ['service' => $item['key']] + request()->only('range', 'from', 'to')) }}#service-analytics" data-service="{{ $item['key'] }}" @if ($isOpen) aria-current="true" @endif
                   class="group {{ $card }} p-5 flex flex-col gap-3 min-w-0 transition hover:border-navy-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy-600 {{ $isOpen ? 'ring-2 ring-navy-700' : '' }}">
                    <span class="flex items-center gap-2 min-w-0">
                        <span class="w-7 h-7 rounded-lg {{ $isOpen ? 'bg-navy-700 text-white' : 'bg-navy-50 text-navy-700' }} flex items-center justify-center shrink-0"><i data-lucide="{{ $item['icon'] }}" class="w-3.5 h-3.5"></i></span>
                        <span class="text-xs font-semibold text-slate-600 truncate">{{ $item['label'] }}</span>
                        <i data-lucide="chevron-right" class="w-4 h-4 ml-auto text-slate-300 group-hover:text-navy-700 shrink-0"></i>
                    </span>
                    <span class="block min-w-0">
                        <span class="money-blur block text-[28px] leading-none font-bold text-slate-900 tracking-tight tabular-nums truncate">{{ $money('PHP', $item['revenue']['PHP'] ?? 0.0) }}</span>
                        {{-- Dollars are kept apart from pesos. --}}
                        @foreach ($extra as $currency => $amount)<span class="money-blur block mt-1.5 text-sm font-bold text-slate-700 tabular-nums">+ {{ $money($currency, $amount) }}</span>@endforeach
                    </span>
                    <span class="mt-auto flex items-center gap-2 text-xs text-slate-500 min-w-0">
                        @if ($item['change'] !== null)
                            <span class="{{ $pill }} {{ $item['change'] > 0 ? 'bg-emerald-50 text-emerald-700' : ($item['change'] < 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600') }} tabular-nums" title="Against the period of the same length just before">{{ $item['change'] > 0 ? '+' : ($item['change'] < 0 ? '−' : '') }}{{ abs($item['change']) }}%</span>
                        @endif
                        <span class="truncate">{{ number_format($item['files']) }} {{ Str::plural($item['unit'], $item['files']) }}{{ $inRange }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    @if ($service)
        @include('admin.partials._service-analytics', ['service' => $service, 'range' => $range])
    @else
    {{-- The latest bookings, and beside them what is running out and who has written in. --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">

        <section class="lg:col-span-8 {{ $card }} overflow-hidden flex flex-col" aria-labelledby="recent-bookings-heading">
            <div class="{{ $cardHead }} pb-4">
                <div>
                    <h2 id="recent-bookings-heading" class="{{ $title }}">Recent Bookings</h2>
                    <p class="{{ $sub }}">Latest {{ $recentBookings->count() }} of {{ number_format($totalBookings) }} {{ Str::plural('booking', $totalBookings) }} &middot; website requests are counted as inquiries</p>
                </div>
                <a href="{{ route('ticketing.tickets.index') }}" class="{{ $link }}">All bookings <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a>
            </div>

            @if ($recentBookings->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50 border-y border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <th scope="col" class="px-5 py-2.5 whitespace-nowrap">Client</th>
                                <th scope="col" class="px-3 py-2.5 whitespace-nowrap hidden md:table-cell">Package / route</th>
                                <th scope="col" class="px-3 py-2.5 whitespace-nowrap hidden sm:table-cell">Travel date</th>
                                <th scope="col" class="px-3 py-2.5 whitespace-nowrap">Status</th>
                                <th scope="col" class="px-3 py-2.5 whitespace-nowrap hidden md:table-cell">Payment</th>
                                <th scope="col" class="px-5 py-2.5 whitespace-nowrap text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentBookings as $booking)
                                @php
                                    $tone = $statusTone[$booking->status] ?? ['pill' => 'bg-slate-100 text-slate-600'];
                                    // Ticket payment statuses, in the dashboard's payment words.
                                    $payment = $booking->is_quotation ? null : ($paymentTone[[
                                        \App\Models\TicketBooking::PAYMENT_FULL => 'fully_paid',
                                        \App\Models\TicketBooking::PAYMENT_PARTIAL => 'deposit_paid',
                                        \App\Models\TicketBooking::PAYMENT_UNPAID => 'unpaid',
                                    ][$booking->payment_status] ?? ''] ?? null);
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-8 h-8 rounded-full bg-navy-100 text-navy-700 text-[11px] font-bold flex items-center justify-center shrink-0">{{ $initials($booking->contact_name) }}</span>
                                            <div class="min-w-0">
                                                <div class="text-sm font-semibold text-slate-900 truncate max-w-[180px]">{{ $booking->contact_name }}</div>
                                                <div class="text-[11px] text-slate-500 whitespace-nowrap"><span class="font-mono">{{ $booking->booking_reference }}</span> &middot; {{ $booking->total_passengers }} pax</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 hidden md:table-cell">
                                        <span class="text-sm text-slate-600 truncate block max-w-[200px]">{{ $booking->package_name ?: trim($booking->origin.' → '.$booking->destination, ' →') ?: '—' }}</span>
                                    </td>
                                    <td class="px-3 py-3 hidden sm:table-cell">
                                        <span class="text-sm text-slate-600 tabular-nums whitespace-nowrap">{{ $booking->departure_date?->format('M j, Y') ?? '—' }}</span>
                                    </td>
                                    <td class="px-3 py-3">
                                        <span class="{{ $pill }} capitalize {{ $tone['pill'] }}">{{ $booking->is_quotation ? 'Quotation' : $booking->status }}</span>
                                    </td>
                                    <td class="px-3 py-3 hidden md:table-cell">
                                        @if ($payment)
                                            <span class="{{ $pill }} {{ $payment['pill'] }}">{{ $payment['label'] }}</span>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap">
                                        <span class="money-blur">{{ (float) $booking->total_amount > 0 ? '₱'.number_format((float) $booking->total_amount, 0) : '—' }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="flex flex-col items-center justify-center text-center gap-2 py-14 px-6 border-t border-slate-100">
                    <i data-lucide="calendar-x" class="w-7 h-7 text-slate-300"></i>
                    <p class="text-sm font-semibold text-slate-500">No bookings{{ $range->isAllTime() ? ' yet' : $inRange }}</p>
                    <p class="text-xs text-slate-400">New bookings will appear here as they come in.</p>
                </div>
            @endif
        </section>

        <div class="lg:col-span-4 space-y-4">

            {{-- Client documents running out (Reports & Analytics > Expiring Documents). --}}
            <section class="{{ $card }} {{ $expiring['expired'] ? 'ring-1 ring-rose-200' : '' }}" aria-labelledby="expiring-heading">
                <div class="{{ $cardHead }}">
                    <div class="min-w-0">
                        <h2 id="expiring-heading" class="{{ $title }}">Expiring Client Documents</h2>
                        <p class="{{ $sub }}">
                            @if ($expiring['expired'] + $expiring['month'] > 0)
                                <span class="font-semibold text-amber-700">{{ $expiring['month'] }}</span> within 30 days
                                @if ($expiring['expired'])
                                    &middot; <span class="font-semibold text-rose-700">{{ $expiring['expired'] }} already expired</span>
                                @endif
                            @else
                                Visas, passports and ACR I-Cards
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('admin.expiring-documents.index') }}" class="{{ $link }}">View and remind <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a>
                </div>

                <div class="p-5 pt-4">
                    @if ($expiring['soonest']->isNotEmpty())
                        <ul class="space-y-2">
                            @foreach ($expiring['soonest'] as $row)
                                <li class="flex items-center gap-3 px-3 py-2 rounded-lg border border-slate-100">
                                    <span class="w-11 shrink-0 rounded-lg py-1 text-center {{ $row['days'] <= 30 ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600' }}">
                                        <span class="block text-[15px] font-bold leading-tight tabular-nums">{{ $row['days'] }}</span>
                                        <span class="block text-[9px] font-semibold uppercase">{{ Str::plural('day', $row['days']) }}</span>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-slate-900 truncate">{{ $row['name'] }}</span>
                                        <span class="block text-[11px] text-slate-500 truncate">{{ $row['label'] }} &middot; {{ $row['date']->format('M j, Y') }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-sm text-slate-400 text-center py-6">No client documents coming up for renewal.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @if ($staff)
        @include('admin.partials._staff-activity', ['staff' => $staff, 'range' => $range])
    @endif
    @endif

</div>
@endsection
