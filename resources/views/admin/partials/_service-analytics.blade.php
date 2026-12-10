@php
    /**
     * One service desk's analytics (App\Services\CoreServiceReport::detail), shown when its card is clicked: what it
     * earned, its chart over the period, where its files stand, what they were for, and the latest ones.
     *
     * @var array<string, mixed> $service
     * @var \App\Support\DateRange $range
     */
    $card = 'bg-white rounded-2xl border border-slate-200 shadow-card';
    $title = 'font-heading text-[15px] font-bold text-slate-900';
    $sub = 'text-xs text-slate-500 mt-0.5';
    $units = Str::plural($service['unit']);
    $sign = fn (string $currency): string => ['PHP' => '₱', 'USD' => 'US$'][$currency] ?? $currency.' ';
    $money = fn (array $amounts): string => $amounts === [] ? '₱0' : collect($amounts)->map(fn ($amount, $currency) => ($amount < 0 ? '−' : '').$sign($currency).number_format(abs($amount), 0))->implode(' + ');
    $inRange = $range->isAllTime() ? '' : ' in this period';

    // The chart's choices: pesos, dollars when the service earned any, and the files opened.
    $trend = $service['trend'];
    $metrics = array_filter(['PHP' => 'Revenue (₱)', 'USD' => 'Revenue (US$)', 'files' => Str::ucfirst($units).' opened'],
        fn (string $metric) => $metric !== 'USD' || collect($trend)->contains(fn ($b) => $b['USD'] > 0), ARRAY_FILTER_USE_KEY);
    $max = collect($metrics)->map(fn ($label, $metric) => max(1, collect($trend)->max($metric)))->all();
    $start = collect(array_keys($metrics))->first(fn ($metric) => collect($trend)->contains(fn ($b) => $b[$metric] > 0));
    $value = fn (string $metric, float $amount): string => $metric === 'files' ? number_format($amount) : $sign($metric).number_format($amount, 0);
    $axis = fn (string $metric, float $amount): string => $metric === 'files' ? number_format($amount, $max['files'] < 2 && $amount > 0 && $amount < 1 ? 1 : 0)
        : $sign($metric).($amount >= 1000000 ? round($amount / 1000000, 1).'M' : ($amount >= 1000 ? round($amount / 1000, 1).'k' : number_format($amount)));
    $labelEvery = max(1, (int) ceil(count($trend) / 12));

    $states = ['open' => ['In progress', 'bg-amber-500'], 'done' => ['Completed', 'bg-emerald-500'], 'cancelled' => ['Cancelled', 'bg-rose-500']];
    $paid = ['paid' => ['Fully paid', 'bg-emerald-500'], 'partial' => ['Deposit paid', 'bg-amber-500'], 'unpaid' => ['Unpaid', 'bg-rose-500']];
    $paidTotal = array_sum($service['payments']);
    $pill = ['open' => 'bg-amber-50 text-amber-700', 'done' => 'bg-emerald-50 text-emerald-700', 'cancelled' => 'bg-rose-50 text-rose-700'];
@endphp

<section id="service-analytics" class="space-y-4 scroll-mt-24" aria-labelledby="service-heading" data-service-analytics="{{ $service['key'] }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <span class="w-10 h-10 rounded-xl bg-navy-700 text-white flex items-center justify-center shrink-0"><i data-lucide="{{ $service['icon'] }}" class="w-5 h-5"></i></span>
            <div class="min-w-0">
                <h2 id="service-heading" class="font-heading text-lg font-bold text-slate-900">{{ $service['label'] }}</h2>
                <p class="text-xs text-slate-500">{{ $service['about'] }} &middot; {{ $range->label() }}</p>
            </div>
        </div>
        <a href="{{ route('admin.dashboard', request()->only('range', 'from', 'to')) }}" class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
            <i data-lucide="x" class="w-3.5 h-3.5"></i> Close
        </a>
    </div>

    <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @foreach ([
            ['Total revenue', $money($service['revenue']), 'Received from clients'.$inRange, true],
            ['Still to collect', $money($service['outstanding']), 'On '.$units.' opened'.($range->isAllTime() ? ' to date' : $inRange), true],
            [Str::ucfirst($units), number_format($service['files']), 'Opened'.($range->isAllTime() ? ' to date' : $inRange), false],
            ['Completed', number_format($service['states']['done']), $service['files'] > 0 ? round($service['states']['done'] / $service['files'] * 100).'% of the '.$units.' opened' : 'No '.$units.($range->isAllTime() ? ' yet' : $inRange), false],
        ] as [$label, $figure, $note, $isMoney])
            <div class="{{ $card }} p-5 min-w-0">
                <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                <dd class="{{ $isMoney ? 'money-blur ' : '' }}mt-2 text-2xl leading-tight font-bold text-slate-900 tracking-tight tabular-nums break-words">{{ $figure }}</dd>
                <dd class="mt-1.5 text-xs text-slate-500">{{ $note }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-8 {{ $card }} p-5 flex flex-col overflow-x-clip" x-data="{ mode: @js($start ?? 'PHP') }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="{{ $title }}">Over time</h3>
                    <p class="{{ $sub }}">{{ $service['trend_label'] }}</p>
                </div>
                @if ($start)
                    <div class="inline-flex p-0.5 bg-white border border-slate-200 rounded-lg" role="group" aria-label="Chart figure">
                        @foreach ($metrics as $metric => $metricLabel)
                            <button type="button" @click="mode = '{{ $metric }}'" :aria-pressed="(mode === '{{ $metric }}').toString()"
                                    :class="mode === '{{ $metric }}' ? 'bg-navy-700 text-white' : 'text-slate-500 hover:text-slate-800'"
                                    class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors cursor-pointer">{{ $metricLabel }}</button>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($start)
                @foreach ($metrics as $metric => $metricLabel)
                    <div class="mt-5 flex gap-3" x-show="mode === '{{ $metric }}'" @if ($metric !== $start) style="display: none" @endif>
                        <div class="{{ $metric !== 'files' ? 'money-blur ' : '' }}w-12 h-60 flex flex-col justify-between text-right text-[11px] text-slate-400 tabular-nums -mt-1.5" aria-hidden="true">
                            @foreach ([1, 0.5, 0] as $fraction)<span>{{ $axis($metric, $max[$metric] * $fraction) }}</span>@endforeach
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="h-60 flex items-end gap-1.5 sm:gap-3 relative border-b border-slate-200">
                                <div class="absolute inset-x-0 top-0 border-t border-dashed border-slate-100" aria-hidden="true"></div>
                                <div class="absolute inset-x-0 top-1/2 border-t border-dashed border-slate-100" aria-hidden="true"></div>
                                @foreach ($trend as $bucket)
                                    <div class="flex-1 min-w-0 h-full flex flex-col justify-end items-center group relative">
                                        {{-- Edge bars anchor their tooltip inward so it never runs off the card. --}}
                                        <div class="absolute -top-2 {{ $loop->index < count($trend) / 3 ? 'left-0' : ($loop->index >= count($trend) * 2 / 3 ? 'right-0' : '') }} opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none bg-slate-900 text-white text-xs font-semibold px-2.5 py-1.5 rounded-lg shadow-lg whitespace-nowrap z-20 tabular-nums">{{ $bucket['label'] }}: <span class="{{ $metric !== 'files' ? 'money-blur' : '' }}">{{ $value($metric, $bucket[$metric]) }}</span></div>
                                        <div class="w-full max-w-[56px] rounded-t-md bg-navy-700 group-hover:bg-navy-600 transition-colors" role="img" aria-label="{{ $bucket['label'] }}: {{ $value($metric, $bucket[$metric]) }}"
                                             style="height: {{ $bucket[$metric] > 0 ? max(2, round($bucket[$metric] / $max[$metric] * 100, 1)) : 0 }}%"></div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="flex gap-1.5 sm:gap-3 mt-2">
                                @foreach ($trend as $bucket)
                                    <span class="flex-1 min-w-0 text-center text-[11px] text-slate-400 whitespace-nowrap overflow-visible">{{ $loop->index % $labelEvery === 0 ? $bucket['label'] : '' }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="mt-5 h-60 flex flex-col items-center justify-center text-center gap-2 rounded-xl bg-slate-50 border border-dashed border-slate-200">
                    <i data-lucide="bar-chart-3" class="w-7 h-7 text-slate-300"></i>
                    <p class="text-sm font-semibold text-slate-500">Nothing {{ $range->isAllTime() ? 'in the last six months' : 'in this period' }}</p>
                    <p class="text-xs text-slate-400">The chart fills in as {{ $units }} and payments come through.</p>
                </div>
            @endif
        </div>

        <div class="lg:col-span-4 {{ $card }} p-5 flex flex-col gap-5">
            <div>
                <h3 class="{{ $title }}">Where they stand</h3>
                <p class="{{ $sub }}">{{ Str::ucfirst($units) }} opened{{ $range->isAllTime() ? ' to date' : $inRange }}</p>
            </div>
            @foreach ([[$states, $service['states'], $service['files']], [$paid, $service['payments'], $paidTotal]] as [$groups, $counts, $total])
                <div class="space-y-3.5 {{ $loop->last ? 'pt-5 border-t border-slate-100' : '' }}">
                    @if ($loop->last)<p class="text-xs font-semibold text-slate-600">Payments</p>@endif
                    @foreach ($groups as $group => [$label, $bar])
                        <div>
                            <div class="flex items-center text-xs mb-1.5">
                                <span class="font-medium text-slate-600">{{ $label }}</span>
                                <span class="ml-auto font-bold text-slate-900 tabular-nums">{{ number_format($counts[$group]) }}</span>
                            </div>
                            <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full {{ $bar }}" style="width: {{ $total > 0 ? $counts[$group] / $total * 100 : 0 }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <div class="lg:col-span-5 {{ $card }} overflow-hidden">
            <div class="p-5 pb-4">
                <h3 class="{{ $title }}">What it came from</h3>
                <p class="{{ $sub }}">Revenue received and {{ $units }} opened{{ $inRange }}</p>
            </div>
            @if ($service['breakdown'] !== [])
                <table class="w-full text-left text-sm">
                    <thead><tr class="bg-slate-50 border-y border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        <th scope="col" class="px-5 py-2.5">Service</th><th scope="col" class="px-3 py-2.5 text-right">{{ Str::ucfirst($units) }}</th><th scope="col" class="px-5 py-2.5 text-right">Revenue</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($service['breakdown'] as $group)
                            <tr><td class="px-5 py-3 text-slate-700">{{ $group['label'] }}</td><td class="px-3 py-3 text-right tabular-nums text-slate-600">{{ number_format($group['files']) }}</td><td class="px-5 py-3 text-right font-semibold tabular-nums text-slate-900"><span class="money-blur">{{ $money($group['revenue']) }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="px-5 pb-8 pt-4 text-sm text-slate-400 text-center">No {{ $units }}{{ $range->isAllTime() ? ' yet' : $inRange }}.</p>
            @endif
        </div>

        <div class="lg:col-span-7 {{ $card }} overflow-hidden">
            <div class="p-5 pb-4">
                <h3 class="{{ $title }}">Latest {{ $units }}</h3>
                <p class="{{ $sub }}">{{ count($service['recent']) }} of {{ number_format($service['files']) }}{{ $inRange }}</p>
            </div>
            @if ($service['recent'] !== [])
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="bg-slate-50 border-y border-slate-200 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            <th scope="col" class="px-5 py-2.5">Client</th><th scope="col" class="px-3 py-2.5">Opened</th><th scope="col" class="px-3 py-2.5">Status</th><th scope="col" class="px-5 py-2.5 text-right">Paid</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($service['recent'] as $file)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3"><a href="{{ $file['url'] }}" class="font-semibold text-slate-900 hover:text-navy-700 hover:underline">{{ $file['client'] ?: 'No name' }}</a><span class="block text-[11px] text-slate-500"><span class="font-mono">{{ $file['reference'] }}</span> &middot; {{ $file['kind'] }}</span></td>
                                    <td class="px-3 py-3 text-slate-600 whitespace-nowrap">{{ $file['opened']->format('M j, Y') }}</td>
                                    <td class="px-3 py-3"><span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap {{ $pill[$file['state']] }}">{{ $states[$file['state']][0] }}</span></td>
                                    <td class="px-5 py-3 text-right font-semibold tabular-nums text-slate-900 whitespace-nowrap"><span class="money-blur">{{ $money(array_filter($file['paid'])) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="px-5 pb-8 pt-4 text-sm text-slate-400 text-center">No {{ $units }}{{ $range->isAllTime() ? ' yet' : $inRange }}.</p>
            @endif
        </div>
    </div>
</section>
