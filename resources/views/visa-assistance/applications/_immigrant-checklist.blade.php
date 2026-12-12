{{--
    An Immigrant file's documents (config/immigrant_visas.php), by section: each one uploaded (one file or every page at
    once), marked received on paper, or marked not applicable to this client. The file moves on once every one is settled;
    an "if any" document never holds it. Expects $application.
--}}
@php
    $locked = $application->isReleasedLocked();
    $sections = $application->immigrantChecklist();
    $needed = collect($sections)->collapse()->where('optional', false);
@endphp
<div class="mb-4 space-y-4" data-immigrant-checklist>
    <p class="text-[11px] font-bold {{ $needed->every('done') ? 'text-emerald-700' : 'text-amber-700' }}">{{ $needed->where('done', true)->count() }} of {{ $needed->count() }} needed documents settled</p>
    @foreach ($sections as $section => $rows)
        <details class="rounded-xl border border-gray-200" @if ($loop->first || collect($rows)->contains(fn ($row) => $row['files']->isNotEmpty())) open @endif>
            <summary class="px-4 py-3 text-xs font-bold text-dark cursor-pointer">
                {{ $rows[0]['section'] }}
                <span class="ml-1 font-semibold text-dark/50">({{ collect($rows)->where('done', true)->count() }} of {{ count($rows) }})</span>
            </summary>
            <ul class="divide-y divide-gray-100 border-t border-gray-100">
                @foreach ($rows as $row)
                    @php $id = str_replace('.', '-', $row['key']); @endphp
                    <li class="px-4 py-3 space-y-2">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="flex items-start gap-2 text-xs font-bold {{ $row['done'] ? ($row['mark'] === 'na' && $row['files']->isEmpty() ? 'text-dark/50' : 'text-emerald-700') : 'text-dark' }}">
                                <i data-lucide="{{ $row['done'] ? ($row['mark'] === 'na' && $row['files']->isEmpty() ? 'minus-circle' : 'check-circle-2') : 'circle' }}" class="w-4 h-4 shrink-0 {{ $row['done'] ? '' : ($row['optional'] ? 'text-dark/30' : 'text-amber-500') }}"></i>
                                <span>{{ $row['label'] }}
                                    @if ($row['files']->isNotEmpty())
                                        <span class="font-normal text-dark/50">({{ $row['files']->count() }} {{ $row['files']->count() === 1 ? 'file' : 'files' }})</span>
                                    @elseif ($row['mark'])
                                        <span class="font-normal text-dark/50">({{ $row['mark'] === 'na' ? 'not applicable' : 'received on paper' }})</span>
                                    @endif
                                </span>
                            </p>
                            @unless ($locked)
                                <form method="POST" action="{{ route('visa.applications.immigrant-checklist', $application) }}" class="m-0">
                                    @csrf
                                    <input type="hidden" name="item" value="{{ $row['key'] }}">
                                    <label for="mark-{{ $id }}" class="sr-only">Without an upload: {{ $row['label'] }}</label>
                                    <select id="mark-{{ $id }}" name="mark" onchange="this.form.submit()" class="h-8 py-0 pl-2 pr-7 rounded-lg bg-white border border-gray-200 text-[11px] font-semibold text-dark/70">
                                        <option value="">Nothing to upload?</option>
                                        <option value="paper" @selected($row['mark'] === 'paper')>Received on paper</option>
                                        <option value="na" @selected($row['mark'] === 'na')>Not applicable</option>
                                    </select>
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
                                <input type="hidden" name="immigrant_item" value="{{ $row['key'] }}">
                                @if ($section === 'applicant' && $application->applicants->count() > 1)
                                    <label for="whose-{{ $id }}" class="sr-only">Whose {{ $row['label'] }}</label>
                                    <select id="whose-{{ $id }}" name="visa_applicant_id" class="h-8 py-0 pl-2 pr-7 rounded-lg bg-white border border-gray-200 text-[11px] font-semibold text-dark">
                                        @foreach ($application->applicants as $applicant)
                                            <option value="{{ $applicant->id }}">{{ $applicant->full_name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <label for="files-{{ $id }}" class="sr-only">Files for {{ $row['label'] }}</label>
                                <input id="files-{{ $id }}" type="file" name="files[]" multiple data-files required accept=".jpg,.jpeg,.png,.webp,.pdf"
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
        </details>
    @endforeach
</div>
