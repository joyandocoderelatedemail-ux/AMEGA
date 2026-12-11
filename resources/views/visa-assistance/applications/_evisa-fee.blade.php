{{--
    E-Visa Step 4: the visa fee AMEGA paid on the e-visa website, with its amount, date, reference and receipt. Kept in
    the file's visa fee payment fields (visa_payout_*); the file moves on once it is recorded (when it has a visa fee).
    Expects $application, $label, $field, $secondary.
--}}
@php
    $receipts = $application->documents->where('document_type', 'visa_fee_receipt')->values();
    $money = fn ($amount) => $application->currency.' '.number_format((float) $amount, 2);
@endphp
<div class="rounded-xl border {{ $application->visa_paid_out_at ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4 mb-3" data-evisa-fee>
    <p class="text-xs font-bold text-dark mb-2">Visa fee paid online</p>
    @if ($application->visa_paid_out_at)
        <p class="text-xs font-semibold text-emerald-700">
            Paid {{ $money($application->visa_payout_amount) }} on {{ $application->visa_paid_out_at->format('M d, Y') }}
            &middot; reference <span class="font-mono">{{ $application->visa_payout_reference }}</span>.
        </p>
        @foreach ($receipts as $receipt)
            <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-600"></i>
                <a href="{{ route('visa.documents.download', [$receipt, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $receipt->original_name }}</a>
            </div>
        @endforeach
    @elseif (! $application->isReleasedLocked())
        <p class="text-[11px] text-dark/60 mb-3">Once the visa fee is paid on the website, record it here with the receipt. The file's visa fee is {{ $money($application->visa_fee) }}.</p>
        <form method="POST" action="{{ route('visa.applications.evisa-fee', $application) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @csrf
            <div>
                <label for="evisa_fee_amount" class="{{ $label }}">Amount paid ({{ $application->currency }}) *</label>
                <input id="evisa_fee_amount" type="number" name="visa_payout_amount" required min="0.01" step="0.01" value="{{ old('visa_payout_amount', (float) $application->visa_fee ?: '') }}" class="{{ $field }}">
                @error('visa_payout_amount') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="evisa_fee_date" class="{{ $label }}">Date paid *</label>
                <input id="evisa_fee_date" type="date" name="visa_paid_out_at" required max="{{ now()->toDateString() }}" value="{{ old('visa_paid_out_at', now()->toDateString()) }}" class="{{ $field }}">
                @error('visa_paid_out_at') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="evisa_fee_reference" class="{{ $label }}">Payment reference *</label>
                <input id="evisa_fee_reference" type="text" name="visa_payout_reference" required maxlength="100" value="{{ old('visa_payout_reference') }}" class="{{ $field }}">
                @error('visa_payout_reference') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="evisa_fee_receipt" class="{{ $label }}">Receipt *</label>
                <input id="evisa_fee_receipt" type="file" name="receipt" required accept=".jpg,.jpeg,.png,.webp,.pdf"
                       class="w-full text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
                @error('receipt') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-4">
                <button type="submit" class="{{ $secondary }}"><i data-lucide="receipt" class="w-4 h-4"></i> Record visa fee payment</button>
            </div>
        </form>
    @endif
</div>
