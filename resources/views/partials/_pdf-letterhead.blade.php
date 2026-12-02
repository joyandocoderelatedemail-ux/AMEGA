{{--
    DomPDF: AMEGA's A4 letterhead behind every page of a PDF. Put it first inside <body>. The page margins keep the
    text clear of the letterhead's logo (it ends 22 mm down) and its footer (it starts at 271 mm), on every page.
--}}
@php($letterheadImage = \App\Support\Letterhead::dataUri())
<style>
    @page { size: A4 portrait; margin: 30mm 18mm 29mm; }
    .page-letterhead { position: fixed; top: -30mm; left: -18mm; width: 210mm; height: 297mm; z-index: -1; }
</style>
@if ($letterheadImage)
    <img class="page-letterhead" src="{{ $letterheadImage }}" alt="">
@endif
