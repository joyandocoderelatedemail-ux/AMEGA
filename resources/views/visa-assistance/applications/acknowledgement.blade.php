@php
    /**
     * Acknowledgment of Documents: what the counter received from the client,
     * printed for the client to check and sign. Built from the documents filed
     * on the file, so it always matches what staff actually uploaded.
     */
    $documentName = fn (string $type) => ucwords(str_replace('_', ' ', $type));
    // An "other" document says what it is.
    // An E-Visa document is named by the agent.
    // A file for an additional-document request carries the request's own name.
    $documentLabel = fn ($document) => ($application->isEVisa() || str_starts_with((string) $document->checklist_item, 'request:') || str_starts_with((string) $document->checklist_item, 'immigrant:')) && filled($document->remarks) ? $document->remarks : $documentName($document->document_type).($document->document_type === 'other' && filled($document->remarks) ? ' ('.$document->remarks.')' : '');
    // Files for an additional-document request are listed with that request, under its own heading, not here.
    $isRequestFile = fn ($document) => str_starts_with((string) $document->checklist_item, 'request:');
    $byApplicant = $application->documents->reject($isRequestFile)->groupBy(fn ($document) => $document->visa_applicant_id ?? 0);
    // The Additional Documents requests, grouped by the day they were requested: "Additional requirements requested on …".
    $requestFiles = $application->documents->filter($isRequestFile)->groupBy(fn ($document) => (int) substr($document->checklist_item, 8));
    $additional = collect($application->additional_requests ?? [])
        ->map(fn (array $asked, int $index) => $asked + ['index' => $index])
        ->groupBy(fn (array $asked) => \Illuminate\Support\Carbon::parse($asked['requested_at'])->format('F j, Y'));
    // Each kind of document once, with how many files of it were filed: "Passport Scan (10 files)".
    $counted = fn ($documents) => $documents->countBy(fn ($document) => $documentLabel($document))
        ->map(fn (int $count, string $label) => $label.' ('.$count.' '.($count === 1 ? 'file' : 'files').')')->values();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acknowledgment of Documents - {{ $application->reference }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9EDF3; font-family: Arial, Helvetica, sans-serif; color: #000; font-size: 11pt; }
        .sheet { width: 210mm; min-height: 297mm; margin: 18px auto; padding: 16mm 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .12); }
        .brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #003B95; padding-bottom: 8px; }
        .brand strong { color: #003B95; font-size: 18pt; letter-spacing: .5px; }
        .brand span { font-size: 9pt; color: #333; }
        h1 { text-align: center; font-size: 14pt; margin: 18px 0 4px; letter-spacing: 1px; }
        .ref { text-align: center; font-size: 9.5pt; color: #333; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #000; padding: 6px 8px; text-align: left; font-size: 10pt; vertical-align: top; }
        th { background: #F1F4F9; width: 32%; }
        .section { margin-top: 16px; font-weight: bold; font-size: 10.5pt; }
        .note { font-size: 9.5pt; margin-top: 14px; line-height: 1.5; }
        ul.docs { margin: 4px 0 10px; padding-left: 18px; font-size: 10pt; }
        .request { color: #B91C1C; }
        .signatures { display: flex; justify-content: space-between; gap: 30px; margin-top: 50px; }
        .signatures div { flex: 1; text-align: center; font-size: 9.5pt; }
        .signatures .line { border-top: 1px solid #000; padding-top: 4px; margin-top: 36px; }
        .signatures .filled { margin-top: 0; font-weight: bold; min-height: 36px; display: flex; align-items: flex-end; justify-content: center; padding-bottom: 3px; }
        .signatures .filled + .line { margin-top: 0; }
        .toolbar { width: 210mm; margin: 18px auto 0; display: flex; gap: 10px; align-items: center; }
        .toolbar a, .toolbar button { font: bold 12px Arial, sans-serif; padding: 9px 16px; border-radius: 8px; border: 0; background: #003B95; color: #fff; cursor: pointer; text-decoration: none; }
        .toolbar a.ghost { background: #fff; color: #003B95; border: 1px solid #003B95; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <button type="button" onclick="window.print()">Print acknowledgment</button>
    <a class="ghost" href="{{ route('visa.applications.show', $application) }}">Back to file</a>
</div>

<x-letterhead>
<div class="sheet lh-host">
    <div class="brand lh-replaced">
        <strong>AMEGA</strong>
        <span>Travel and Tours Services &middot; Visa Assistance Counter</span>
    </div>

    <h1>ACKNOWLEDGMENT OF DOCUMENTS</h1>
    <div class="ref">{{ $application->reference }} &middot; {{ now()->format('F j, Y') }}</div>

    <table>
        <tr><th>Client</th><td>{{ $application->client_name }}</td></tr>
        <tr><th>Service</th><td>{{ ucwords(str_replace('_', ' ', $application->service_type)) }}@if ($application->destination_country) &mdash; {{ $application->destination_country }}@endif</td></tr>
        <tr><th>Applicants</th><td>{{ $application->applicants->map->full_name->implode(', ') ?: '—' }}</td></tr>
    </table>

    <div class="section">Documents received</div>
    <table>
        @forelse ($application->applicants as $applicant)
            <tr>
                <th>{{ $applicant->full_name }}</th>
                <td>{!! $counted($byApplicant->get($applicant->id, collect()))->map(fn ($line) => e($line))->implode('<br>') ?: 'None' !!}</td>
            </tr>
        @empty
            <tr><th>Applicants</th><td>None on file</td></tr>
        @endforelse
        @if ($byApplicant->has(0))
            <tr>
                <th>Documents</th>
                <td>{!! $counted($byApplicant->get(0))->map(fn ($line) => e($line))->implode('<br>') !!}</td>
            </tr>
        @endif
    </table>

    {{-- An Immigrant file's documents handed over on paper, with nothing uploaded. --}}
    @if (($paper = collect($application->immigrantChecklist())->collapse()->where('mark', 'paper')) && $paper->isNotEmpty())
        <div class="section">Received on paper</div>
        <table>
            @foreach ($paper->groupBy('section') as $section => $rows)
                <tr><th>{{ $section }}</th><td>{!! $rows->map(fn ($row) => e($row['label']))->implode('<br>') !!}</td></tr>
            @endforeach
        </table>
    @endif

    @foreach ($additional as $day => $asked)
        <div class="section">Additional requirements requested on {{ $day }}</div>
        <table>
            @foreach ($asked as $item)
                @php $files = $requestFiles->get($item['index'], collect())->count(); @endphp
                <tr>
                    <th>{{ $item['label'] }}</th>
                    <td>
                        @if ($files > 0)
                            Received{{ ! empty($item['received_at']) ? ' '.\Illuminate\Support\Carbon::parse($item['received_at'])->format('F j, Y') : '' }} ({{ $files }} {{ $files === 1 ? 'file' : 'files' }})
                        @elseif (! empty($item['received_at']))
                            Received {{ \Illuminate\Support\Carbon::parse($item['received_at'])->format('F j, Y') }} (no copy filed)
                        @else
                            Not yet received
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    @endforeach

    <p class="note">Prepared by: <strong>{{ auth()->user()?->name }}</strong></p>

    <p class="note">
        I acknowledge that the documents listed above were handed to AMEGA Travel and Tours Services for my
        application, and that the details on them are true and correct.
    </p>

    <div class="signatures">
        <div><div class="filled">{{ $application->client_name }}</div><div class="line">Client signature over printed name</div></div>
        <div><div class="filled">{{ auth()->user()->name }}</div><div class="line">Received by (AMEGA staff)</div></div>
        <div><div class="filled">{{ now()->format('M d, Y') }}</div><div class="line">Date</div></div>
    </div>
</div>
</x-letterhead>

</body>
</html>
