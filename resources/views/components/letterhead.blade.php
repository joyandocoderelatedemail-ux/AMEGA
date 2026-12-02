{{--
    The AMEGA A4 letterhead (logo at the top, address and QR codes in the footer) behind a printed document.
    Wrap the page's sheet in it and give that sheet the class "lh-host"; give any header of the page's own
    that the letterhead replaces (a logo, a tagline, an address footer) the class "lh-replaced".

    Printed: every page gets the whole letterhead, and the empty table header and footer rows repeat on each
    page so text never runs onto the logo or the footer. On screen: the sheet shows the letterhead behind its
    first page. Logo at 13-22 mm from the top, footer from 271 mm: text keeps $top and $bottom clear.
--}}
@props(['top' => '30mm', 'bottom' => '29mm'])
<style>
    .lh-page { display: none; }
    table.lh-layout { width: 100%; border-collapse: collapse; }
    table.lh-layout > thead > tr > td, table.lh-layout > tfoot > tr > td, table.lh-layout > tbody > tr > td { padding: 0 !important; border: 0 !important; background: transparent !important; }
    .lh-replaced { display: none !important; }
    .lh-host {
        background: #fff url('{{ asset('images/letterhead/amega-a4.jpg') }}') top center / 210mm 297mm no-repeat !important;
        width: 210mm !important; max-width: none !important; margin-left: auto !important; margin-right: auto !important;
        padding: {{ $top }} 16mm {{ $bottom }} !important;
        min-height: 297mm;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    @media print {
        @page { size: A4 portrait; margin: 0; }
        /* Nothing may paint white over the letterhead, which sits behind everything. */
        html, body { background: transparent !important; margin: 0 !important; }
        .lh-page { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: -1; }
        table.lh-layout > thead > tr > td { height: {{ $top }}; }
        table.lh-layout > tfoot > tr > td { height: {{ $bottom }}; }
        .lh-host {
            background: none !important; padding: 0 16mm !important;
            min-height: 0 !important; margin: 0 auto !important; box-shadow: none !important;
        }
    }
</style>
<img class="lh-page" src="{{ asset('images/letterhead/amega-a4.jpg') }}" alt="">
<table class="lh-layout">
    <thead><tr><td></td></tr></thead>
    <tfoot><tr><td></td></tr></tfoot>
    <tbody><tr><td>{{ $slot }}</td></tr></tbody>
</table>
