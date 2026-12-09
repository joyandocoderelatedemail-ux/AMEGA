{{--
    The costing changed (the admin when approving, or the agent's fees after signing): the agreement is reprinted. When an amount changed after the
    client had signed, the signature was cleared and the client signs the new agreement before the file moves on.
    A group E-Visa whose applicants changed since the admin set the costing is flagged too. Expects $application.
--}}
@php
    $resign = $application->agreement_resign_needed;
    $printedSince = $application->agreement_reprinted_at !== null && $application->costing_updated_at !== null
        && $application->agreement_reprinted_at->gte($application->costing_updated_at);
    $money = fn ($amount) => $application->currency.' '.number_format((float) $amount, 2);
@endphp
@if ($application->costingNeedsReprint())
    <div class="mb-6 rounded-2xl border px-5 py-4 {{ $resign ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200' }}" role="status">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs">
                <p class="font-bold {{ $resign ? 'text-amber-900' : 'text-dark' }}">
                    @if ($application->costing_amounts_changed)
                        Costing changed by {{ $application->costingUpdatedBy?->name ?? 'staff' }} on {{ $application->costing_updated_at?->format('M j, Y') }}:
                        {{ $money($application->costing_previous_total) }} → {{ $money($application->total_amount) }}
                    @else
                        Costing details updated by {{ $application->costingUpdatedBy?->name ?? 'staff' }} on {{ $application->costing_updated_at?->format('M j, Y') }}
                    @endif
                </p>
                <p class="mt-0.5 {{ $resign ? 'text-amber-800' : 'text-dark/60' }}">
                    @if ($resign && $printedSince)
                        New agreement printed. Record that the client signed it to move the file on.
                    @elseif ($resign)
                        The client's signature was cleared. Print the new agreement for the client to sign, then record it here.
                    @else
                        The amounts the client signed for are the same. Reprint the agreement if the client needs a copy.
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('visa.applications.agreement', $application) }}" target="_blank" rel="noopener"
                   @unless ($printedSince) onclick="setTimeout(() => window.location.reload(), 1500)" @endunless
                   class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 text-dark/70 font-bold text-xs rounded-xl hover:border-gray-300">
                    <i data-lucide="printer" class="w-4 h-4"></i> {{ $printedSince ? 'Print again' : 'Reprint agreement' }}
                </a>
                @if ($resign && $printedSince)
                    <form method="POST" action="{{ route('visa.applications.agreement-resigned', $application) }}" class="m-0">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-navy-700 hover:bg-navy-800 text-white font-bold text-xs rounded-xl">
                            <i data-lucide="pen-line" class="w-4 h-4"></i> Client signed the new agreement
                        </button>
                    </form>
                @endif
            </div>
        </div>
        <div class="mt-3 max-w-xl">
            @include('visa-assistance.applications._costing-lines', ['application' => $application])
        </div>
    </div>
@endif
@if ($application->costingHeadcountChanged())
    <div class="mb-6 rounded-2xl bg-amber-50 border border-amber-200 px-5 py-3 text-xs font-semibold text-amber-900" role="alert">
        The admin set the costing for {{ $application->costing_headcount }} applicants; the file now has {{ $application->feeHeadcount() }}.
        The fees were not changed. Ask the admin to check the costing.
    </div>
@endif
