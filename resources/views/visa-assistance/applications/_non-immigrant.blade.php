@php
    /**
     * Non-Immigrant files only. Requests for more documents belong to drafting and
     * the embassy stages (open ones block the end of drafting). Insurance and
     * e-Travel are step 8: offered once the file is released, and they never hold it.
     */
    $field = 'w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-primary';
    $label = 'block text-[10px] font-bold uppercase tracking-wider text-dark/50 mb-1';
    $button = 'inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-primary text-white font-bold text-xs rounded-xl hover:bg-primary-light transition-all';
    $secondary = 'inline-flex items-center justify-center gap-2 px-3 py-1.5 bg-white border border-gray-200 text-dark/70 font-bold text-[11px] rounded-xl hover:border-gray-300 transition-all';
    $showRequests = in_array($application->status, ['drafting', 'lodged', 'result'], true);
    $showAddons = in_array($application->status, ['result', 'released'], true);
    $requests = $application->additional_requests ?? [];
    // The files uploaded for each request, by its place in the list.
    $requestFiles = $application->documents->filter(fn ($document) => str_starts_with((string) $document->checklist_item, 'request:'))
        ->groupBy(fn ($document) => (int) substr($document->checklist_item, 8));
    $locked = $application->isReleasedLocked();
@endphp

@if ($showRequests || $showAddons)
<div class="grid grid-cols-1 gap-5 mb-6">

    @if ($showRequests)
    <!-- Additional documents: what the embassy or portal asked for after the first submission -->
    <div id="additional-documents" class="scroll-mt-32 rounded-2xl bg-white border border-gray-200 shadow-card p-6">
        <h2 class="font-heading text-sm font-extrabold text-dark mb-1">Additional Documents</h2>
        <p class="text-xs text-dark/50 mb-4">Request more documents from the client. Open requests hold the file at {{ $application->stageLabel('drafting') }} until they are received.</p>

        @if ($requests !== [])
            <ul class="divide-y divide-gray-100 rounded-xl border border-gray-100 mb-4">
                @foreach ($requests as $index => $request)
                    @php $files = $requestFiles->get($index, collect()); @endphp
                    <li class="px-4 py-2.5 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-dark">{{ $request['label'] }}@if ($files->isNotEmpty()) <span class="font-normal text-dark/50">({{ $files->count() }} {{ $files->count() === 1 ? 'file' : 'files' }})</span>@endif</p>
                                <p class="text-[11px] text-dark/50">Requested {{ \Illuminate\Support\Carbon::parse($request['requested_at'])->format('M d, Y') }}</p>
                            </div>
                            @if (! empty($request['received_at']))
                                <span class="text-[11px] font-bold text-emerald-700">Received {{ \Illuminate\Support\Carbon::parse($request['received_at'])->format('M d, Y') }}</span>
                            @else
                                <form method="POST" action="{{ route('visa.applications.requests.received', [$application, $index]) }}" class="m-0">
                                    @csrf
                                    <button type="submit" class="{{ $secondary }}" title="The client handed it over on paper, with nothing to upload">Mark received</button>
                                </form>
                            @endif
                        </div>
                        @foreach ($files as $document)
                            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                <i data-lucide="file-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <a href="{{ route('visa.documents.download', [$document, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $document->original_name }}</a>
                                <span class="text-dark/40">{{ $document->created_at?->format('M d, g:i A') }}</span>
                                @include('visa-assistance.applications._remove-document', ['document' => $document, 'locked' => $locked])
                            </div>
                        @endforeach
                        {{-- Upload what the client handed over: one file or every page at once. Uploading marks it received. --}}
                        @unless ($locked)
                            <form method="POST" action="{{ route('visa.documents.store', $application) }}" enctype="multipart/form-data" data-multi-upload class="m-0 flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="hidden" name="document_type" value="other">
                                <input type="hidden" name="request_index" value="{{ $index }}">
                                <label for="request-files-{{ $index }}" class="sr-only">Files for {{ $request['label'] }}</label>
                                <input id="request-files-{{ $index }}" type="file" name="files[]" multiple data-files required accept=".jpg,.jpeg,.png,.webp,.pdf"
                                       class="text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
                                <button type="submit" class="{{ $secondary }}"><i data-lucide="upload" class="w-3.5 h-3.5"></i> {{ $files->isNotEmpty() ? 'Upload more' : 'Upload' }}</button>
                                <p data-upload-status hidden></p>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- A requested document came in (uploaded, or marked received): the client can sign an updated Acknowledgment of Documents. Optional. --}}
        @if ($requestFiles->isNotEmpty() || collect($requests)->contains(fn ($asked) => ! empty($asked['received_at'])))
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-navy-50 border border-navy-100 px-4 py-3">
                <p class="text-[11px] text-navy-900"><span class="font-bold">Additional documents were received.</span> You can reprint the Acknowledgment of Documents for the client to sign again. Optional.</p>
                <a href="{{ route('visa.applications.acknowledgement', $application) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-navy-200 text-navy-700 font-bold text-[11px] hover:bg-navy-100">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Reprint Acknowledgment
                </a>
            </div>
        @endif

        <form method="POST" action="{{ route('visa.applications.requests.store', $application) }}" class="flex flex-col sm:flex-row gap-3 sm:items-end">
            @csrf
            <div class="flex-1">
                <label for="request_label" class="{{ $label }}">Document needed</label>
                <input id="request_label" type="text" name="label" required maxlength="255" placeholder="e.g. Bank certificate with statements" class="{{ $field }}">
                @error('label') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="{{ $button }}">Request</button>
        </form>
    </div>

    @endif

    @if ($showAddons)
    <!-- Step 8: insurance and e-Travel, if the client wants them -->
    <div id="addons" class="scroll-mt-32 rounded-2xl bg-white border border-gray-200 shadow-card p-6">
        <h2 class="font-heading text-sm font-extrabold text-dark mb-1">Insurance &amp; e-Travel</h2>
        <p class="text-xs text-dark/50 mb-4">Only if the client wants them. Nothing here holds the file.</p>

        <form method="POST" action="{{ route('visa.applications.addons', $application) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            @csrf
            <input type="hidden" name="section" value="insurance">
            <div>
                <label for="addon_provider" class="{{ $label }}">Insurance Provider</label>
                <input id="addon_provider" type="text" name="insurance_provider" value="{{ old('insurance_provider', $application->insurance_provider) }}" class="{{ $field }}">
            </div>
            <div>
                <label for="addon_policy" class="{{ $label }}">Policy Number</label>
                <input id="addon_policy" type="text" name="insurance_policy_number" value="{{ old('insurance_policy_number', $application->insurance_policy_number) }}" class="{{ $field }}">
            </div>
            <button type="submit" class="{{ $button }}">Save insurance</button>
        </form>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            @if ($application->insurance_declined)
                <span class="text-[11px] font-bold text-emerald-700">Client declined insurance.</span>
            @elseif ($application->insurance_policy_number)
                <span class="text-[11px] font-bold text-emerald-700">{{ $application->insurance_provider }} &middot; {{ $application->insurance_policy_number }}</span>
            @endif
            <form method="POST" action="{{ route('visa.applications.addons', $application) }}" class="m-0">
                @csrf
                <input type="hidden" name="section" value="insurance">
                <input type="hidden" name="insurance_declined" value="1">
                <button type="submit" class="{{ $secondary }}">Client declined insurance</button>
            </form>
        </div>

        <form method="POST" action="{{ route('visa.applications.addons', $application) }}" class="mt-5 pt-5 border-t border-gray-100 flex flex-col sm:flex-row gap-3 sm:items-end">
            @csrf
            <input type="hidden" name="section" value="etravel">
            <div class="flex-1">
                <label for="addon_etravel" class="{{ $label }}">e-Travel Reference</label>
                <input id="addon_etravel" type="text" name="etravel_reference" required value="{{ old('etravel_reference', $application->etravel_reference) }}" class="{{ $field }}">
            </div>
            <button type="submit" class="{{ $button }}">Save reference</button>
        </form>
    </div>
    @endif
</div>
@endif
