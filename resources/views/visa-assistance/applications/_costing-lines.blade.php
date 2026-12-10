{{-- The costing lines the admin set, as a small list with remarks and the total. Expects $application (with costLines). --}}
@if ($application->costLines->isNotEmpty())
    <div class="rounded-xl border border-gray-200 bg-white">
        <p class="px-4 pt-3 text-[10px] font-bold uppercase tracking-wider text-dark/40">Costing set by the admin</p>
        <ul class="px-4 py-2 divide-y divide-gray-100">
            @foreach ($application->costLines as $line)
                <li class="py-1.5 flex items-start justify-between gap-3 text-xs">
                    <span class="text-dark/70">{{ $line->description }}@if ($line->remarks)<span class="block text-[11px] text-dark/45">{{ $line->remarks }}</span>@endif @foreach ($line->parts ?? [] as $part)<span class="block pl-3 text-[11px] text-dark/50">&ndash; {{ $part['description'] }} {{ number_format((float) $part['amount'], 2) }}</span>@endforeach</span>
                    <span class="font-semibold text-dark whitespace-nowrap">{{ number_format((float) $line->amount, 2) }}</span>
                </li>
            @endforeach
        </ul>
        <p class="px-4 pb-3 flex justify-between text-xs font-bold text-dark"><span>Total</span><span>{{ $application->currency }} {{ number_format((float) $application->total_amount, 2) }}</span></p>
    </div>
@endif
