{{--
    Print the Acknowledgment of Documents for the client to sign: what is ticked on this step right now
    (saved or not). Expects $service, $client and $ackCase (the case on screen, or null).
--}}
<div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5">
    <p class="text-[11px] text-dark/60">Print what the client handed over, for them to check and sign.</p>
    <button type="button" onclick="printImmigrationAcknowledgement(this)"
            data-url="{{ route('admin.client-sheets.acknowledgement', $client->exists ? $client->id : null) }}"
            data-service="{{ $service['key'] }}" data-case="{{ $ackCase?->exists ? $ackCase->getKey() : '' }}"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-[11px] font-bold text-primary hover:border-primary">
        <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print acknowledgment
    </button>
</div>
