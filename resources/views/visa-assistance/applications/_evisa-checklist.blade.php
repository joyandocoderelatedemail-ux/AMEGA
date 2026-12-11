{{--
    A guided E-Visa's Step 3 documents (config/evisa_countries.php): each uploaded (one file or every page at once) or
    ticked as received on paper; the file moves on once every one is done. Expects $application.
--}}
@php
    $rows = $application->eVisaChecklist();
    $locked = $application->isReleasedLocked();
    $done = collect($rows)->where('done', true)->count();
@endphp
<div class="mb-4 rounded-xl border border-gray-200" data-evisa-checklist>
    <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-bold text-dark">{{ $application->destination_country }} e-visa documents</p>
        <span class="text-[11px] font-bold {{ $done === count($rows) ? 'text-emerald-700' : 'text-amber-700' }}">{{ $done }} of {{ count($rows) }} received</span>
    </div>
    <ul class="divide-y divide-gray-100">
        @foreach ($rows as $row)
            <li class="px-4 py-3 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="flex items-center gap-2 text-xs font-bold {{ $row['done'] ? 'text-emerald-700' : 'text-dark' }}">
                        <i data-lucide="{{ $row['done'] ? 'check-circle-2' : 'circle' }}" class="w-4 h-4 {{ $row['done'] ? 'text-emerald-500' : 'text-amber-500' }}"></i>
                        {{ $row['label'] }}
                        @if ($row['files']->isNotEmpty())
                            <span class="font-normal text-dark/50">({{ $row['files']->count() }} {{ $row['files']->count() === 1 ? 'file' : 'files' }})</span>
                        @elseif ($row['ticked'])
                            <span class="font-normal text-dark/50">(received on paper)</span>
                        @endif
                    </p>
                    @unless ($locked)
                        <form method="POST" action="{{ route('visa.applications.evisa-checklist', $application) }}" class="m-0">
                            @csrf
                            <input type="hidden" name="item" value="{{ $row['key'] }}">
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-dark/60 cursor-pointer">
                                <input type="checkbox" onchange="this.form.submit()" @checked($row['ticked']) class="w-3.5 h-3.5 rounded border-gray-300 text-primary">
                                Received on paper
                            </label>
                        </form>
                    @endunless
                </div>
                @foreach ($row['files'] as $document)
                    <div class="flex flex-wrap items-center gap-2 text-[11px] pl-6">
                        <a href="{{ route('visa.documents.download', [$document, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $document->original_name }}</a>
                        @if ($document->applicant) <span class="text-dark/45">{{ $document->applicant->full_name }}</span> @endif
                        @include('visa-assistance.applications._remove-document', ['document' => $document, 'locked' => $locked])
                    </div>
                @endforeach
                @unless ($locked)
                    <form method="POST" action="{{ route('visa.documents.store', $application) }}" enctype="multipart/form-data" data-multi-upload class="m-0 pl-6 flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="hidden" name="evisa_item" value="{{ $row['key'] }}">
                        @if ($application->isEVisaGroup())
                            <label for="evisa-applicant-{{ $row['key'] }}" class="sr-only">Applicant</label>
                            <select id="evisa-applicant-{{ $row['key'] }}" name="visa_applicant_id" class="h-8 px-2 rounded-lg bg-white border border-gray-200 text-[11px] font-semibold text-dark">
                                <option value="">Whole group</option>
                                @foreach ($application->applicants as $applicant)
                                    <option value="{{ $applicant->id }}">{{ $applicant->full_name }}</option>
                                @endforeach
                            </select>
                        @endif
                        <label for="evisa-files-{{ $row['key'] }}" class="sr-only">Files for {{ $row['label'] }}</label>
                        <input id="evisa-files-{{ $row['key'] }}" type="file" name="files[]" multiple data-files required accept=".jpg,.jpeg,.png,.webp,.pdf"
                               class="text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 text-dark/70 font-bold text-[11px] rounded-xl hover:border-gray-300">
                            <i data-lucide="upload" class="w-3.5 h-3.5"></i> {{ $row['files']->isNotEmpty() ? 'Upload more' : 'Upload' }}
                        </button>
                        <p data-upload-status hidden></p>
                    </form>
                @endunless
            </li>
        @endforeach
    </ul>
</div>
