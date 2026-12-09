{{--
    Add Costing Details, inside an Approve form: the file's fees as lines (description, amount, remarks) the approver can
    change, plus as many lines as they add. Closed, nothing is sent and the fees stay as the agent saved them; open, the
    lines are saved with the approval and their sum becomes the total. Expects $costing:
    rows (Costing::rows), currency, paid, group (headcount of a group E-Visa, else null), signed (agreement signed).
--}}
@php
    $uid = 0;
    $startRows = collect($costing['rows'])->map(function (array $row) use (&$uid) {
        return $row + ['uid' => ++$uid];
    })->values();
@endphp
<div class="basis-full w-full" x-data="{
        open: false,
        start: @js($startRows),
        rows: [],
        next: {{ $uid + 1 }},
        paid: {{ (float) $costing['paid'] }},
        signed: @js((bool) $costing['signed']),
        payout: @js((bool) ($costing['payout'] ?? false)),
        currency: @js($costing['currency']),
        init() { this.reset() },
        reset() { this.rows = this.start.map(row => ({ ...row, amount: Number(row.amount).toFixed(2) })) },
        add() { this.rows.push({ uid: this.next++, id: null, fee_key: null, description: '', amount: '', remarks: '' }); this.$nextTick(() => this.$refs.lines.querySelector('[data-row]:last-child input[data-description]')?.focus()) },
        remove(index) { this.rows.splice(index, 1) },
        sum(rows) { return rows.reduce((total, row) => total + (parseFloat(row.amount) || 0), 0) },
        get total() { return this.sum(this.rows) },
        get before() { return this.sum(this.start) },
        get amountsChanged() {
            const key = (row, i) => row.id ? 'id:' + row.id : (row.fee_key ? 'fee:' + row.fee_key : 'new:' + row.uid);
            const map = rows => Object.fromEntries(rows.filter(row => Math.round((parseFloat(row.amount) || 0) * 100) !== 0).map((row, i) => [key(row, i), Math.round(parseFloat(row.amount) * 100)]));
            const a = map(this.start), b = map(this.rows);
            return Object.keys({ ...a, ...b }).some(k => a[k] !== b[k]);
        },
        money(amount) { return this.currency + ' ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
     }">
    <input type="hidden" name="costing_open" :value="open ? 1 : 0">

    <button type="button" x-show="! open" @click="open = true"
            class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-navy-200 bg-white text-sm font-semibold text-navy-700 hover:bg-navy-50">
        <i data-lucide="plus" class="w-4 h-4"></i> Add Costing Details
    </button>

    <div x-show="open" style="display: none" class="rounded-lg border border-slate-200 bg-white p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-sm font-bold text-slate-900">Costing details</p>
                <p class="text-xs text-slate-500">
                    Change any amount or add lines. The total becomes the sum of the lines when you approve.
                    @if ($costing['group'])
                        Amounts are for the whole group of {{ $costing['group'] }}.
                    @endif
                </p>
            </div>
            <button type="button" @click="reset(); open = false" class="h-8 px-3 rounded-lg border border-slate-300 text-xs font-semibold text-slate-600 hover:bg-slate-50">Cancel costing changes</button>
        </div>

        <div class="hidden sm:grid grid-cols-[minmax(0,1.3fr)_9rem_minmax(0,1.5fr)_2rem] gap-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
            <span>Description</span><span class="text-right">Amount</span><span>Remarks (optional)</span><span></span>
        </div>
        <div class="space-y-2" x-ref="lines">
            <template x-for="(row, index) in rows" :key="row.uid">
                <div data-row class="grid grid-cols-1 sm:grid-cols-[minmax(0,1.3fr)_9rem_minmax(0,1.5fr)_2rem] gap-2 items-start">
                    <input type="hidden" :name="`costing[${index}][id]`" :value="row.id ?? ''" :disabled="! open">
                    <input type="hidden" :name="`costing[${index}][fee_key]`" :value="row.fee_key ?? ''" :disabled="! open">
                    <input type="text" data-description :name="`costing[${index}][description]`" x-model="row.description" :disabled="! open" required maxlength="150"
                           placeholder="e.g. Courier fee" aria-label="Description"
                           class="h-9 w-full rounded-lg border border-slate-300 px-3 text-sm focus:outline-none focus:ring-2 focus:ring-navy-600">
                    <input type="number" :name="`costing[${index}][amount]`" x-model="row.amount" :disabled="! open" required min="0" step="0.01"
                           placeholder="0.00" aria-label="Amount"
                           class="h-9 w-full rounded-lg border border-slate-300 px-3 text-sm text-right tabular-nums focus:outline-none focus:ring-2 focus:ring-navy-600">
                    <input type="text" :name="`costing[${index}][remarks]`" x-model="row.remarks" :disabled="! open" maxlength="500"
                           placeholder="What the fee covers" aria-label="Remarks"
                           class="h-9 w-full rounded-lg border border-slate-300 px-3 text-sm focus:outline-none focus:ring-2 focus:ring-navy-600">
                    <button type="button" x-show="! row.fee_key" @click="remove(index)" title="Remove this line" aria-label="Remove this line"
                            class="h-9 w-8 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                        <span class="text-lg leading-none" aria-hidden="true">&times;</span>
                    </button>
                    <p x-show="payout && row.fee_key === 'visa_fee'" class="sm:col-span-4 -mt-1 text-[11px] font-semibold text-navy-700">AMEGA pays this amount to the embassy for this destination (the visa fee payment). Keep other costs on their own lines.</p>
                </div>
            </template>
        </div>

        <button type="button" @click="add()" :disabled="rows.length >= {{ \App\Support\Costing::MAX_LINES }}"
                class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-dashed border-slate-300 text-xs font-semibold text-slate-600 hover:border-navy-400 hover:text-navy-700 disabled:opacity-50">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add line
        </button>

        <div class="flex flex-wrap items-baseline justify-between gap-2 pt-3 border-t border-slate-200">
            <p class="text-xs text-slate-500">
                Was <span class="font-semibold text-slate-700" x-text="money(before)"></span>
                <template x-if="paid > 0"><span> &middot; the client has paid <span class="font-semibold text-slate-700" x-text="money(paid)"></span></span></template>
            </p>
            <p class="text-sm font-bold text-slate-900">New total <span class="tabular-nums" x-text="money(total)"></span></p>
        </div>
        <p x-show="total + 0.005 < paid" class="text-xs font-semibold text-rose-700">The total cannot be less than what the client has already paid.</p>
        <p x-show="signed && amountsChanged" class="text-xs font-semibold text-amber-800">An amount changed after the client signed: approving clears the signature, and the agent prints the new agreement for the client to sign again.</p>
        <p x-show="signed && ! amountsChanged" class="text-xs text-slate-500">The client has signed. Changing only remarks or descriptions keeps the signature; changing an amount clears it.</p>
    </div>
</div>
