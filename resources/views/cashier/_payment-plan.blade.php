{{--
    How the client pays, the same on every cashier screen: Full payment, Downpayment (part now, the rest later)
    or Terms (equal payments a set number of days apart, with the schedule below).
    Needs: $file (a model with HasPaymentPlan), $action (where the form posts), $canSet, $currency (e.g. '₱').
--}}
@php
    $schedule = $file->paymentSchedule();
    $plan = old('payment_type', $file->paymentPlan());
    $planBalance = $file->paymentPlanBalance();
@endphp
<div class="rounded-lg border border-slate-200 p-4 space-y-3" id="terms" x-data="{ mode: @js($plan) }">
    @if ($canSet)
        <form method="POST" action="{{ $action }}" class="space-y-3">
            @csrf
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="payment_type" class="text-xs font-semibold uppercase tracking-wide text-slate-500 block mb-1.5">Payment type</label>
                    <select id="payment_type" name="payment_type" x-model="mode" class="rounded-lg border-slate-300 text-sm focus:border-navy-500 focus:ring-navy-500">
                        @foreach ($file::PAYMENT_PLANS as $value => $label)
                            <option value="{{ $value }}" @selected($plan === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="mode === 'terms'" x-cloak>
                    <label for="terms_payments" class="text-xs font-semibold uppercase tracking-wide text-slate-500 block mb-1.5">Number of payments</label>
                    <select id="terms_payments" name="terms_payments" class="rounded-lg border-slate-300 text-sm focus:border-navy-500 focus:ring-navy-500">
                        @foreach (range(2, 12) as $n)
                            <option value="{{ $n }}" @selected((int) old('terms_payments', $file->suggestedTermsPayments()) === $n)>{{ $n }} payments</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="mode === 'terms'" x-cloak>
                    <label for="terms_days" class="text-xs font-semibold uppercase tracking-wide text-slate-500 block mb-1.5">Days between payments</label>
                    <input type="number" id="terms_days" name="terms_days" min="1" max="365" value="{{ old('terms_days', $file->terms_days ?: 30) }}" :required="mode === 'terms'"
                           class="w-28 rounded-lg border-slate-300 text-sm tabular-nums focus:border-navy-500 focus:ring-navy-500">
                </div>
                <button type="submit" class="px-4 py-2.5 rounded-lg bg-navy-700 text-white text-sm font-semibold hover:bg-navy-800">Save payment type</button>
            </div>
            <p x-show="mode === 'full'" class="text-sm text-slate-600">The client pays the whole balance, {{ $currency }}{{ number_format($planBalance, 2) }}, in one go.</p>
            <p x-show="mode === 'downpayment'" x-cloak class="text-sm text-slate-600">The client pays part now (any amount) and the balance later. Enter what was received below.</p>
            <p x-show="mode === 'terms'" x-cloak class="text-sm text-slate-600">The total is split into equal payments: the first due today, the rest that many days apart, the last marked as the final payment.</p>
        </form>
    @else
        <p class="text-sm text-slate-600"><span class="font-semibold text-slate-900">Payment type:</span> {{ $file->paymentPlanLabel() }}</p>
    @endif

    @if ($file->hasTerms())
        <p class="text-sm text-slate-600">
            {{ $file->terms_payments }} payments, {{ $file->terms_days }} {{ \Illuminate\Support\Str::plural('day', (int) $file->terms_days) }} apart, from {{ $file->terms_start->format('M j, Y') }}@if ($file->termsSetBy) · set by {{ $file->termsSetBy->name }}@endif
        </p>
        @if ($file->overdueInstallments() > 0)
            <p class="rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-800">
                {{ $file->overdueInstallments() }} scheduled {{ \Illuminate\Support\Str::plural('payment', $file->overdueInstallments()) }} past due.
            </p>
        @endif
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500 border-b border-slate-200">
                        <th class="py-2 pr-3">Payment</th><th class="py-2 pr-3">Due</th><th class="py-2 pr-3 text-right">Amount</th><th class="py-2 pr-3 text-right">Paid</th><th class="py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($schedule as $row)
                        <tr>
                            <td class="py-2 pr-3 font-semibold text-slate-900">{{ $row['label'] }}</td>
                            <td class="py-2 pr-3 text-slate-600">{{ $row['due']->format('M j, Y') }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ $currency }}{{ number_format($row['amount'], 2) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ $currency }}{{ number_format($row['paid'], 2) }}</td>
                            <td class="py-2">
                                <span class="px-2 py-0.5 rounded-md text-xs font-semibold border
                                    {{ match ($row['status']) {
                                        'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'overdue' => 'bg-rose-50 text-rose-700 border-rose-200',
                                        'partial' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        default => 'bg-slate-100 text-slate-600 border-slate-200',
                                    } }}">{{ ucfirst($row['status']) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($next = $file->nextInstallment())
        <p class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-sm text-slate-700">
            Next due: <strong>{{ $next['label'] }}</strong>, {{ $currency }}{{ number_format($next['amount'] - $next['paid'], 2) }}
            by {{ $next['due']->format('M j, Y') }}{{ $next['status'] === 'overdue' ? ' (overdue)' : '' }}.
        </p>
    @endif
</div>
