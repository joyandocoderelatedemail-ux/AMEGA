{{--
    What the client has paid on a counter case, beside the fee. Payments are taken at the cashier only, once the
    admin approves the case; the case is filed with the BI (Submitted onwards) after a payment is recorded.
    Expects $prefix (the form key: petition, restamping or overstay) and $model (the transaction).
--}}
<div class="sm:col-span-2 flex items-start gap-2 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-xs text-dark/70">
    <i data-lucide="landmark" class="w-4 h-4 shrink-0 mt-0.5"></i>
    <span>
        @if ($model->exists && (float) $model->amount_paid > 0)
            <span class="font-semibold text-emerald-700">Paid at the cashier: ₱{{ number_format((float) $model->amount_paid, 2) }}</span>
            @if ($model->paymentBalance() !== null)
                of ₱{{ number_format((float) $model->fee, 2) }} &middot; balance ₱{{ number_format($model->paymentBalance(), 2) }}.
            @endif
        @else
            Enter the fee only. Once the admin approves this file, the client pays at the cashier; it can be marked Submitted to the BI after a payment is recorded.
        @endif
    </span>
</div>
