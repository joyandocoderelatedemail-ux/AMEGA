{{--
    One of an Immigrant file's own phases (config/immigrant_visas.php): its official websites and the dates and reference
    numbers it keeps. The phase's tick-list follows, from the step panel. Expects $application, $label, $field, $secondary.
--}}
@php
    $visa = $application->immigrantVisa();
    $records = $application->stageRecords();
@endphp
@include('visa-assistance.applications._immigrant-forms')
@if ($links = $visa['links'][$application->status] ?? [])
    <div class="mb-4 rounded-xl bg-primary/5 border border-primary/20 p-4" data-official-sites>
        <p class="text-sm font-bold text-dark mb-3">Official {{ count($links) === 1 ? 'website' : 'websites' }} for this step</p>
        <div class="flex flex-wrap gap-3">
            @foreach ($links as $site)
                <a href="{{ $site['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-3 px-4 py-3 bg-primary text-white rounded-xl hover:bg-primary-light transition-all">
                    <i data-lucide="external-link" class="w-4 h-4 shrink-0"></i>
                    <span><span class="block text-sm font-bold">{{ $site['label'] }}</span><span class="block text-xs text-white/80">{{ parse_url($site['url'], PHP_URL_HOST) }}</span></span>
                </a>
            @endforeach
        </div>
    </div>
@endif

@if ($records !== [])
    <form method="POST" action="{{ route('visa.applications.stage', $application) }}" class="rounded-xl border {{ $application->missingRecords() === [] ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4" data-immigrant-records>
        @csrf
        <input type="hidden" name="action" value="record">
        <p class="text-xs font-bold text-dark mb-3">Dates and reference numbers <span class="font-normal text-dark/50">(save each one as it comes)</span></p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            @foreach ($records as $column => [$text, $type, $required])
                @php $value = $application->getAttribute($column); @endphp
                <div>
                    <label for="record-{{ $column }}" class="{{ $label }}">{{ $text }}{{ $required ? ' *' : '' }}</label>
                    <input id="record-{{ $column }}" type="{{ $type }}" name="{{ $column }}" @if ($type === 'text') maxlength="100" @endif
                           value="{{ old($column, $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value) }}" class="{{ $field }}">
                    @error($column) <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <button type="submit" class="{{ $secondary }} mt-3"><i data-lucide="save" class="w-4 h-4"></i> Save details</button>
    </form>
@endif

@if ($application->status === 'lodged' && ! $application->isFullyPaid())
    <p class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900" data-balance-due>
        <strong>Balance {{ $application->currency }} {{ number_format($application->outstandingBalance(), 2) }}.</strong>
        The cashier collects it before the file moves on to {{ $application->stageLabel('appointment') }}.
    </p>
@endif

@foreach ($visa['reminders'] ?? [] as $reminder)
    <p class="mt-3 text-[11px] text-dark/60 flex items-start gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 shrink-0 mt-0.5"></i><span>{{ $reminder }}</span></p>
@endforeach
