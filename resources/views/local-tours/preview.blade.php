@extends('layouts.local-tours')

@section('title', $booking->reference.' - Local Tours - AMEGA')

@php
    /**
     * A booking read-only, as an approver reviews it (from Local Tour Approvals): the tour, guests, trip and price as
     * quoted, and the files on the booking. The approver approves it (with the agent's commission, for an admin) or
     * returns it here, as on the Immigration, Visa and SRRV previews.
     */
    $user = auth()->user();
    $canApprove = $user->can('local_tours.approve') && $booking->isAwaitingApproval();
    $hold = \App\Support\CaseProgress::approvalHold($booking->approval_status);
    $card = 'bg-white rounded-xl border border-slate-200 p-5 sm:p-6';
@endphp

@section('content')
<div class="space-y-6" x-data="{ mode: null }">

    <!-- Top bar: who, status, and Approve / Return -->
    <div class="rounded-xl bg-white border border-slate-200 border-l-4 border-l-amber-400 shadow-sm px-5 py-4 space-y-3" role="status">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 shrink-0 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center"><i data-lucide="eye" class="w-[18px] h-[18px]"></i></span>
                <div>
                    <p class="text-sm font-bold text-slate-900">{{ $booking->lead_guest_name }} &middot; {{ $booking->tourLabel() }} &middot; <span class="font-mono">{{ $booking->reference }}</span></p>
                    <p class="text-xs text-slate-500">The booking as saved{{ $booking->creator ? ' by '.$booking->creator->name : '' }}. Nothing here can be changed from this page.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('local_tours.approve')
                    <a href="{{ route('admin.local-tour-approvals.index') }}" class="px-3 h-9 inline-flex items-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-bold">Back to approvals</a>
                @endcan
                <a href="{{ route('local-tours.bookings.show', $booking) }}" class="px-3 h-9 inline-flex items-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-bold">Open booking</a>
                @if ($booking->quotationBlocker() === null)
                    <a href="{{ route('local-tours.bookings.quotation', $booking) }}" target="_blank" rel="noopener" class="px-3 h-9 inline-flex items-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-bold">Quotation</a>
                @endif
                @if ($canApprove)
                    <button type="button" @click="mode = mode === 'approve' ? null : 'approve'" class="px-4 h-9 inline-flex items-center rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Approve</button>
                    <button type="button" @click="mode = mode === 'return' ? null : 'return'" class="px-4 h-9 inline-flex items-center rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 text-xs font-bold">Return</button>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 border border-slate-200 px-4 py-2.5">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Status</span>
            <span class="inline-flex px-2.5 py-1.5 rounded-lg border text-[11px] font-bold {{ \App\Support\CaseProgress::tone($hold ?? 'preparing') }}">
                {{ $hold ? \App\Support\CaseProgress::holdLabel($hold) : $booking->status_label }}
            </span>
            @if ($hold === 'returned' && $booking->review_note)
                <span class="text-xs font-semibold text-rose-600">{{ $booking->review_note }}</span>
            @endif
        </div>

        @if ($canApprove)
            <form x-show="mode === 'approve'" style="display: none" method="POST" action="{{ route('admin.local-tour-approvals.approve', ['booking', $booking->id]) }}" class="flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 border border-slate-200 px-4 py-2.5">
                @csrf
                @if (\App\Support\Commissions::visibleTo($user))
                    <label class="flex items-center gap-2 text-xs font-semibold">
                        <span>Agent commission (₱)</span>
                        <input type="number" name="commission" min="0" step="0.01" placeholder="0.00" aria-label="Agent commission in pesos (only admins see this)"
                               class="w-32 h-9 rounded-lg border border-slate-300 px-3 text-xs tabular-nums focus:outline-none focus:ring-2 focus:ring-navy-600">
                    </label>
                @endif
                <label class="flex items-center gap-2 text-xs font-semibold">
                    <input type="checkbox" name="admin_acknowledged" value="1" class="w-4 h-4 rounded">
                    I reviewed the quotation and guest details and they are correct.
                </label>
                <button type="submit" class="px-4 h-9 inline-flex items-center rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Approve</button>
            </form>
            <form x-show="mode === 'return'" style="display: none" method="POST" action="{{ route('admin.local-tour-approvals.reject', ['booking', $booking->id]) }}" class="flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 border border-slate-200 px-4 py-2.5">
                @csrf
                <label for="preview-note" class="sr-only">What to correct</label>
                <input id="preview-note" type="text" name="review_note" required maxlength="2000" placeholder="What does the agent need to correct?"
                       class="flex-1 min-w-[16rem] px-3 py-2 rounded-lg bg-white border border-slate-300 text-slate-900 text-xs placeholder:text-slate-400">
                <button type="submit" class="px-4 h-9 inline-flex items-center rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 text-xs font-bold">Return to the agent</button>
            </form>
        @endif

        @if ($errors->any())
            <p class="text-xs font-semibold text-rose-600">{{ $errors->first() }}</p>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <!-- The booking as quoted: tour, guests, trip, price (the same as the quotation) -->
        <div class="lg:col-span-2 {{ $card }} lt-details">
            @include('local-tours._booking-details')
        </div>

        <!-- The files on the booking: the guests' IDs and anything else uploaded -->
        <div class="{{ $card }} space-y-3">
            <h2 class="text-base font-semibold text-slate-900">Files</h2>
            @forelse ($booking->documents->sortBy('id') as $document)
                <p class="flex items-start gap-2 text-sm">
                    <i data-lucide="file-text" class="w-4 h-4 mt-0.5 text-slate-400 shrink-0"></i>
                    <span class="min-w-0">
                        <a href="{{ route('local-tours.documents.download', $document) }}" target="_blank" rel="noopener" class="font-semibold text-navy-700 hover:underline break-all">{{ $document->original_name }}</a>
                        <span class="block text-xs text-slate-500">{{ $document->kindLabel() }} · {{ $document->created_at?->format('M j, Y') }}</span>
                    </span>
                </p>
            @empty
                <p class="text-sm text-slate-500">No files uploaded.</p>
            @endforelse
        </div>
    </div>
</div>

{{-- The shared booking details are written for the printed quotation: give their headings and tables the page's look. --}}
<style>
    .lt-details h2 { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #003B95; margin: 1.25rem 0 .5rem; }
    .lt-details h2:first-child { margin-top: 0; }
    .lt-details table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .lt-details th, .lt-details td { border: 1px solid #e2e8f0; padding: .5rem .75rem; text-align: left; vertical-align: top; }
    .lt-details th { width: 34%; background: #f8fafc; font-weight: 600; color: #475569; }
    .lt-details td.total { font-weight: 700; color: #003B95; }
</style>
@endsection
