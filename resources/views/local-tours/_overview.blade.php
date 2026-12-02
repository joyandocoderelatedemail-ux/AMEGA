{{--
    Step 0 of a new local tour booking: the tours AMEGA books and who supplies each, the steps every booking goes
    through, and the procedure's reminders (from App\Support\LocalTours). The full reference, with each tour's own
    checks and the driver procedure, is on Suppliers & Procedures.
--}}
@use('App\Models\LocalTourBooking')
@use('App\Support\LocalTours')
@php
    $card = 'bg-white rounded-xl border border-slate-200 p-5 sm:p-6';
    $about = [
        'availability' => 'Check availability and rates with the supplier; confirm the guests and transport, the travel date and the amount quoted.',
        'quotation' => "Present the quotation and secure the client's booking agreement.",
        'guest_details' => "Collect the guest details and upload the guests' valid IDs. The booking then goes to an approver.",
        'supplier' => 'Once approved: submit the booking to the supplier, settle the payment and record their confirmation.',
        'voucher' => 'The cashier records the client\'s payment in full; then check and release the AMEGA voucher.',
        'transport' => 'Assign and brief an AMEGA driver if AMEGA drives, and send the client the final instructions.',
        'completed' => 'Done: keep a copy of the booking records.',
    ];
@endphp
<div class="space-y-6">
    <section class="{{ $card }} space-y-4" aria-labelledby="overview-tours">
        <div>
            <h2 id="overview-tours" class="text-base font-semibold text-slate-900">The tours we book</h2>
            <p class="text-sm text-slate-500">Who supplies each tour. Their full requirements are on <a href="{{ route('local-tours.procedures') }}" class="font-semibold text-navy-700 hover:underline">Suppliers &amp; Procedures</a>.</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach (LocalTours::TOURS as $tour)
                <div class="flex items-start gap-3 rounded-lg border border-slate-200 p-3">
                    <span class="w-9 h-9 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center shrink-0"><i data-lucide="{{ $tour['icon'] }}" class="w-4 h-4"></i></span>
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold text-slate-900">{{ $tour['label'] }}</p>
                        <p class="text-slate-600">{{ $tour['supplier'] }}@if ($tour['phone']) · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $tour['phone']) }}" class="text-navy-700 hover:underline">{{ $tour['phone'] }}</a>@endif</p>
                        <p class="text-xs text-slate-500">Nationality {{ $tour['nationality'] === 'required' ? 'required' : 'only if the operator asks' }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="{{ $card }} space-y-3" aria-labelledby="overview-steps">
        <h2 id="overview-steps" class="text-base font-semibold text-slate-900">How a booking goes</h2>
        <ol class="space-y-2.5">
            @foreach (array_keys(LocalTourBooking::STAGES) as $index => $stage)
                <li class="flex items-start gap-3 text-sm">
                    <span class="w-6 h-6 rounded-full bg-primary/10 text-primary font-bold text-xs flex items-center justify-center shrink-0">{{ $index + 1 }}</span>
                    <span><span class="font-semibold text-slate-900">{{ LocalTourBooking::STAGES[$stage] }}.</span> <span class="text-slate-600">{{ $about[$stage] ?? '' }}</span></span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="{{ $card }} space-y-3" aria-labelledby="overview-reminders">
        <h2 id="overview-reminders" class="text-base font-semibold text-slate-900">Important reminders</h2>
        <ul class="text-sm text-slate-700 space-y-1.5 list-disc pl-5">
            @foreach (LocalTours::REMINDERS as $reminder)<li>{{ $reminder }}</li>@endforeach
        </ul>
    </section>
</div>
