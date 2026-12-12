@php
    /**
     * Japan and Korea: what AMEGA gave the liaison agency (the documents on the file and the visa fee), printed for the
     * agency to check, tick and sign. Expects $application and $papers (VisaApplication::liaisonPapers()).
     */
    $money = fn ($amount) => $application->currency.' '.number_format((float) $amount, 2);
    $takesFee = $application->liaisonTakesFee();
    $fee = (float) ($application->liaison_fee_amount ?? $application->visa_fee);
    $given = $application->liaison_handed_at ?? $application->liaison_planned_at;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acknowledgment of Documents and Fees - {{ $application->reference }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9EDF3; font-family: Arial, Helvetica, sans-serif; color: #000; font-size: 11pt; }
        .sheet { width: 210mm; min-height: 297mm; margin: 18px auto; padding: 16mm 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .12); }
        .brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #003B95; padding-bottom: 8px; }
        .brand strong { color: #003B95; font-size: 18pt; letter-spacing: .5px; }
        .brand span { font-size: 9pt; color: #333; }
        h1 { text-align: center; font-size: 14pt; margin: 14px 0 4px; letter-spacing: .5px; }
        .ref { text-align: center; font-size: 9.5pt; color: #333; margin-bottom: 12px; }
        table.form { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.form th, table.form td { border: 1px solid #000; padding: 4px 8px; text-align: left; font-size: 10pt; vertical-align: top; }
        table.form th { background: #F1F4F9; }
        table.form.info th { width: 32%; }
        table.form .box { width: 16mm; text-align: center; }
        table.form .count { width: 26mm; text-align: center; }
        table.form .amount { width: 45mm; text-align: right; }
        table.form tr { page-break-inside: avoid; }
        .tick { display: inline-block; width: 3.6mm; height: 3.6mm; border: 1px solid #000; vertical-align: middle; }
        .section { margin-top: 12px; font-weight: bold; font-size: 10.5pt; }
        .note { font-size: 9.5pt; margin-top: 12px; line-height: 1.5; }
        .closing { page-break-inside: avoid; }
        .signatures { display: flex; justify-content: space-between; gap: 30px; margin-top: 18px; }
        .signatures > div { flex: 1; text-align: center; font-size: 9.5pt; }
        .signatures .filled { font-weight: bold; min-height: 40px; display: flex; align-items: flex-end; justify-content: center; padding-bottom: 3px; }
        .signatures .line { border-top: 1px solid #000; padding-top: 4px; }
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

    <h1>ACKNOWLEDGMENT OF DOCUMENTS AND FEES</h1>
    <div class="ref">{{ $application->reference }}</div>

    <table class="form info">
        <tr><th>Given to (liaison agency)</th><td><strong>{{ $application->liaison_agency }}</strong>&nbsp;</td></tr>
        <tr><th>Date given</th><td>{{ $given?->format('F j, Y') }}&nbsp;</td></tr>
        <tr><th>Client</th><td>{{ $application->client_name }}</td></tr>
        <tr><th>Application</th><td>{{ $application->destination_country }} visa, {{ $application->checklist()['label'] ?? ucfirst((string) $application->purpose) }}</td></tr>
        <tr><th>To be filed at</th><td>{{ $application->liaison()['filed_at'] }}</td></tr>
    </table>

    <div class="section">Documents given (tick each one as it is handed over)</div>
    @foreach ($papers as $group)
        <table class="form">
            <tr><th>{{ $group['owner'] }}</th><th class="count">Copies on file</th><th class="box">Given</th></tr>
            @unless ($loop->last && $group['owner'] === 'Inviter / whole file')
                <tr><td>Original passport</td><td class="count">&mdash;</td><td class="box"><span class="tick"></span></td></tr>
            @endunless
            @foreach ($group['documents'] as $document => $count)
                <tr><td>{{ $document }}</td><td class="count">{{ $count > 0 ? $count.' '.Str::plural('file', $count) : 'On paper' }}</td><td class="box"><span class="tick"></span></td></tr>
            @endforeach
        </table>
    @endforeach
    <table class="form">
        <tr><th>Other documents (write in)</th><th class="box">Given</th></tr>
        @for ($i = 0; $i < 3; $i++)
            <tr><td>&nbsp;</td><td class="box"><span class="tick"></span></td></tr>
        @endfor
    </table>

    <div class="section">Fees given</div>
    <table class="form">
        @if ($takesFee)
            <tr><td>Visa fee</td><td class="amount"><strong>{{ $fee > 0 ? $money($fee) : $application->currency.' ____________' }}</strong></td></tr>
        @else
            <tr><td colspan="2">No visa fee is given to the agency: {{ $application->visaPayer() === 'client' ? 'the client pays it directly' : 'AMEGA pays it directly' }}.</td></tr>
        @endif
        <tr><td>Other fees (write in): </td><td class="amount">{{ $application->currency }} ____________</td></tr>
    </table>

    <div class="closing">
        <p class="note">
            The liaison agency acknowledges that it received the documents ticked and the fees stated above from AMEGA Travel and
            Tours Services, for filing this application, and that it will return the original documents with the result.
        </p>

        <div class="signatures">
            <div><div class="filled">{{ auth()->user()->name }}</div><div class="line">Given by (AMEGA staff)</div></div>
            <div><div class="filled"></div><div class="line">Received by (agency representative),<br>signature over printed name</div></div>
            <div><div class="filled"></div><div class="line">Date received</div></div>
        </div>
    </div>
</div>
</x-letterhead>

</body>
</html>
