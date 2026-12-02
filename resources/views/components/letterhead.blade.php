{{--
    The AMEGA letterhead (logo at the top, address and QR codes in the footer) behind a printed document.
    Wrap the page's sheet in it and give that sheet the class "lh-host"; give any header of the page's own
    that the letterhead replaces (a logo, a tagline, an address footer) the class "lh-replaced".

    Printed: every page gets the whole letterhead, and the empty table header and footer rows repeat on each
    page so text never runs onto the logo or the footer. On screen: the letterhead's header at the top of the
    sheet and its footer at the very end.

    size: a4 (default) or a5. A5 is A4 scaled down (the same proportions), so the same letterhead fits it.
    On A4 the logo sits 13-22 mm from the top and the footer starts at 271 mm: text keeps $top and $bottom clear.
--}}
@props(['size' => 'a4', 'top' => null, 'bottom' => null])
@php
    [$pageW, $pageH, $sideGap, $topGap, $bottomGap] = $size === 'a5'
        ? ['148mm', '210mm', '11mm', '21mm', '21mm']
        : ['210mm', '297mm', '16mm', '30mm', '29mm'];
    $top ??= $topGap;
    $bottom ??= $bottomGap;
    $pageSize = $size === 'a5' ? 'A5' : 'A4';
@endphp
<style>
    .lh-page { display: none; }
    table.lh-layout { width: 100%; border-collapse: collapse; }
    table.lh-layout > thead > tr > td, table.lh-layout > tfoot > tr > td, table.lh-layout > tbody > tr > td { padding: 0 !important; border: 0 !important; background: transparent !important; }
    .lh-replaced { display: none !important; }
    .lh-host {
        position: relative;
        background: #fff !important;
        width: {{ $pageW }} !important; max-width: none !important; margin-left: auto !important; margin-right: auto !important;
        padding: {{ $top }} {{ $sideGap }} {{ $bottom }} !important;
        /* A sheet with a fixed one-page height would spill onto a blank page once the letterhead needs its room. */
        height: auto !important; min-height: {{ $pageH }};
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    /* On screen a long document is one sheet: the header at its top, the footer at its very end, never on the text. */
    .lh-host::before, .lh-host::after { content: ''; position: absolute; left: 0; width: {{ $pageW }}; pointer-events: none;
        background: url('{{ asset('images/letterhead/amega-a4.jpg') }}') no-repeat; background-size: {{ $pageW }} {{ $pageH }}; }
    .lh-host::before { top: 0; height: {{ $top }}; background-position: top center; }
    .lh-host::after { bottom: 0; height: {{ $bottom }}; background-position: bottom center; }
    @media print {
        @page { size: {{ $pageSize }} portrait; margin: 0; }
        /* Nothing may paint white over the letterhead, which sits behind everything. */
        html, body { background: transparent !important; margin: 0 !important; }
        .lh-page { display: block; position: fixed; top: 0; left: 0; width: {{ $pageW }}; height: {{ $pageH }}; z-index: -1; }
        table.lh-layout > thead > tr > td { height: {{ $top }}; }
        table.lh-layout > tfoot > tr > td { height: {{ $bottom }}; }
        .lh-host {
            background: none !important; padding: 0 {{ $sideGap }} !important;
            min-height: 0 !important; margin: 0 auto !important; box-shadow: none !important;
        }
        .lh-host::before, .lh-host::after { display: none; }
    }
</style>
<img class="lh-page" src="{{ asset('images/letterhead/amega-a4.jpg') }}" alt="">
<table class="lh-layout">
    <thead><tr><td></td></tr></thead>
    <tfoot><tr><td></td></tr></tfoot>
    <tbody><tr><td>{{ $slot }}</td></tr></tbody>
</table>
