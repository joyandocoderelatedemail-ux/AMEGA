{{--
    Japan and Korea (config/visa_liaison.php): the file goes through a partner accredited agency. $part 'prepare' (Step 4)
    takes the agency and the date, and prints the acknowledgment the agency signs; 'handover' (the Submission step) explains the process and records the hand-over; 'returned' (Results) records the passport's return.
    Expects $application, $label, $field, $secondary, $part.
--}}
@php
    $liaison = $application->liaison();
    $money = fn ($amount) => $application->currency.' '.number_format((float) $amount, 2);
    $receipts = $application->documents->where('document_type', 'visa_fee_receipt')->where('remarks', 'Liaison agency receipt')->values();
    $locked = $application->isReleasedLocked();
    $takesFee = $application->liaisonTakesFee();
    $ready = filled($application->liaison_agency) && $application->liaison_planned_at !== null;
    $canPrint = $application->printBlockerFor(auth()->user()) === null;
    $done = match ($part) { 'prepare' => $ready, 'handover' => $application->liaison_handed_at !== null, default => $application->liaison_returned_at !== null };
@endphp
@if ($liaison)
<div class="rounded-xl border {{ $done ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4 mb-3" data-liaison>
    @if ($part === 'prepare')
        <p class="text-xs font-bold text-dark">Documents for the liaison agency</p>
        <p class="mt-1 mb-3 text-[11px] text-dark/70">The agency files this application, so nothing is encoded on a website. Enter the agency and the date the documents{{ $takesFee ? ' and the visa fee' : '' }} are given to it, then print the acknowledgment for the agency to sign.</p>
        @if (! $locked && ! $application->liaison_handed_at)
            <form method="POST" action="{{ route('visa.applications.liaison', $application) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                @csrf
                <input type="hidden" name="action" value="prepare">
                <div class="sm:col-span-2">
                    <label for="liaison_agency" class="{{ $label }}">Liaison agency *</label>
                    <input id="liaison_agency" type="text" name="liaison_agency" required maxlength="150" value="{{ old('liaison_agency', $application->liaison_agency) }}" placeholder="Name of the accredited agency" class="{{ $field }}">
                    @error('liaison_agency') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="liaison_planned_at" class="{{ $label }}">Date given to the agency *</label>
                    <input id="liaison_planned_at" type="date" name="liaison_planned_at" required value="{{ old('liaison_planned_at', $application->liaison_planned_at?->toDateString()) }}" class="{{ $field }}">
                    @error('liaison_planned_at') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3 flex flex-wrap items-center gap-2">
                    <button type="submit" class="{{ $ready ? $secondary : $button }}"><i data-lucide="save" class="w-4 h-4"></i> Save</button>
                    @if ($ready && $canPrint)
                        <a href="{{ route('visa.applications.liaison-acknowledgement', $application) }}" target="_blank" rel="noopener" class="{{ $button }}"><i data-lucide="printer" class="w-4 h-4"></i> Print acknowledgment</a>
                    @elseif (! $ready)
                        <span class="text-[11px] text-dark/50">Save the agency and date to print the acknowledgment.</span>
                    @endif
                </div>
            </form>
        @endif
    @elseif ($part === 'handover')
        <p class="text-xs font-bold text-dark">Filed through a liaison agency</p>
        <ol class="mt-1.5 mb-3 space-y-1 text-[11px] text-dark/70 list-decimal list-inside">
            <li>Hand the complete documents{{ $takesFee ? ' and the visa fee' : '' }} to the partner accredited agency{{ $takesFee ? ', and get its receipt' : '' }}.</li>
            <li>The agency files the application at the {{ $liaison['filed_at'] }}{{ $takesFee ? ' and pays the embassy and visa centre fees' : '' }}.</li>
            <li>The agency returns the passport with the result; check it, then release it to the client.</li>
        </ol>
        @if ($takesFee)
            <p class="text-[11px] text-dark/50 mb-3">{{ $liaison['note'] }}</p>
        @endif

        @if ($canPrint)
            <p class="mb-3"><a href="{{ route('visa.applications.liaison-acknowledgement', $application) }}" target="_blank" rel="noopener" class="{{ $secondary }}"><i data-lucide="printer" class="w-4 h-4"></i> Print acknowledgment</a></p>
        @endif

        @if ($application->liaison_handed_at)
            <p class="text-xs font-semibold text-emerald-700">
                Handed to <span class="font-bold">{{ $application->liaison_agency }}</span> on {{ $application->liaison_handed_at->format('M d, Y') }}
                @if ($application->liaison_fee_amount !== null) &middot; visa fee {{ $money($application->liaison_fee_amount) }} @endif @if ($application->liaison_reference) &middot; reference <span class="font-mono">{{ $application->liaison_reference }}</span>@endif.
            </p>
            @foreach ($receipts as $receipt)
                <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                    <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-600"></i>
                    <a href="{{ route('visa.documents.download', [$receipt, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $receipt->original_name }}</a>
                </div>
            @endforeach
        @elseif (! $locked)
            <form method="POST" action="{{ route('visa.applications.liaison', $application) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                @csrf
                <input type="hidden" name="action" value="handover">
                <div class="sm:col-span-2">
                    <label for="liaison_agency" class="{{ $label }}">Liaison agency *</label>
                    <input id="liaison_agency" type="text" name="liaison_agency" required maxlength="150" value="{{ old('liaison_agency', $application->liaison_agency) }}" placeholder="Name of the accredited agency" class="{{ $field }}">
                    @error('liaison_agency') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="liaison_handed_at" class="{{ $label }}">Date handed over *</label>
                    <input id="liaison_handed_at" type="date" name="liaison_handed_at" required max="{{ now()->toDateString() }}" value="{{ old('liaison_handed_at', $application->liaison_planned_at?->isPast() ? $application->liaison_planned_at->toDateString() : now()->toDateString()) }}" class="{{ $field }}">
                    @error('liaison_handed_at') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                @if ($takesFee)
                <div>
                    <label for="liaison_fee_amount" class="{{ $label }}">Visa fee paid to the agency ({{ $application->currency }}) *</label>
                    <input id="liaison_fee_amount" type="number" name="liaison_fee_amount" required min="0" step="0.01" value="{{ old('liaison_fee_amount', (float) $application->visa_fee ?: '') }}" class="{{ $field }}">
                    @error('liaison_fee_amount') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                @endif
                <div>
                    <label for="liaison_reference" class="{{ $label }}">Agency reference</label>
                    <input id="liaison_reference" type="text" name="liaison_reference" maxlength="100" value="{{ old('liaison_reference') }}" placeholder="Their receipt or tracking number" class="{{ $field }}">
                </div>
                <div>
                    <label for="liaison_receipt" class="{{ $label }}">Signed acknowledgment or receipt{{ $takesFee ? ' *' : '' }}</label>
                    <input id="liaison_receipt" type="file" name="receipt" @required($takesFee) accept=".jpg,.jpeg,.png,.webp,.pdf"
                           class="w-full text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
                    @error('receipt') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="{{ $secondary }}"><i data-lucide="send" class="w-4 h-4"></i> Record hand-over</button>
                </div>
            </form>
        @endif
    @else
        <p class="text-xs font-bold text-dark mb-2">Passport back from the liaison agency</p>
        @if ($application->liaison_returned_at)
            <p class="text-xs font-semibold text-emerald-700">{{ $application->liaison_agency }} returned the passport on {{ $application->liaison_returned_at->format('M d, Y') }}.</p>
        @elseif (! $locked)
            <form method="POST" action="{{ route('visa.applications.liaison', $application) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <input type="hidden" name="action" value="returned">
                <div>
                    <label for="liaison_returned_at" class="{{ $label }}">Date returned by {{ $application->liaison_agency ?: 'the agency' }} *</label>
                    <input id="liaison_returned_at" type="date" name="liaison_returned_at" required max="{{ now()->toDateString() }}" value="{{ old('liaison_returned_at', now()->toDateString()) }}" class="{{ $field }}">
                    @error('liaison_returned_at') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="{{ $secondary }}"><i data-lucide="corner-down-left" class="w-4 h-4"></i> Record return</button>
            </form>
        @endif
    @endif
</div>
@endif
