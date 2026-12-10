{{--
    Add Costing Details: the file's fees as simple lines (description on the left, amount on the right, a note under
    it), laid out like the file's Payment card, plus as many lines as the approver adds. Closed, nothing is sent and
    the fees stay as the agent saved them; open, the lines are saved with the approval and their sum becomes the total.

    Expects $costing: rows (Costing::rows), currency, paid, group (headcount of a group E-Visa, else null), signed
    (agreement signed), payout (the Visa Fee line is paid to the embassy).
    Optional $formId: the Approve form's id, when this sits outside it (the preview's Payment card); its fields then
    belong to that form. Optional $card: true in the Payment card, which then shows the lines read-only until
    Add Costing Details is pressed.
--}}
@php
    $uid = 0;
    $startRows = collect($costing['rows'])->map(function (array $row) use (&$uid) {
        return $row + ['uid' => ++$uid];
    })->values();
    $formAttr = ! empty($formId) ? 'form="'.e($formId).'"' : '';
    $card = $card ?? false;
@endphp
<div class="{{ $card ? '' : 'basis-full w-full' }}" data-costing x-data="{
        open: false,
        start: @js($startRows),
        rows: [],
        next: {{ $uid + 1 }},
        paid: {{ (float) $costing['paid'] }},
        signed: @js((bool) $costing['signed']),
        payout: @js((bool) ($costing['payout'] ?? false)),
        currency: @js($costing['currency']),
        init() { this.reset() },
        reset() { this.rows = this.start.map(row => ({ ...row, amount: Number(row.amount).toFixed(2), note: row.remarks !== '', parts: (row.parts || []).map(part => ({ ...part, amount: Number(part.amount).toFixed(2) })) })) },
        add() { this.rows.push({ uid: this.next++, id: null, fee_key: null, description: '', amount: '', remarks: '', note: false, parts: [] }); this.$nextTick(() => this.$refs.lines.querySelector('[data-row]:last-child input[data-description]')?.focus()) },
        // The Service Fee's breakdown: its parts set its amount. The first part starts with the whole fee, to be split.
        breakdown(row) { row.parts.push({ description: '', amount: row.parts.length ? '' : row.amount }); this.partsChanged(row) },
        dropPart(row, p) { row.parts.splice(p, 1); this.partsChanged(row) },
        partsChanged(row) { if (row.parts.length) row.amount = row.parts.reduce((total, part) => total + (parseFloat(part.amount) || 0), 0).toFixed(2) },
        remove(index) { this.rows.splice(index, 1) },
        sum(rows) { return rows.reduce((total, row) => total + (parseFloat(row.amount) || 0), 0) },
        get total() { return this.sum(this.rows) },
        get before() { return this.sum(this.start) },
        get balance() { return Math.max(0, this.total - this.paid) },
        get amountsChanged() {
            const key = row => row.id ? 'id:' + row.id : (row.fee_key ? 'fee:' + row.fee_key : 'new:' + row.uid);
            const value = row => Math.round(parseFloat(row.amount) * 100) + '|' + (row.parts || []).map(part => Math.round((parseFloat(part.amount) || 0) * 100)).join(',');
            const map = rows => Object.fromEntries(rows.filter(row => Math.round((parseFloat(row.amount) || 0) * 100) !== 0).map(row => [key(row), value(row)]));
            const a = map(this.start), b = map(this.rows);
            return Object.keys({ ...a, ...b }).some(k => a[k] !== b[k]);
        },
        money(amount) { return this.currency + ' ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
     }">
    <input type="hidden" name="costing_open" :value="open ? 1 : 0" {!! $formAttr !!}>

    {{-- The Payment card, read-only until Add Costing Details is pressed. --}}
    @if ($card)
        <dl x-show="! open" class="space-y-2 text-xs">
            <template x-for="row in start" :key="row.uid">
                <div x-show="Number(row.amount) > 0 || row.fee_key === 'service_fee'" class="flex justify-between gap-3">
                    <dt class="text-dark/60"><span x-text="row.description"></span><span x-show="row.remarks" class="block text-[11px] text-dark/40" x-text="row.remarks"></span>
                        <template x-for="part in (row.parts || [])"><span class="block pl-3 text-[11px] text-dark/50">&ndash; <span x-text="part.description"></span> <span x-text="money(part.amount)"></span></span></template></dt>
                    <dd class="font-semibold text-dark whitespace-nowrap" x-text="money(row.amount)"></dd>
                </div>
            </template>
            <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="font-bold text-dark">Total</dt><dd class="font-bold text-dark" x-text="money(before)"></dd></div>
            <div class="flex justify-between"><dt class="text-dark/60">Paid</dt><dd class="font-semibold text-emerald-700" x-text="money(paid)"></dd></div>
            <div class="flex justify-between"><dt class="text-dark/60">Balance</dt><dd class="font-semibold" :class="before - paid > 0 ? 'text-rose-600' : 'text-emerald-700'" x-text="money(Math.max(0, before - paid))"></dd></div>
        </dl>
    @endif

    <button type="button" x-show="! open" @click="open = true"
            class="{{ $card ? 'mt-4 ' : '' }}inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-navy-200 bg-white text-sm font-semibold text-navy-700 hover:bg-navy-50">
        <i data-lucide="plus" class="w-4 h-4"></i> Add Costing Details
    </button>

    {{-- The same lines, editable: description left, amount right, an optional note under each. --}}
    <div x-show="open" style="display: none" class="{{ $card ? '' : 'rounded-xl border border-slate-200 bg-white p-5 max-w-md' }} text-xs">
        <div class="flex items-baseline justify-between gap-2 mb-3">
            <p class="font-bold text-dark text-sm">Costing details</p>
            <button type="button" @click="reset(); open = false" class="text-[11px] font-semibold text-slate-500 hover:text-rose-600">Cancel</button>
        </div>
        @if ($costing['group'])
            <p class="-mt-2 mb-3 text-[11px] text-dark/50">Amounts are for the whole group of {{ $costing['group'] }}.</p>
        @endif

        <div class="flex justify-end pr-8 -mb-1 text-[10px] font-semibold uppercase tracking-wider text-dark/50"><span class="w-24 text-right" x-text="'Amount (' + currency + ')'"></span></div>
        <div class="space-y-2.5" x-ref="lines">
            <template x-for="(row, index) in rows" :key="row.uid">
                <div data-row>
                    <input type="hidden" :name="`costing[${index}][id]`" :value="row.id ?? ''" :disabled="! open" {!! $formAttr !!}>
                    <input type="hidden" :name="`costing[${index}][fee_key]`" :value="row.fee_key ?? ''" :disabled="! open" {!! $formAttr !!}>
                    <div class="flex items-center gap-1.5">
                        <input type="text" data-description :name="`costing[${index}][description]`" x-model="row.description" :disabled="! open" required maxlength="150"
                               placeholder="e.g. Courier fee" aria-label="Description" {!! $formAttr !!}
                               class="flex-1 min-w-0 h-8 px-2 rounded-md border border-slate-200 bg-white text-xs font-semibold text-dark placeholder:text-slate-400 placeholder:font-normal focus:border-navy-600 focus:ring-1 focus:ring-navy-600">
                        <input type="number" :name="`costing[${index}][amount]`" x-model="row.amount" :disabled="! open" :readonly="row.parts.length > 0" required min="0" step="0.01"
                               placeholder="0.00" :aria-label="'Amount in ' + currency" {!! $formAttr !!} :title="row.parts.length ? 'The sum of the breakdown below' : ''"
                               :class="row.parts.length && 'bg-slate-50 text-navy-700'"
                               class="w-24 shrink-0 h-8 px-2 rounded-md border border-slate-200 text-right text-xs font-semibold text-dark tabular-nums focus:border-navy-600 focus:ring-1 focus:ring-navy-600">
                        <button type="button" x-show="! row.fee_key" @click="remove(index)" title="Remove this line" aria-label="Remove this line"
                                class="w-6 h-6 shrink-0 inline-flex items-center justify-center rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                            <span class="text-base leading-none" aria-hidden="true">&times;</span>
                        </button>
                        <span x-show="row.fee_key" class="w-6 shrink-0"></span>
                    </div>
                    {{-- The Service Fee's breakdown: each part a name and an amount; together they make the fee. --}}
                    <div x-show="row.parts.length" class="mt-1.5 ml-3 pl-2 border-l-2 border-navy-100 space-y-1.5">
                        <template x-for="(part, p) in row.parts" :key="p">
                            <div class="flex items-center gap-1.5">
                                <input type="text" :name="`costing[${index}][parts][${p}][description]`" x-model="part.description" :disabled="! open" required maxlength="150"
                                       placeholder="e.g. Processing" aria-label="Part of the Service Fee" {!! $formAttr !!}
                                       class="flex-1 min-w-0 h-7 px-2 rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-dark placeholder:text-slate-400 placeholder:font-normal focus:border-navy-600 focus:ring-1 focus:ring-navy-600">
                                <input type="number" :name="`costing[${index}][parts][${p}][amount]`" x-model="part.amount" @input="partsChanged(row)" :disabled="! open" required min="0" step="0.01"
                                       placeholder="0.00" aria-label="Amount of this part" {!! $formAttr !!}
                                       class="w-24 shrink-0 h-7 px-2 rounded-md border border-slate-200 text-right text-[11px] font-semibold text-dark tabular-nums focus:border-navy-600 focus:ring-1 focus:ring-navy-600">
                                <button type="button" @click="dropPart(row, p)" title="Remove this part" aria-label="Remove this part"
                                        class="w-6 h-6 shrink-0 inline-flex items-center justify-center rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                                    <span class="text-base leading-none" aria-hidden="true">&times;</span>
                                </button>
                            </div>
                        </template>
                        <button type="button" @click="breakdown(row)" :disabled="row.parts.length >= {{ \App\Support\Costing::MAX_PARTS }}"
                                class="text-[11px] font-semibold text-navy-700 hover:text-navy-900 disabled:opacity-50">+ Add part</button>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" x-show="! row.note" @click="row.note = true" class="mt-0.5 text-[11px] font-semibold text-slate-500 hover:text-navy-700">+ Note</button>
                        <button type="button" x-show="row.fee_key === 'service_fee' && ! row.parts.length" @click="breakdown(row)" class="mt-0.5 text-[11px] font-semibold text-navy-700 hover:text-navy-900">+ Breakdown</button>
                    </div>
                    <input x-show="row.note" type="text" :name="`costing[${index}][remarks]`" x-model="row.remarks" :disabled="! open" maxlength="500"
                           placeholder="What the fee covers (prints on the agreement)" aria-label="Note" {!! $formAttr !!}
                           class="mt-1 w-full h-7 px-2 rounded-md border border-slate-200 bg-white text-[11px] text-dark/80 placeholder:text-slate-400 focus:border-navy-600 focus:ring-1 focus:ring-navy-600">
                    <p x-show="payout && row.fee_key === 'visa_fee'" class="mt-0.5 text-[11px] text-navy-700">AMEGA pays this amount to the embassy.</p>
                </div>
            </template>
        </div>

        <button type="button" @click="add()" :disabled="rows.length >= {{ \App\Support\Costing::MAX_LINES }}"
                class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-navy-700 hover:text-navy-900 disabled:opacity-50">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add line
        </button>

        <dl class="mt-3 pt-3 border-t border-gray-100 space-y-2">
            <div class="flex justify-between"><dt class="font-bold text-dark">Total</dt><dd class="font-bold text-dark tabular-nums" x-text="money(total)"></dd></div>
            <div x-show="Math.round(total * 100) !== Math.round(before * 100)" class="flex justify-between text-[11px] text-dark/40"><dt>Was</dt><dd class="tabular-nums" x-text="money(before)"></dd></div>
            <div class="flex justify-between"><dt class="text-dark/60">Paid</dt><dd class="font-semibold text-emerald-700 tabular-nums" x-text="money(paid)"></dd></div>
            <div class="flex justify-between"><dt class="text-dark/60">Balance</dt><dd class="font-semibold tabular-nums" :class="balance > 0 ? 'text-rose-600' : 'text-emerald-700'" x-text="money(balance)"></dd></div>
        </dl>

        <p x-show="total + 0.005 < paid" class="mt-3 text-[11px] font-semibold text-rose-700">The total cannot be less than what the client has already paid.</p>
        <p x-show="signed && amountsChanged" class="mt-3 text-[11px] font-semibold text-amber-800">The client signed already: approving clears the signature, and the agent prints the new agreement for the client to sign again.</p>
        <p class="mt-3 text-[11px] text-dark/50">Saved when you approve the file.</p>
    </div>
</div>
