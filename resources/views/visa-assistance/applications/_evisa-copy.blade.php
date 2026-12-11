{{--
    E-Visa Step 5: the approved e-visa as the website issued it (document type visa_scan). An approved result needs it on
    the file before the file is released. Expects $application, $label, $secondary.
--}}
@php
    $copies = $application->documents->where('document_type', 'visa_scan')->values();
    $locked = $application->isReleasedLocked();
@endphp
<div class="mt-4 rounded-xl border {{ $copies->isNotEmpty() || $application->result !== 'approved' ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4" data-evisa-copy>
    <p class="text-xs font-bold text-dark">Approved e-visa</p>
    <p class="text-[11px] text-dark/60 mb-2">Download the e-visa from the website, check every detail against the passport, and upload it here.{{ $application->result === 'approved' ? ' Needed before the file is released.' : '' }}</p>
    @foreach ($copies as $copy)
        <div class="mb-1 flex flex-wrap items-center gap-2 text-[11px]">
            <i data-lucide="file-check" class="w-3.5 h-3.5 text-emerald-600"></i>
            <a href="{{ route('visa.documents.download', [$copy, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ $copy->original_name }}</a>
            @if ($copy->applicant) <span class="text-dark/45">{{ $copy->applicant->full_name }}</span> @endif
            @include('visa-assistance.applications._remove-document', ['document' => $copy, 'locked' => $locked])
        </div>
    @endforeach
    @unless ($locked)
        <form method="POST" action="{{ route('visa.documents.store', $application) }}" enctype="multipart/form-data" data-multi-upload class="m-0 flex flex-wrap items-center gap-2">
            @csrf
            <input type="hidden" name="document_type" value="visa_scan">
            @if ($application->isEVisaGroup())
                <label for="evisa-copy-applicant" class="sr-only">Applicant</label>
                <select id="evisa-copy-applicant" name="visa_applicant_id" class="h-8 px-2 rounded-lg bg-white border border-gray-200 text-[11px] font-semibold text-dark">
                    <option value="">Whole group</option>
                    @foreach ($application->applicants as $applicant)
                        <option value="{{ $applicant->id }}">{{ $applicant->full_name }}</option>
                    @endforeach
                </select>
            @endif
            <label for="evisa-copy-files" class="sr-only">Approved e-visa files</label>
            <input id="evisa-copy-files" type="file" name="files[]" multiple data-files required accept=".jpg,.jpeg,.png,.webp,.pdf"
                   class="text-[11px] text-dark/70 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-dark/70 file:font-bold file:text-[11px]">
            <button type="submit" class="{{ $secondary }}"><i data-lucide="upload" class="w-4 h-4"></i> {{ $copies->isNotEmpty() ? 'Upload more' : 'Upload e-visa' }}</button>
            <p data-upload-status hidden></p>
        </form>
    @endunless
</div>
