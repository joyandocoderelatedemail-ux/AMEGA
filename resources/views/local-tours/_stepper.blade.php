{{--
    The Local Tours step header, the same stepper as the ticketing wizard and the other desks: "Step N - Title",
    the round step number, and one bar per step (olive now, navy done, grey ahead). Step 0 is the Overview, then
    the booking's stages (LocalTourBooking::STAGES) as Steps 1 to 7.

    Expects $pillIcon, $pillText and $reached (the furthest step done or under way), inside an x-data with `step`.
    $cancelled shows the booking off the pipeline.
--}}
@use('App\Models\LocalTourBooking')
@php
    $steps = [0 => 'Overview'] + array_combine(range(1, count(LocalTourBooking::STAGES)), array_values(LocalTourBooking::STAGES));
    $last = array_key_last($steps);
    $cancelled ??= false;
@endphp
<div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card space-y-6" x-data="{ titles: @js($steps) }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="min-w-0">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-primary/10 text-primary text-xs font-semibold">
                <i data-lucide="{{ $pillIcon }}" class="w-3.5 h-3.5"></i>
                <span>{{ $pillText }}</span>
            </span>
            <h1 class="mt-1.5 text-xl sm:text-2xl font-bold text-slate-900">
                @if ($cancelled)
                    Cancelled
                @else
                    <span x-text="'Step ' + step + ' - ' + titles[step]"></span>
                @endif
            </h1>
        </div>
        @unless ($cancelled)
            <div class="flex items-center gap-2 whitespace-nowrap">
                <span class="text-xs font-semibold text-slate-500">Step</span>
                <span class="w-8 h-8 rounded-full bg-primary text-white font-bold text-sm flex items-center justify-center shadow-md shadow-primary/30" x-text="step"></span>
                <span class="text-xs font-semibold text-slate-500">of {{ $last }}</span>
            </div>
        @endunless
    </div>

    <div class="grid gap-1.5" style="grid-template-columns: repeat({{ count($steps) }}, minmax(0, 1fr))">
        @foreach ($steps as $number => $title)
            <div class="flex flex-col gap-1.5" :aria-current="step === {{ $number }} ? 'step' : null" title="{{ $title }}">
                <div class="h-2 rounded-full" :class="{{ $cancelled ? 'false' : 'true' }} && step === {{ $number }} ? 'bg-accent' : ({{ $number }} <= {{ (int) $reached }} ? 'bg-primary' : 'bg-gray-200')"></div>
                <span class="text-[9px] font-bold uppercase tracking-wider truncate hidden lg:block"
                      :class="{{ $cancelled ? 'false' : 'true' }} && step === {{ $number }} ? 'text-slate-900' : ({{ $number }} <= {{ (int) $reached }} ? 'text-primary' : 'text-slate-400')">{{ $title }}</span>
            </div>
        @endforeach
    </div>

    @if ($cancelled)
        <p class="text-sm font-semibold text-rose-700">This booking was cancelled and is off the pipeline.</p>
    @endif
</div>
