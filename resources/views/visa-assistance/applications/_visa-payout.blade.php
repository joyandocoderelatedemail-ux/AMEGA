{{--
    The visa fee AMEGA pays out, on a flow with VisaFlow 'pays_visa_fee' (the UAE): the agent asks for it once the client
    has paid in full, an admin approves it (or returns it), then the agent records the payment with its receipt.
    Expects $application, $field, $label, $button.
--}}
@php
    $payout = $application->visa_payout_status;
    $amount = $application->currency.' '.number_format((float) ($application->visa_payout_amount ?? $application->visa_fee), 2);
    $requestBlocker = $application->payoutRequestBlocker();
@endphp
<div class="rounded-xl border p-4 mb-4 space-y-3 {{ $application->visa_paid_out_at ? 'bg-emerald-50 border-emerald-200' : 'bg-gray-50 border-gray-200' }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-bold text-dark">Visa fee payment <span class="font-normal text-dark/60">· {{ $amount }}</span></p>
        <span class="px-2 py-0.5 rounded-full border text-[11px] font-bold {{ match (true) {
            $application->visa_paid_out_at !== null => 'bg-emerald-50 border-emerald-200 text-emerald-700',
            $payout === 'approved' => 'bg-navy-50 border-navy-200 text-navy-700',
            $payout === 'returned' => 'bg-rose-50 border-rose-200 text-rose-700',
            default => 'bg-amber-50 border-amber-200 text-amber-800',
        } }}">{{ match (true) {
            $application->visa_paid_out_at !== null => 'Paid',
            $payout === 'requested' => 'Waiting for admin approval',
            $payout === 'approved' => 'Approved: pay and record it',
            $payout === 'returned' => 'Returned by the admin',
            default => 'Not requested',
        } }}</span>
    </div>

    @if ($application->visa_paid_out_at)
        <p class="text-xs text-emerald-800">Paid on {{ $application->visa_paid_out_at->format('M j, Y') }} · ref. {{ $application->visa_payout_reference }}@if ($application->payoutReviewedBy) · approved by {{ $application->payoutReviewedBy->name }}@endif</p>
    @elseif ($payout === 'approved')
        <form method="POST" action="{{ route('visa.applications.visa-payout.record', $application) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            @csrf
            <div>
                <label for="visa_paid_out_at" class="{{ $label }}">Paid on *</label>
                <input id="visa_paid_out_at" type="date" name="visa_paid_out_at" required max="{{ now()->toDateString() }}" value="{{ old('visa_paid_out_at') }}" class="{{ $field }}">
            </div>
            <div>
                <label for="visa_payout_reference" class="{{ $label }}">Receipt / reference no. *</label>
                <input id="visa_payout_reference" type="text" name="visa_payout_reference" required maxlength="100" value="{{ old('visa_payout_reference') }}" class="{{ $field }}">
            </div>
            <div>
                <label for="visa_payout_receipt" class="{{ $label }}">Receipt (PDF or image) *</label>
                <input id="visa_payout_receipt" type="file" name="receipt" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-dark/70">
            </div>
            <div class="sm:col-span-3"><button type="submit" class="{{ $button }}"><i data-lucide="banknote" class="w-4 h-4"></i> Record visa fee payment</button></div>
        </form>
    @elseif ($payout === 'requested')
        <p class="text-xs text-dark/70">Asked by {{ $application->payoutRequestedBy?->name ?? 'an agent' }}{{ $application->visa_payout_requested_at ? ' on '.$application->visa_payout_requested_at->format('M j, Y g:i A') : '' }}. Pay it only once an admin approves it on Visa Approvals.</p>
    @else
        @if ($payout === 'returned' && $application->visa_payout_note)
            <p class="text-xs font-semibold text-rose-700">Returned: {{ $application->visa_payout_note }}</p>
        @endif
        <p class="text-xs text-dark/70">AMEGA pays the visa fee for the client. Ask an admin to approve it once the client has paid in full.</p>
        @if ($requestBlocker)
            <p class="text-xs font-semibold text-amber-800">{{ $requestBlocker }}</p>
        @else
            <form method="POST" action="{{ route('visa.applications.visa-payout.request', $application) }}">
                @csrf
                <button type="submit" class="{{ $button }}"><i data-lucide="send" class="w-4 h-4"></i> Request visa fee payment</button>
            </form>
        @endif
    @endif
</div>
