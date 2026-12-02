{{-- The AMEGA letterhead the Local Tours prints share (quotation, booking agreement): sections title, heading, meta, content. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title')</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5pt; color: #111; margin: 0; background: #f1f5f9; }
        main { max-width: 190mm; margin: 0 auto; background: #fff; padding: 12mm; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8mm; border-bottom: 2px solid #003B95; padding-bottom: 4mm; }
        .head img { height: 14mm; width: auto; }
        /* The title block stays on the right when the letterhead replaces the logo. */
        .head > div { margin-left: auto; }
        .head h1 { font-size: 15pt; margin: 0; color: #003B95; text-align: right; }
        .head p { margin: 1mm 0 0; font-size: 9.5pt; text-align: right; }
        h2 { font-size: 10pt; text-transform: uppercase; letter-spacing: .04em; color: #003B95; margin: 6mm 0 2mm; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 2mm 2.5mm; text-align: left; vertical-align: top; font-size: 10pt; }
        th { width: 34%; background: #f1f5f9; font-weight: bold; }
        td.total { font-size: 12pt; font-weight: bold; color: #003B95; }
        ul, ol { margin: 0; padding-left: 5mm; }
        li { margin-bottom: 1.5mm; font-size: 9.5pt; line-height: 1.45; }
        p.note { font-size: 9.5pt; line-height: 1.45; margin: 2mm 0; }
        .sign { display: flex; justify-content: space-between; gap: 10mm; margin-top: 16mm; font-size: 9.5pt; }
        .sign div { flex: 1; border-top: 1px solid #111; padding-top: 1.5mm; text-align: center; }
        .footer { margin-top: 8mm; padding-top: 3mm; border-top: 1px solid #cbd5e1; text-align: center; font-size: 8.5pt; color: #334155; line-height: 1.5; }
        .print { position: fixed; top: 8px; right: 8px; padding: 8px 14px; font-size: 14px; cursor: pointer; }
        @media print { body { background: #fff; } main { padding: 0; max-width: none; } .print { display: none; } th, td { padding: 1.3mm 2.5mm; } .sign { margin-top: 12mm; } li, tr { break-inside: avoid; } }
    </style>
</head>
<body>
<button class="print" onclick="window.print()">Print</button>
<x-letterhead>
<main class="lh-host">
    <div class="head">
        <img class="lh-replaced" src="{{ asset('newassets/Amega Brand/LOGO/AMEGA LOGO_UPDATED.png') }}" alt="AMEGA Travel and Tours Services">
        <div>
            <h1>@yield('heading')</h1>
            @yield('meta')
        </div>
    </div>

    @yield('content')

    <footer class="footer lh-replaced">
        Unit 1, Astrofield Building, Balibago, Angeles City 2009 Pampanga, Philippines<br>
        +63 992 922 5733 &nbsp;|&nbsp; +63 949 9900 663 &nbsp;|&nbsp; +63 961 645 9703<br>
        sales@amegatravelandtour.com<br>
        www.amegatravelandtour.com &nbsp;|&nbsp; Facebook: @AmegaTravel
    </footer>
</main>
</x-letterhead>
</body>
</html>
