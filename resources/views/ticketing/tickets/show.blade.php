@extends('layouts.ticketing')

@section('title', 'Ticket Details - ' . $ticket->booking_reference)

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    
    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
        <a href="{{ route('ticketing.tickets.index') }}" class="inline-flex items-center gap-1.5 text-xs font-heading font-bold text-dark/60 hover:text-primary transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Back to Ticket Directory</span>
        </a>

        <div class="flex items-center gap-2">
            @if ($ticket->isQuotation())
                {{-- A quotation prints as a Quotation; the Booking Agreement is for when the client agrees. --}}
                <a href="{{ route('ticketing.quotations.print', $ticket) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary text-white font-heading font-bold text-xs transition-colors shadow-sm hover:bg-navy">
                    <i data-lucide="printer" class="w-4 h-4 text-accent"></i>
                    <span>Print Quotation</span>
                </a>
            @elseif($ticket->bookingAgreement)
                <a href="{{ route('ticketing.agreements.show', $ticket->bookingAgreement) }}" 
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary text-white font-heading font-bold text-xs transition-colors shadow-sm hover:bg-navy">
                    <i data-lucide="file-check-2" class="w-4 h-4 text-accent"></i>
                    <span>View Booking Agreement</span>
                </a>
            @else
                <a href="{{ route('ticketing.agreements.create', $ticket) }}" 
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary text-white font-heading font-bold text-xs transition-colors shadow-sm hover:bg-navy">
                    <i data-lucide="file-signature" class="w-4 h-4 text-accent"></i>
                    <span>Generate Booking Agreement</span>
                </a>
            @endif

            <a href="{{ route('ticketing.tickets.consent', $ticket) }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-dark font-heading font-bold text-xs transition-colors shadow-sm">
                <i data-lucide="shield-check" class="w-4 h-4"></i>
                <span>Consent Form</span>
            </a>
            @if ($ticket->passengers->contains('visa_status', 'needs_assistance'))
                <a href="{{ route('ticketing.tickets.visa-waiver', $ticket) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 font-heading font-bold text-xs transition-colors shadow-sm">
                    <i data-lucide="file-warning" class="w-4 h-4"></i>
                    <span>Visa Waiver</span>
                </a>
            @endif
            @if ($ticket->passengers->contains('needs_passport_assistance', true))
                <span class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-50 text-blue-900 font-heading font-bold text-xs shadow-sm">
                    <i data-lucide="book-user" class="w-4 h-4"></i>
                    <span>Needs passport assistance: {{ $ticket->passengers->where('needs_passport_assistance', true)->map->full_name->implode(', ') }}</span>
                </span>
            @endif
            @unless ($ticket->isIssued() || $ticket->isCancelled())
                <a href="{{ route('ticketing.tickets.edit', $ticket) }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-dark font-heading font-bold text-xs transition-colors shadow-sm">
                    <i data-lucide="pencil" class="w-4 h-4"></i>
                    <span>Edit Booking</span>
                </a>
            @endunless
            <a href="{{ route('ticketing.tickets.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-accent text-dark font-heading font-extrabold text-xs uppercase tracking-wider hover:bg-accent-dark transition-all shadow-md shadow-accent/20">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>New Booking</span>
            </a>
        </div>
    </div>

    {{-- Visa Waiver: a passenger booked before the visa was approved. The client signs it, staff tick that it was
         signed and upload the signed copy; the ticket cannot be issued until then. --}}
    @if ($ticket->needsVisaWaiver() && ! $ticket->isCancelled())
        @php $waiverSigned = $ticket->hasSignedVisaWaiver(); @endphp
        <div class="rounded-2xl border {{ $waiverSigned ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-300 bg-amber-50' }} p-5 space-y-4 print:hidden" id="visa-waiver">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <i data-lucide="{{ $waiverSigned ? 'badge-check' : 'file-warning' }}" class="w-5 h-5 mt-0.5 {{ $waiverSigned ? 'text-emerald-600' : 'text-amber-600' }}"></i>
                    <div>
                        <h3 class="font-heading font-bold text-sm text-dark">Visa Waiver</h3>
                        @if ($waiverSigned)
                            <p class="text-xs text-emerald-800 font-semibold">
                                Signed. Recorded {{ $ticket->visa_waiver_signed_at->format('M j, Y g:i A') }}{{ $ticket->visaWaiverSignedBy ? ' by '.$ticket->visaWaiverSignedBy->name : '' }}.
                            </p>
                        @else
                            <p class="text-xs text-amber-900 font-semibold">The visa is not yet approved. The client must sign the waiver before this ticket can be issued.</p>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('ticketing.tickets.visa-waiver', $ticket) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-gray-200 text-dark font-bold text-xs hover:bg-gray-50">
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i><span>Print waiver</span>
                    </a>
                    @if ($waiverSigned)
                        <a href="{{ route('ticketing.tickets.visa-waiver.signed', $ticket) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-gray-200 text-dark font-bold text-xs hover:bg-gray-50">
                            <i data-lucide="download" class="w-3.5 h-3.5"></i><span>Signed copy: {{ \Illuminate\Support\Str::limit($ticket->visa_waiver_name, 28) }}</span>
                        </a>
                    @endif
                </div>
            </div>

            @unless ($ticket->isIssued())
                <form method="POST" action="{{ route('ticketing.tickets.visa-waiver.sign', $ticket) }}" enctype="multipart/form-data"
                      class="space-y-3 p-4 rounded-xl bg-white border border-gray-200">
                    @csrf
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="client_signed" value="1" required @checked(old('client_signed')) class="mt-0.5 rounded border-gray-300 text-primary focus:ring-primary">
                        <span class="text-xs font-bold text-dark">The client signed the waiver</span>
                    </label>
                    @error('client_signed')<p class="text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror

                    <div class="flex flex-wrap items-center gap-2">
                        <input type="file" name="file" required accept="image/jpeg,image/png,image/webp,application/pdf"
                               class="flex-1 min-w-[12rem] text-xs text-dark/70 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer">
                        <button type="submit" class="px-4 py-2 rounded-lg bg-navy-700 text-white text-xs font-bold hover:bg-navy-800 transition-colors">
                            {{ $waiverSigned ? 'Replace signed waiver' : 'Upload signed waiver' }}
                        </button>
                    </div>
                    @error('file')<p class="text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                    <p class="text-[10px] text-dark/40">Upload the actual signed waiver: JPG, PNG, WEBP or PDF, up to 5 MB.</p>
                </form>
            @endunless
        </div>
    @endif

    {{-- Payment and issuance. Working controls, so they stay off the printed
         voucher. Full payment is required before the issue action unlocks, and
         issuing is gated behind the data privacy declaration. --}}
    @php
        $total = (float) $ticket->total_amount;
        $paid = (float) $ticket->amount_paid;
        $balance = $ticket->balanceDue();
        $paidPct = $total > 0 ? min(100, round(($paid / $total) * 100)) : 0;

        $approvalBadge = match (true) {
            $ticket->isAwaitingApproval() => ['Pending approval', 'bg-amber-50', 'text-amber-700', 'ring-amber-200', 'bg-amber-500'],
            $ticket->isRejected() => ['Returned by admin', 'bg-rose-50', 'text-rose-700', 'ring-rose-200', 'bg-rose-500'],
            default => null,
        };

        $payTone = match ($ticket->payment_status) {
            \App\Models\TicketBooking::PAYMENT_FULL => ['bg-emerald-50', 'text-emerald-700', 'ring-emerald-200', 'bg-emerald-500'],
            \App\Models\TicketBooking::PAYMENT_PARTIAL => ['bg-amber-50', 'text-amber-700', 'ring-amber-200', 'bg-amber-500'],
            default => ['bg-slate-100', 'text-slate-600', 'ring-slate-200', 'bg-slate-400'],
        };
    @endphp

    {{-- The airline hold: the PNR and the airline's ticketing deadline. Saved on its own, so it never
         sends the booking back for approval. Rose once the deadline is within 24 hours or has passed. --}}
    @unless ($ticket->isIssued() || $ticket->isCancelled())
        @php
            $holdState = $ticket->deadlineState();
            $holdTone = match ($holdState) {
                'passed' => 'bg-rose-50 ring-rose-200',
                'due' => 'bg-amber-50 ring-amber-200',
                default => 'bg-white ring-slate-200',
            };
        @endphp
        <section id="airline-hold" class="rounded-2xl ring-1 shadow-sm p-5 sm:p-6 print:hidden {{ $holdTone }}" aria-labelledby="airline-hold-heading">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="min-w-0">
                    <h2 id="airline-hold-heading" class="font-heading text-base font-bold text-slate-900">Airline Hold</h2>
                    @if ($holdState === 'passed')
                        <p class="mt-1 text-sm font-semibold text-rose-700">{{ $ticket->deadlineLabel() }}. Check with the airline whether the seats are still held.</p>
                    @elseif ($holdState === 'due')
                        <p class="mt-1 text-sm font-semibold text-amber-800">{{ $ticket->deadlineLabel() }}. It must be paid and issued before then.</p>
                    @elseif ($holdState === 'set')
                        <p class="mt-1 text-sm text-slate-600">{{ $ticket->deadlineLabel() }}.</p>
                    @else
                        <p class="mt-1 text-sm text-slate-500">When the airline holds the seats, record the booking code and its ticketing deadline so nobody lets it lapse.</p>
                    @endif
                </div>
                <form method="POST" action="{{ route('ticketing.tickets.hold', $ticket) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="hold_pnr" class="block text-xs font-semibold text-slate-600 mb-1">Booking code (PNR)</label>
                        <input id="hold_pnr" name="airline_pnr" maxlength="20" value="{{ old('airline_pnr', $ticket->airline_pnr) }}" placeholder="e.g. QWE4RT"
                               class="w-full sm:w-36 h-10 px-3 rounded-lg bg-white border border-slate-300 text-sm font-mono uppercase text-slate-900 placeholder:normal-case placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-navy-500">
                    </div>
                    <div>
                        <label for="hold_deadline" class="block text-xs font-semibold text-slate-600 mb-1">Ticket by</label>
                        <input id="hold_deadline" type="datetime-local" name="ticketing_deadline" value="{{ old('ticketing_deadline', $ticket->ticketing_deadline?->format('Y-m-d\TH:i')) }}"
                               class="w-full sm:w-56 h-10 px-3 rounded-lg bg-white border border-slate-300 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-navy-500">
                    </div>
                    <button type="submit" class="inline-flex items-center justify-center h-10 px-4 rounded-lg bg-navy-700 text-white text-sm font-semibold whitespace-nowrap hover:bg-navy-800 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy-500 focus-visible:ring-offset-2">Save hold</button>
                </form>
            </div>
            @if ($errors->has('airline_pnr') || $errors->has('ticketing_deadline'))
                <p class="mt-2 text-xs text-rose-700">{{ $errors->first('airline_pnr') ?: $errors->first('ticketing_deadline') }}</p>
            @endif
        </section>
    @endunless

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 print:hidden">

        {{-- Payment --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 class="font-heading text-base font-bold text-slate-900">Payment</h2>
                @if ($approvalBadge)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold ring-1 {{ $approvalBadge[1] }} {{ $approvalBadge[2] }} {{ $approvalBadge[3] }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $approvalBadge[4] }}"></span>
                        {{ $approvalBadge[0] }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold ring-1 {{ $payTone[0] }} {{ $payTone[1] }} {{ $payTone[2] }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $payTone[3] }}"></span>
                        {{ ucfirst(str_replace('_', ' ', $ticket->payment_status)) }}
                    </span>
                @endif
            </div>

            <dl class="grid grid-cols-3 gap-3 mb-4">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total</dt>
                    <dd class="text-sm font-bold text-slate-900 tabular-nums mt-1">&#8369;{{ number_format($total, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Paid</dt>
                    <dd class="text-sm font-bold text-emerald-700 tabular-nums mt-1">&#8369;{{ number_format($paid, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Balance</dt>
                    <dd class="text-sm font-bold {{ $balance > 0 ? 'text-amber-700' : 'text-slate-400' }} tabular-nums mt-1">&#8369;{{ number_format($balance, 2) }}</dd>
                </div>
            </dl>

            <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden mb-4"
                 role="img" aria-label="{{ $paidPct }} percent of the total has been paid">
                <div class="h-full rounded-full {{ $ticket->isFullyPaid() ? 'bg-emerald-500' : 'bg-amber-400' }}" style="width: {{ $paidPct }}%"></div>
            </div>

            @if ($ticket->isChargedToAccount() && ! $ticket->isFullyPaid())
                <p class="mb-3 rounded-lg bg-navy-50 border border-navy-100 px-3 py-2 text-xs text-navy-900">
                    Charged to <strong>{{ $ticket->corporateAccount?->company_name ?? 'the company' }}</strong>'s account on {{ $ticket->charged_to_account_at->format('M j, Y') }}, due {{ $ticket->ar_due_date?->format('M j, Y') }}. The company pays through its account.
                </p>
            @endif

            @if ($ticket->isIssued())
                <p class="text-xs text-slate-500">Payment is locked because this ticket has been issued.</p>
            @elseif ($ticket->isCancelled())
                @if ($paid > 0)
                    <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200 mb-4">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <p class="text-xs text-amber-800">
                            This booking is cancelled but <span class="font-bold tabular-nums">&#8369;{{ number_format($paid, 2) }}</span>
                            is still held. Settle it with the client, then record the refund here.
                        </p>
                    </div>
                    @can('ticketing.refund')
                    @include('ticketing.tickets._ledger-form', [
                        'action' => route('ticketing.tickets.refund', $ticket),
                        'amountLabel' => 'Amount refunded',
                        'submitLabel' => 'Record refund',
                        'amountDefault' => number_format($paid, 2, '.', ''),
                    ])
                    @else
                    <p class="text-xs text-slate-500">An admin (or someone with the Refund permission) records the refund.</p>
                    @endcan
                @else
                    <p class="text-xs text-slate-500">This booking is cancelled and nothing is held against it.</p>
                @endif
            @elseif ($total <= 0)
                <p class="text-xs text-amber-700">This booking has no total amount yet, so payment cannot be recorded against it.</p>
            @elseif ($ticket->isAwaitingApproval())
                <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                    <i class="fa-solid fa-hourglass-half text-amber-600 mt-0.5" aria-hidden="true"></i>
                    <p class="text-xs text-amber-800">
                        Sent to the admin for approval{{ $ticket->approval_requested_at ? ' on '.$ticket->approval_requested_at->format('M j, Y g:i A') : '' }}.
                        Once approved, the cashier records the payment.
                    </p>
                </div>
            @elseif ($ticket->isRejected())
                <div class="p-3 rounded-lg bg-rose-50 ring-1 ring-rose-200 space-y-2">
                    <p class="text-xs font-semibold text-rose-800">
                        Returned by {{ $ticket->reviewedBy?->name ?? 'the admin' }}{{ $ticket->reviewed_at ? ' on '.$ticket->reviewed_at->format('M j, Y g:i A') : '' }}:
                    </p>
                    <p class="text-xs text-rose-800 whitespace-pre-line">{{ $ticket->review_note }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('ticketing.tickets.edit', $ticket) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-semibold hover:bg-rose-700">
                            <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                            <span>Correct and resubmit</span>
                        </a>
                        @include('ticketing.tickets._resend-button')
                    </div>
                </div>
            @elseif ($balance <= 0)
                <p class="text-xs text-slate-500">Paid in full. Nothing more to record.</p>
            @elseif (auth()->user()->isAdmin())
                @include('ticketing.tickets._ledger-form', [
                    'action' => route('ticketing.tickets.payment', $ticket),
                    'amountLabel' => 'Amount received',
                    'submitLabel' => 'Record payment',
                    'amountDefault' => number_format($balance, 2, '.', ''),
                    'receiptUpload' => true,
                    'currency' => true,
                ])
            @else
                <div class="flex items-start gap-2.5 p-3 rounded-lg bg-slate-50 ring-1 ring-slate-200">
                    <i class="fa-solid fa-cash-register text-slate-500 mt-0.5" aria-hidden="true"></i>
                    <p class="text-xs text-slate-600">
                        Approved{{ $ticket->reviewedBy ? ' by '.$ticket->reviewedBy->name : '' }}. Waiting for the cashier to record the payment.
                    </p>
                </div>
            @endif
        </div>

        {{-- Issue ticket --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6 flex flex-col">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 class="font-heading text-base font-bold text-slate-900">Issue Ticket</h2>
                @if ($ticket->isIssued())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold ring-1 bg-emerald-50 text-emerald-700 ring-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        Issued
                    </span>
                @endif
            </div>

            @if ($ticket->isIssued())
                <p class="text-sm text-slate-600">
                    Issued {{ $ticket->issued_at?->format('M j, Y \a\t g:ia') }}
                    @if ($ticket->issuedBy)
                        by <span class="font-semibold text-slate-900">{{ $ticket->issuedBy->name }}</span>
                    @endif.
                </p>
                <p class="text-xs text-slate-500 mt-2">
                    Data privacy consent recorded {{ $ticket->consent_accepted_at?->format('M j, Y \a\t g:ia') }}.
                </p>
            @elseif ($ticket->isCancelled())
                <p class="text-sm text-slate-600">A cancelled booking cannot be issued.</p>
            @elseif ($ticket->isAwaitingApproval() || $ticket->isRejected())
                <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                    <i class="fa-solid fa-lock text-amber-600 mt-0.5" aria-hidden="true"></i>
                    <p class="text-xs text-amber-800">
                        {{ $ticket->isRejected() ? 'Returned by the admin.' : 'Waiting for admin approval.' }}
                        The ticket can be issued once it is approved and the cashier has recorded full payment.
                    </p>
                </div>
            @elseif ($ticket->isQuotation())
                <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                    <i data-lucide="file-text" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                    <p class="text-xs text-amber-800">
                        This is a quotation. It was saved without the travel documents, so it cannot be
                        issued as a ticket until the passenger details and required documents are completed.
                    </p>
                </div>
                {{-- Until when the quoted price holds: the agent is told the day before it ends. --}}
                <div class="p-3 rounded-lg ring-1 {{ $ticket->quoteExpired() ? 'bg-rose-50 ring-rose-200' : ($ticket->quoteEnding() ? 'bg-amber-50 ring-amber-200' : 'bg-slate-50 ring-slate-200') }}">
                    <p class="text-xs font-semibold {{ $ticket->quoteExpired() ? 'text-rose-800' : ($ticket->quoteEnding() ? 'text-amber-800' : 'text-slate-700') }}">
                        @if ($ticket->quote_valid_until)
                            This quotation {{ $ticket->quoteEndingLabel() }}.
                        @else
                            This quotation has no end date yet.
                        @endif
                    </p>
                    {{-- The quotation's date is how long AMEGA holds its offer, not the airline's fare. --}}
                    <p class="mt-1 text-[11px] text-slate-600">
                        Airfares are subject to change and seat availability, and are not guaranteed until full payment is received and the ticket is issued. Book &amp; Buy (instant purchase) fares cannot be held.
                    </p>
                    @can('ticketing.edit')
                        <form method="POST" action="{{ route('ticketing.quotations.validity', $ticket) }}" class="mt-2 flex items-center gap-2">
                            @csrf
                            <label for="quote_valid_until" class="sr-only">Valid until</label>
                            <input id="quote_valid_until" type="date" name="quote_valid_until" min="{{ today()->toDateString() }}"
                                   value="{{ old('quote_valid_until', $ticket->quote_valid_until && ! $ticket->quoteExpired() ? $ticket->quote_valid_until->toDateString() : today()->addDays(\App\Models\TicketBooking::QUOTE_VALID_DAYS)->toDateString()) }}"
                                   class="flex-1 h-9 px-2 rounded-lg bg-white border border-slate-300 text-xs text-slate-900">
                            <button type="submit" class="h-9 px-3 rounded-lg bg-white border border-slate-300 text-xs font-semibold text-slate-800 hover:bg-slate-50 whitespace-nowrap">
                                {{ $ticket->quote_valid_until ? 'Change date' : 'Set date' }}
                            </button>
                        </form>
                        @error('quote_valid_until') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                    @endcan
                </div>
                @can('ticketing.create')
                    <a href="{{ route('ticketing.quotations.convert', $ticket) }}"
                       class="inline-flex items-center justify-center gap-2 w-full h-10 px-4 rounded-lg bg-navy-700 text-white text-sm font-semibold hover:bg-navy-800">
                        <i data-lucide="arrow-right-left" class="w-4 h-4"></i>
                        <span>Convert to booking</span>
                    </a>
                @endcan
            @elseif (! $ticket->isPaidOrCharged() || $documentGaps->isNotEmpty())
                @unless ($ticket->isPaidOrCharged())
                    <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                        <i data-lucide="lock" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <p class="text-xs text-amber-800">
                            Full payment is required before this ticket can be issued.
                            @if ($total > 0)
                                Outstanding balance: <span class="font-bold tabular-nums">&#8369;{{ number_format($balance, 2) }}</span>.
                            @endif
                        </p>
                    </div>
                @endunless
                @if ($documentGaps->isNotEmpty())
                    <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200 {{ $ticket->isPaidOrCharged() ? '' : 'mt-3' }}">
                        <i data-lucide="file-warning" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <div class="text-xs text-amber-800 space-y-1">
                            <p>Required documents are still missing. Payment can go ahead, but the ticket cannot be issued until they are uploaded.</p>
                            <ul class="list-disc pl-4 space-y-0.5">
                                @foreach ($documentGaps as $gap)
                                    <li><span class="font-bold">{{ $gap['passenger']->full_name }}:</span> {{ implode(', ', $gap['missing']) }}</li>
                                @endforeach
                            </ul>
                            <a href="#missing-documents-{{ $documentGaps->first()['passenger']->id }}"
                               class="inline-flex items-center gap-1.5 mt-1 px-3 py-1.5 rounded-lg bg-amber-600 text-white font-semibold hover:bg-amber-700 transition-colors">
                                <i data-lucide="upload" class="w-3.5 h-3.5"></i>
                                <span>Upload missing documents</span>
                            </a>
                        </div>
                    </div>
                @endif
            @else
                <form id="issue-ticket" method="POST" action="{{ route('ticketing.tickets.issue', $ticket) }}" class="flex flex-col gap-4 flex-1 scroll-mt-24">
                    @csrf

                    {{-- The flight the airline actually ticketed. It starts from what was held at booking time
                         and replaces it: the agreement, voucher, e-ticket cards and emails all print from it. --}}
                    @php
                        $flightField = 'w-full px-3 py-2 rounded-lg bg-white ring-1 ring-slate-200 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-navy-500';
                        $flightLabel = 'block text-xs font-semibold text-slate-600 mb-1';
                        $flightTime = fn (string $field) => old($field, $ticket->{$field} ? \Illuminate\Support\Carbon::parse($ticket->{$field})->format('H:i') : '');
                        $isRoundTrip = $ticket->trip_type === 'round_trip';
                        // A multi-city trip is issued segment by segment, in the order the legs were saved.
                        $issueSegments = $ticket->trip_type === 'multi_city' ? array_values($ticket->multi_city_segments ?? []) : [];
                        $segmentValue = function (int $index, string $field) use ($ticket, $issueSegments): string {
                            $own = $issueSegments[$index][$field] ?? null;
                            $hasOwn = collect(['flight_number', 'departure_time', 'arrival_time'])->contains(fn ($f) => filled($issueSegments[$index][$f] ?? null));
                            $value = $hasOwn ? $own : ($index === 0 ? $ticket->{$field} : null);
                            $value = $value && $field !== 'flight_number' ? \Illuminate\Support\Carbon::parse($value)->format('H:i') : $value;

                            return (string) old("multi_city_segments.$index.$field", $value ?? '');
                        };
                    @endphp
                    <div class="p-4 rounded-xl bg-slate-50 ring-1 ring-slate-200 space-y-4" id="actual-flight">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Actual Flight Information</p>
                            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                                Enter the flight exactly as the airline ticketed it. It replaces what was held at booking
                                and is printed on the booking agreement, the voucher and the client's e-ticket.
                            </p>
                        </div>

                        @php
                            $flightErrors = collect(['airline_id', 'airline_pnr', 'flight_number', 'departure_time', 'arrival_time', 'return_flight_number', 'return_departure_time', 'return_arrival_time', 'multi_city_segments', 'multi_city_segments.*'])
                                ->flatMap(fn (string $field) => collect($errors->get($field))->flatten());
                        @endphp
                        @if ($flightErrors->isNotEmpty())
                            <div role="alert" class="p-3 rounded-lg bg-rose-50 ring-1 ring-rose-200 text-xs text-rose-800 space-y-0.5">
                                @foreach ($flightErrors as $error)
                                    <p>{{ $error }}</p>
                                @endforeach
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="issue_airline_id" class="{{ $flightLabel }}">Airline <span class="text-rose-600">*</span></label>
                                <select id="issue_airline_id" name="airline_id" required class="{{ $flightField }} {{ $errors->has('airline_id') ? 'ring-rose-400' : '' }}">
                                    <option value="">Choose the airline</option>
                                    @foreach ($airlines as $airline)
                                        <option value="{{ $airline->id }}" @selected((string) old('airline_id', $ticket->airline_id) === (string) $airline->id)>{{ $airline->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="issue_airline_pnr" class="{{ $flightLabel }}">Booking code (PNR) <span class="text-rose-600">*</span></label>
                                <input id="issue_airline_pnr" type="text" name="airline_pnr" required maxlength="20" autocomplete="off"
                                       value="{{ old('airline_pnr', $ticket->airline_pnr) }}" placeholder="e.g. QWE4RT"
                                       class="{{ $flightField }} font-mono uppercase placeholder:normal-case {{ $errors->has('airline_pnr') ? 'ring-rose-400' : '' }}">
                            </div>
                        </div>

                        @if ($issueSegments !== [])
                            @foreach ($issueSegments as $index => $segment)
                                <div>
                                    <p class="text-xs font-semibold text-slate-700 mb-2">Flight {{ $index + 1 }}: {{ $segment['from'] ?? '?' }} → {{ $segment['to'] ?? '?' }}{{ filled($segment['date'] ?? null) ? ' · '.\Illuminate\Support\Carbon::parse($segment['date'])->format('M j, Y') : '' }}</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <div>
                                            <label for="issue_segment_{{ $index }}_flight" class="{{ $flightLabel }}">Flight no. <span class="text-rose-600">*</span></label>
                                            <input id="issue_segment_{{ $index }}_flight" type="text" name="multi_city_segments[{{ $index }}][flight_number]" required maxlength="20" autocomplete="off" placeholder="5J 5054"
                                                   value="{{ $segmentValue($index, 'flight_number') }}"
                                                   class="{{ $flightField }} font-mono uppercase placeholder:normal-case {{ $errors->has("multi_city_segments.$index.flight_number") ? 'ring-rose-400' : '' }}">
                                        </div>
                                        <div>
                                            <label for="issue_segment_{{ $index }}_departs" class="{{ $flightLabel }}">Departs <span class="text-rose-600">*</span></label>
                                            <input id="issue_segment_{{ $index }}_departs" type="time" name="multi_city_segments[{{ $index }}][departure_time]" required value="{{ $segmentValue($index, 'departure_time') }}"
                                                   class="{{ $flightField }} {{ $errors->has("multi_city_segments.$index.departure_time") ? 'ring-rose-400' : '' }}">
                                        </div>
                                        <div>
                                            <label for="issue_segment_{{ $index }}_arrives" class="{{ $flightLabel }}">Arrives <span class="text-rose-600">*</span></label>
                                            <input id="issue_segment_{{ $index }}_arrives" type="time" name="multi_city_segments[{{ $index }}][arrival_time]" required value="{{ $segmentValue($index, 'arrival_time') }}"
                                                   class="{{ $flightField }} {{ $errors->has("multi_city_segments.$index.arrival_time") ? 'ring-rose-400' : '' }}">
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                        <div>
                            <p class="text-xs font-semibold text-slate-700 mb-2">Departing{{ $ticket->origin && $ticket->destination ? ': '.$ticket->origin.' → '.$ticket->destination : '' }}</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label for="issue_flight_number" class="{{ $flightLabel }}">Flight no. <span class="text-rose-600">*</span></label>
                                    <input id="issue_flight_number" type="text" name="flight_number" required maxlength="20" autocomplete="off" placeholder="5J 5054"
                                           value="{{ old('flight_number', $ticket->flight_number) }}"
                                           class="{{ $flightField }} font-mono uppercase placeholder:normal-case {{ $errors->has('flight_number') ? 'ring-rose-400' : '' }}">
                                </div>
                                <div>
                                    <label for="issue_departure_time" class="{{ $flightLabel }}">Departs <span class="text-rose-600">*</span></label>
                                    <input id="issue_departure_time" type="time" name="departure_time" required value="{{ $flightTime('departure_time') }}"
                                           class="{{ $flightField }} {{ $errors->has('departure_time') ? 'ring-rose-400' : '' }}">
                                </div>
                                <div>
                                    <label for="issue_arrival_time" class="{{ $flightLabel }}">Arrives <span class="text-rose-600">*</span></label>
                                    <input id="issue_arrival_time" type="time" name="arrival_time" required value="{{ $flightTime('arrival_time') }}"
                                           class="{{ $flightField }} {{ $errors->has('arrival_time') ? 'ring-rose-400' : '' }}">
                                </div>
                            </div>
                        </div>

                        @endif

                        @if ($isRoundTrip)
                            <div>
                                <p class="text-xs font-semibold text-slate-700 mb-2">Returning{{ $ticket->origin && $ticket->destination ? ': '.$ticket->destination.' → '.$ticket->origin : '' }}</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <div>
                                        <label for="issue_return_flight_number" class="{{ $flightLabel }}">Flight no. <span class="text-rose-600">*</span></label>
                                        <input id="issue_return_flight_number" type="text" name="return_flight_number" required maxlength="20" autocomplete="off" placeholder="5J 5055"
                                               value="{{ old('return_flight_number', $ticket->return_flight_number) }}"
                                               class="{{ $flightField }} font-mono uppercase placeholder:normal-case {{ $errors->has('return_flight_number') ? 'ring-rose-400' : '' }}">
                                    </div>
                                    <div>
                                        <label for="issue_return_departure_time" class="{{ $flightLabel }}">Departs <span class="text-rose-600">*</span></label>
                                        <input id="issue_return_departure_time" type="time" name="return_departure_time" required value="{{ $flightTime('return_departure_time') }}"
                                               class="{{ $flightField }} {{ $errors->has('return_departure_time') ? 'ring-rose-400' : '' }}">
                                    </div>
                                    <div>
                                        <label for="issue_return_arrival_time" class="{{ $flightLabel }}">Arrives <span class="text-rose-600">*</span></label>
                                        <input id="issue_return_arrival_time" type="time" name="return_arrival_time" required value="{{ $flightTime('return_arrival_time') }}"
                                               class="{{ $flightField }} {{ $errors->has('return_arrival_time') ? 'ring-rose-400' : '' }}">
                                    </div>
                                </div>
                            </div>
                        @endif

                        <p class="text-[11px] text-slate-500">A different date? Issue the ticket first, then record it under Flight Changes.</p>
                    </div>

                    <div class="p-3 rounded-lg bg-slate-50 ring-1 ring-slate-200">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Data Privacy and Consent</p>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            The passenger information and uploaded documents held against this booking are
                            collected solely to process and issue this ticket, and are shared with the
                            carrier and relevant authorities only as required to complete travel.
                        </p>
                    </div>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="data_privacy_consent" value="1" required
                               class="mt-0.5 rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                        <span class="text-xs text-slate-700">
                            The client has reviewed the passenger details, flight details, quotation, and
                            airline restrictions, and consents to the processing of their personal data.
                        </span>
                    </label>
                    @error('data_privacy_consent')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror

                    <button type="submit"
                            class="mt-auto w-full px-4 py-2.5 rounded-lg bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700 transition-colors">
                        Issue ticket
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Every payment and refund, with a receipt for each. --}}
    @if ($ticket->payments->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 sm:p-6 print:hidden">
            <h2 class="font-heading text-base font-bold text-slate-900 mb-4">Payment History</h2>
            <div class="overflow-x-auto relative">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500 border-b border-slate-200">
                            <th class="py-2 pr-4">Date</th>
                            <th class="py-2 pr-4">Entry</th>
                            <th class="py-2 pr-4">Method</th>
                            <th class="py-2 pr-4">Reference</th>
                            <th class="py-2 pr-4">Taken by</th>
                            <th class="py-2 pr-4 text-right">Amount</th>
                            <th class="py-2"><span class="sr-only">Receipt</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($ticket->payments as $entry)
                            <tr>
                                <td class="py-2.5 pr-4 whitespace-nowrap text-slate-700">{{ $entry->received_at->format('M j, Y') }}</td>
                                <td class="py-2.5 pr-4 whitespace-nowrap font-semibold text-slate-900">
                                    {{ $entry->receiptNumber() }}
                                    @if ($entry->isRefund())
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-xs font-semibold">Refund</span>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-4 whitespace-nowrap text-slate-700">{{ $entry->methodLabel() }}</td>
                                <td class="py-2.5 pr-4 text-slate-600">{{ $entry->reference ?: '—' }}@if ($entry->note)<span class="block text-xs text-slate-400">{{ $entry->note }}</span>@endif</td>
                                <td class="py-2.5 pr-4 whitespace-nowrap text-slate-600">{{ $entry->receivedBy?->name ?? '—' }}</td>
                                <td class="py-2.5 pr-4 text-right tabular-nums font-semibold whitespace-nowrap {{ $entry->isRefund() ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ $entry->isRefund() ? '−' : '' }}{{ $entry->amountLabel() }}
                                </td>
                                <td class="py-2.5 text-right whitespace-nowrap">
                                    @if ($entry->hasReceiptFile())
                                        <a href="{{ route('ticketing.tickets.payments.receipt-file', [$ticket, $entry]) }}" target="_blank" rel="noopener"
                                           class="mr-3 text-xs font-semibold text-emerald-700 hover:underline" title="{{ $entry->receipt_file_name }}">Actual receipt</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @include('ticketing.tickets._supporting-documents')

    @include('ticketing.tickets._flight-changes')

    {{-- Cancellation: the record stays, with who cancelled it and why. --}}
    @if ($ticket->isCancelled())
        <div class="flex items-start gap-3 p-5 rounded-2xl bg-rose-50 ring-1 ring-rose-200">
            <i data-lucide="x-circle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
            <div class="text-sm text-rose-900">
                <p class="font-bold">Cancelled {{ $ticket->cancelled_at?->format('M j, Y 	 g:ia') }}@if ($ticket->cancelledBy) by {{ $ticket->cancelledBy->name }}@endif</p>
                <p class="mt-1">{{ $ticket->cancellation_reason }}</p>
            </div>
        </div>
    @elseif ((float) $ticket->amount_paid > 0 && ! auth()->user()->can('ticketing.refund'))
        <p class="text-xs text-slate-500 print:hidden">This booking has payments on it, so an admin (or someone with the Refund permission) cancels it.</p>
    @else
        <div x-data="{ open: {{ $errors->has('cancellation_reason') ? 'true' : 'false' }} }" class="print:hidden">
            <button type="button" x-show="!open" @click="open = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-rose-200 text-rose-700 text-xs font-bold hover:bg-rose-50 transition-colors">
                <i data-lucide="x-circle" class="w-4 h-4"></i>
                Cancel this booking
            </button>

            <form x-show="open" x-cloak method="POST" action="{{ route('ticketing.tickets.cancel', $ticket) }}"
                  class="bg-white rounded-2xl border border-rose-200 shadow-sm p-5 sm:p-6 space-y-3">
                @csrf
                <h2 class="font-heading text-base font-bold text-slate-900">Cancel {{ $ticket->booking_reference }}</h2>

                @if ($paid > 0)
                    <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <p class="text-xs text-amber-800">
                            <span class="font-bold tabular-nums">&#8369;{{ number_format($paid, 2) }}</span> has already been received.
                            Cancelling does not return it: settle it with the client afterwards and record the refund on this page.
                        </p>
                    </div>
                @endif
                @if ($ticket->isIssued())
                    <div class="flex items-start gap-2.5 p-3 rounded-lg bg-amber-50 ring-1 ring-amber-200">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <p class="text-xs text-amber-800">This ticket has been issued. Also cancel or void it with the airline.</p>
                    </div>
                @endif

                <div>
                    <label for="cancellation_reason" class="text-xs font-semibold uppercase tracking-wide text-slate-500 block mb-1.5">Reason for cancelling</label>
                    <textarea id="cancellation_reason" name="cancellation_reason" rows="3" maxlength="500" required
                              class="w-full rounded-lg border-slate-300 text-sm focus:border-navy-500 focus:ring-navy-500">{{ old('cancellation_reason') }}</textarea>
                    @error('cancellation_reason')
                        <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit"
                            class="px-4 py-2.5 rounded-lg bg-rose-600 text-white text-sm font-semibold hover:bg-rose-700 transition-colors">
                        Cancel booking
                    </button>
                    <button type="button" @click="open = false"
                            class="px-4 py-2.5 rounded-lg bg-white border border-slate-300 text-slate-700 text-sm font-semibold hover:bg-slate-50 transition-colors">
                        Keep booking
                    </button>
                </div>
            </form>
        </div>
    @endif

    <x-file-owner :file="$ticket" type="ticket" class="print:hidden" />

    @if ($ticket->agent_acknowledged_at)
        <p class="flex items-center gap-2 text-xs text-dark/60 print:hidden">
            <i class="fa-solid fa-user-check text-emerald-600" aria-hidden="true"></i>
            <span>Information confirmed correct by <strong class="text-dark">{{ $ticket->acknowledgedBy?->name ?? 'a former staff member' }}</strong> on {{ $ticket->agent_acknowledged_at->format('M d, Y g:i A') }}</span>
        </p>
    @endif

    @include('ticketing.tickets._confirmation', ['documentGaps' => $documentGaps])

</div>
@endsection
