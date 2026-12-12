@extends('layouts.admin')

@section('title', 'Agent Commissions - AMEGA Admin')
@section('page_title', 'Agent Commissions')

@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $transactions */
    $peso = fn (float $amount): string => '₱'.number_format($amount, 2);
    $control = 'px-3.5 py-2 rounded-xl bg-gray-50 border border-gray-200 text-xs font-bold text-dark focus:outline-none focus:ring-2 focus:ring-primary';
    $filtered = collect(['desk', 'agent', 'search', 'range', 'from', 'to'])->contains(fn ($key) => request()->filled($key));
    $with = fn (array $change) => route('admin.commissions.transactions', array_filter(array_merge(request()->except('page'), $change), fn ($value) => $value !== null && $value !== ''));
@endphp

@section('content')
<div class="space-y-6">
    @include('admin.commissions._tabs')

    {{-- Admin eyes only. --}}
    <div class="bg-white rounded-3xl p-6 border border-gray-200 shadow-card space-y-5">
        <div>
            <h2 class="font-heading text-xl font-bold text-dark">Add agent commissions</h2>
            <p class="text-xs text-dark/50">Every approved transaction, whoever approved it. The commission goes to the agent who sent the file. Only admins can see this page.</p>
        </div>

        {{-- By service --}}
        <div class="flex flex-wrap gap-2" role="group" aria-label="Service">
            @foreach (['' => 'All services'] + $desks as $key => $text)
                @php $current = $desk === $key; @endphp
                <a href="{{ $with(['desk' => $key]) }}" @if ($current) aria-current="true" @endif
                   class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-bold {{ $current ? 'bg-navy-50 border-navy-600 text-navy-700' : 'bg-white border-gray-200 text-dark/70 hover:bg-gray-50' }}">
                    {{ $text }} <span class="tabular-nums text-dark/45">{{ $key === '' ? $deskCounts->sum() : ($deskCounts[$key] ?? 0) }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('admin.commissions.transactions') }}" class="flex flex-wrap items-center gap-2.5">
            <input type="hidden" name="desk" value="{{ $desk }}">
            <select name="status" onchange="this.form.submit()" class="{{ $control }}" aria-label="Commission">
                @foreach ($statuses as $key => $text)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $text }}</option>
                @endforeach
            </select>
            <select name="agent" onchange="this.form.submit()" class="{{ $control }}" aria-label="Agent">
                <option value="">All agents</option>
                @foreach ($agents as $id => $name)
                    <option value="{{ $id }}" @selected((string) request('agent') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
            <div class="relative">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Reference or client" aria-label="Search by reference or client"
                       class="w-48 pl-9 pr-4 py-2 rounded-xl bg-gray-50 border border-gray-200 text-xs focus:outline-none focus:ring-2 focus:ring-primary">
                <i data-lucide="search" class="w-4 h-4 text-dark/40 absolute left-3 top-2.5"></i>
            </div>
            <x-date-range label="Approved" inputClass="py-2 px-3 rounded-xl bg-gray-50 border border-gray-200 text-xs text-dark focus:outline-none focus:ring-2 focus:ring-primary" buttonClass="py-2 px-3 rounded-xl bg-navy text-white text-xs font-bold hover:bg-primary" />
            @if ($filtered)
                <a href="{{ route('admin.commissions.transactions', ['status' => $status]) }}" class="text-xs font-bold text-dark/60 hover:text-dark">Clear</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-gray-200 text-dark font-extrabold uppercase tracking-wider">
                        <th class="pb-3 px-3">Approved</th>
                        <th class="pb-3 px-3">Service</th>
                        <th class="pb-3 px-3">Client</th>
                        <th class="pb-3 px-3">Agent</th>
                        <th class="pb-3 px-3 text-right">Amount</th>
                        <th class="pb-3 px-3 text-right">Commission</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($transactions as $row)
                        @php
                            $key = $row['desk'].'-'.$row['kind'].'-'.$row['id'];
                            $failed = old('row') === $key && $errors->has('commission');
                            $agentName = $agents[$row['agent_id']] ?? ($row['agent_id'] ? 'Removed staff' : null);
                        @endphp
                        <tr x-data="{ open: {{ $failed ? 'true' : 'false' }}, sending: false }" class="align-top" data-transaction="{{ $key }}">
                            <td class="py-3 px-3 whitespace-nowrap text-dark/60">
                                {{ $row['approved_at']?->format('M j, Y') ?? '—' }}
                                @if ($row['approver']) <span class="block text-[11px] text-dark/45">by {{ $row['approver'] }}</span> @endif
                            </td>
                            <td class="py-3 px-3">
                                @if ($row['url'])
                                    <a href="{{ $row['url'] }}" class="font-mono font-semibold text-primary hover:underline">{{ $row['reference'] }}</a>
                                @else
                                    <span class="font-mono font-semibold text-dark">{{ $row['reference'] }}</span>
                                @endif
                                <span class="block text-[11px] text-dark/50">{{ $desks[$row['desk']] }}{{ str_starts_with($row['service'], $desks[$row['desk']]) ? mb_substr($row['service'], mb_strlen($desks[$row['desk']])) : ' · '.$row['service'] }}</span>
                                @if ($row['cancelled']) <span class="inline-block mt-1 px-2 py-0.5 rounded-full border border-rose-200 bg-rose-50 text-rose-700 text-[10px] font-bold">Cancelled</span> @endif
                            </td>
                            <td class="py-3 px-3 text-dark/80">{{ $row['client'] ?: '—' }}</td>
                            <td class="py-3 px-3 font-bold text-dark">{{ $agentName ?? 'No agent recorded' }}</td>
                            <td class="py-3 px-3 text-right tabular-nums whitespace-nowrap text-dark/70">{{ $row['total'] ?? '—' }}</td>
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <div x-show="! open" @if ($failed) style="display: none" @endif class="inline-flex items-center gap-2.5">
                                    @if ($row['commission'] !== null)
                                        <span class="font-bold text-dark tabular-nums">{{ $peso($row['commission']) }}</span>
                                        <button type="button" @click="open = true; $nextTick(() => $refs.amount.focus())" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-dark/70 hover:bg-gray-50 text-xs font-bold">Edit</button>
                                    @else
                                        <button type="button" @click="open = true; $nextTick(() => $refs.amount.focus())" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-navy-700 hover:bg-navy-800 text-white text-xs font-bold">
                                            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add commission
                                        </button>
                                    @endif
                                </div>
                                <form x-show="open" @if (! $failed) style="display: none" @endif method="POST" action="{{ route('admin.commissions.store', [$row['desk'], $row['kind'], $row['id']]) }}"
                                      @submit="sending = true" @keydown.escape="open = false">
                                    @csrf
                                    <input type="hidden" name="row" value="{{ $key }}">
                                    <div class="flex items-center justify-end gap-2">
                                        <label for="commission-{{ $key }}" class="text-dark/60">₱<span class="sr-only"> commission for {{ $agentName ?? 'the agent' }} on {{ $row['reference'] }}</span></label>
                                        <input id="commission-{{ $key }}" x-ref="amount" type="number" name="commission" required min="0" max="99999999.99" step="0.01" placeholder="0.00"
                                               value="{{ $failed ? old('commission') : ($row['commission'] ?? '') }}"
                                               class="w-28 px-3 py-1.5 rounded-lg bg-white border border-gray-300 text-xs text-right tabular-nums focus:outline-none focus:ring-2 focus:ring-primary">
                                        <button type="submit" :disabled="sending" class="px-3 py-1.5 rounded-lg bg-navy-700 hover:bg-navy-800 text-white text-xs font-bold disabled:opacity-60">Save</button>
                                        <button type="button" @click="open = false" class="px-2 py-1.5 text-xs font-bold text-dark/60 hover:text-dark">Cancel</button>
                                    </div>
                                    @if ($failed) <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $errors->first('commission') }}</p> @endif
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-dark/40 font-medium">
                                {{ $filtered ? 'No transactions match these filters.' : ($status === 'without' ? 'Every approved transaction has a commission.' : 'No approved transactions yet.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $transactions->links() }}</div>
    </div>
</div>
@endsection
