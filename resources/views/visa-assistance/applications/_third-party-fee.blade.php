{{--
    China and the UAE, when Step 1 says a third party pays the visa fee: who was paid, when, how much and the receipt
    (kept in the file's liaison fields). Expects $application, $label, $field, $secondary.
--}}
@php
    $receipts = $application->documents->where('document_type', 'visa_fee_receipt')->where('remarks', 'Third party receipt')->values();
@endphp
<div class="rounded-xl border {{ $application->liaison_handed_at ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4 mb-4" data-third-party-fee>
    <p class="text-xs font-bold text-dark mb-2">Visa fee paid by a third party</p>
    @if ($application->liaison_handed_at)
        <p class="text-xs font-semibold text-emerald-700">
            {{ $application->currency }} {{ number_format((float) $application->liaison_fee_amount, 2) }} paid to <span class="font-bold">{{ $application->liaison_agency }}</span> on {{ $application->liaison_handed_at->format('M d, Y') }}@if ($application->liaison_reference) &middot; reference <span class="font-mono">{{ $application->liaison_reference }}</span>@endif.
        </p>
        @foreach ($receipts as $receipt)
            <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-600"></i>
                <a href="{{ route('visa.documents.download', [$receipt, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $receipt->original_name }}</a>
            </div>
        @endforeach
    @elseif (! $application->isFullyPaid())
        <p class="text-xs font-semibold text-amber-800">The client must pay in full at the cashier first. Balance: {{ $application->currency }} {{ number_format($application->outstandingBalance(), 2) }}.</p>
    @elseif (! $application->isReleasedLocked())
        <form method="POST" action="{{ route('visa.applications.liaison', $application) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            @csrf
            <input type="hidden" name="action" value="third_party">
            <div class="sm:col-span-2">
                <label for="third_party_name" class="{{ $label }}">Third party *</label>
                <input id="third_party_name" type="text" name="liaison_agency" required maxlength="150" value="{{ old('liaison_agency') }}" placeholder="Name of the agency or person" class="{{ $field }}">
                @error('liaison_agency') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="third_party_date" class="{{ $label }}">Date paid *</label>
                <input id="third_party_date" type="date" name="liaison_handed_at" required max="{{ now()->toDateString() }}" value="{{ old('liaison_handed_at', now()->toDateString()) }}" class="{{ $field }}">
                @error('liaison_handed_at') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="third_party_amount" class="{{ $label }}">Visa fee paid ({{ $application->currency }}) *</label>
                <input id="third_party_amount" type="number" name="liaison_fee_amount" required min="0.01" step="0.01" value="{{ old('liaison_fee_amount', (float) $application->visa_fee ?: '') }}" class="{{ $field }}">
                @error('liaison_fee_amount') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="third_party_reference" class="{{ $label }}">Reference</label>
                <input id="third_party_reference" type="text" name="liaison_reference" maxlength="100" value="{{ old('liaison_reference') }}" class="{{ $field }}">
            </div>
            <div>
                <label for="third_party_receipt" class="{{ $label }}">Receipt *</label>
                <input id="third_party_receipt" type="file" name="receipt" required accept=".jpg,.jpeg,.png,.webp,.pdf"
                       class="w-full text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
                @error('receipt') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-3">
                <button type="submit" class="{{ $secondary }}"><i data-lucide="receipt" class="w-4 h-4"></i> Record visa fee payment</button>
            </div>
        </form>
    @endif
</div>
