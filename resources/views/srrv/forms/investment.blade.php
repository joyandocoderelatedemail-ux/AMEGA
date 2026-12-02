@php
    /**
     * The PRA Investment Request Form (PRA-SD-FORM-0013, Issue 0001, October 2022), on A4, filled from a
     * conversion request: the retiree's part, the route ticked, and what the desk knows of the proposed
     * investment. The processor's evaluation (conversion rate, remarks, recommendation, signatures) is the PRA's.
     */
    $a = $application;
    $lease = $file->investmentType() === 'long_term_lease';
    [$lastName, $firstName, $middleName] = $name;
    $retiree = trim(collect([$firstName, $middleName, $lastName])->filter()->implode(' ')) ?: $file->retiree_name;
    $issued = $dt('srrv_issued_on');
    $scheme = $file->visa_class ? 'SRRV '.ucfirst($file->visa_class) : null;
    $contact = $file->retiree_phone ?: $a?->retiree_phone;
    $email = $file->retiree_email ?: $a?->retiree_email;
    $address = $d('primary_address') ?? $d('address_local');
    $requisite = $a && (float) $a->investment_amount > 0 ? trim($a->investment_currency.' '.number_format((float) $a->investment_amount, 2)) : null;
    $amount = (float) $file->detail('sublease_amount');
    $box = fn (bool $on) => '<span class="tick">'.($on ? '&#10003;' : '').'</span>';
    $logo = asset('images/logoapproved/PhilipineretirementAutorityLogo.jpg');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Investment Request Form - {{ $file->retiree_name }}</title>
    @include('srrv.forms._base')
    <style>
        .sheet { padding: 22pt 34pt 0 34pt; font-family: Arial, Helvetica, sans-serif; font-size: 8pt; }
        .frame { border: 1.2px solid #000; }
        .head { text-align: center; font-weight: bold; font-size: 7.6pt; line-height: 1.35; }
        .bar { text-align: center; font-weight: bold; font-size: 8.4pt; padding: 3pt; border-bottom: 0.9px solid #000; }
        .pair { display: grid; grid-template-columns: 1fr 1fr; column-gap: 12pt; row-gap: 4pt; padding: 5pt 6pt; }
        .row { display: flex; align-items: flex-end; gap: 4pt; }
        .row .ln { flex: 1; }
        .req { display: flex; justify-content: space-between; align-items: flex-start; padding: 2.5pt 6pt; }
        .req .code { color: #8a8a8a; font-size: 6pt; white-space: nowrap; }
        .indent { padding-left: 20pt; }
        .small { font-size: 6.4pt; }
        .label { font-style: italic; font-size: 6.6pt; margin: 6pt 0 1pt; }
        .two { display: grid; grid-template-columns: 1fr 1fr; }
        .two > div + div { border-left: 0.9px solid #000; }
        .cell { padding: 4pt 6pt; }
        .cell .row { margin-top: 4pt; }
        .tall { min-height: 46pt; }
        .sign { display: grid; grid-template-columns: 1fr 1fr 1fr; border-top: 0.9px solid #000; }
        .sign > div { padding: 4pt 6pt; min-height: 40pt; display: flex; flex-direction: column; justify-content: space-between; }
        .sign > div + div { border-left: 0.9px solid #000; }
    </style>
</head>
<body>

<div class="toolbar">
    <button type="button" onclick="window.print()">Print form</button>
    @foreach ($links as [$linkLabel, $linkUrl])
        <a class="ghost" href="{{ $linkUrl }}">{{ $linkLabel }}</a>
    @endforeach
    <span class="hint">A4, no margins, 100% scale. One page. The processor's part is left for the PRA.</span>
</div>

<div class="sheet">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;">
        <div style="width:150pt;"></div>
        <div class="head">
            <img src="{{ $logo }}" alt="" style="height:36pt;display:block;margin:0 auto 3pt;">
            PHILIPPINE RETIREMENT AUTHORITY<br>INVESTMENT REQUEST FORM
        </div>
        <div style="width:150pt;border:0.75px solid #999;padding:4pt;font-size:6.8pt;font-weight:bold;">Investment Request No:<br><span class="ln" style="width:100%;"></span></div>
    </div>

    <p class="label">To be filled out by Retiree</p>
    <div class="frame">
        <div class="bar">RETIREE INFORMATION</div>
        <div class="pair">
            <div class="row"><span>Retiree Name:</span><span class="ln f">{{ $retiree }}</span></div>
            <div class="row"><span>Contact Number(s):</span><span class="ln f">{{ $contact }}</span></div>
            <div class="row"><span>SRRV Number:</span><span class="ln f">{{ $file->srrv_card_number }}</span></div>
            <div class="row"><span>Email Address:</span><span class="ln f" style="text-transform:none;">{{ $email }}</span></div>
            <div class="row"><span>Visa Scheme:</span><span class="ln f">{{ $scheme }}</span></div>
            <div class="row"><span>Residential Address:</span><span class="ln f">{{ $address }}</span></div>
            <div class="row"><span>Date Issued:</span><span class="ln f">{{ $issued?->format('F j, Y') }}</span></div>
        </div>

        <div class="bar" style="border-top:0.9px solid #000;">RETIREE'S REQUEST</div>
        <div class="req"><span></span><span class="small" style="font-weight:bold;">Please see attached corresponding list of requirements for your reference:</span></div>
        <div class="req"><span>{!! $box(false) !!}Conversion/Substitution to a property / title under the principal retiree's name</span><span class="code">PRA-SD-FORM-0003 &nbsp;Issue No. 0002 &nbsp;Issue Date: October 2022</span></div>
        <div class="req"><span>{!! $box(false) !!}Conversion of visa deposit through purchase of property<br><span class="small indent">(Applicable to properties covered by CCT only)</span></span><span></span></div>
        <div class="req indent"><span>{!! $box(false) !!}Purchase of Condominium Unit (RFO)</span><span class="code">PRA-SD-FORM-0004 &nbsp;Issue No. 0002 &nbsp;Issue Date: October 2022</span></div>
        <div class="req indent"><span>{!! $box(false) !!}Purchase of Condominium Unit (Pre-Selling)</span><span class="code">PRA-SD-FORM-0014 &nbsp;Issue No. 0001 &nbsp;Issue Date: October 2022</span></div>
        <div class="req indent"><span>{!! $box(false) !!}Purchase of Condominium Unit from an Individual (Resale)</span><span class="code">PRA-SD-FORM-0015 &nbsp;Issue No. 0001 &nbsp;Issue Date: October 2022</span></div>
        <div class="req"><span>{!! $box(true) !!}Conversion of visa deposit through Long Term Lease<br><span class="small indent">(Residential House &amp; Lot, Condominium Unit, Townhouse)</span></span><span></span></div>
        <div class="req indent"><span>{!! $box($lease) !!}Long-Term Lease</span><span class="code">PRA-SD-FORM-0002 &nbsp;Issue No. 0002 &nbsp;Issue Date: October 2022</span></div>
        <div class="req indent"><span>{!! $box(! $lease) !!}Sublease &nbsp;(Applicable to selected properties only)</span><span class="code">PRA-SD-FORM-0010 &nbsp;Issue No. 0002 &nbsp;Issue Date: October 2022</span></div>
        <div style="border-top:0.75px solid #000;margin-top:3pt;padding:3pt 6pt;">Relative to the request for substitution of investment, I/we would like to request for the:</div>
        <div style="display:flex;justify-content:space-between;align-items:flex-end;padding:0 6pt 6pt;">
            <div>
                <div style="margin-top:2pt;">{!! $box(false) !!}Withdrawal of the visa deposit</div>
                <div style="margin-top:3pt;">{!! $box(false) !!}Cancellation of the annotated PRA restriction on the property Title(s)</div>
            </div>
            <div style="width:190pt;text-align:center;">
                <span class="ln" style="width:100%;"></span><br>Retiree's Signature
                <div class="row" style="margin-top:6pt;"><span>Date:</span><span class="ln"></span></div>
            </div>
        </div>
    </div>

    <p class="label">To be filled out by Processor:</p>
    <div class="frame">
        <div class="two">
            <div>
                <div class="bar">DETAILS OF REQUISITE INVESTMENT</div>
                <div class="cell">
                    <div class="row"><span>Visa Scheme:</span><span class="ln f">{{ $scheme }}</span></div>
                    <div class="row"><span>Requisite Amount:</span><span class="ln f">{{ $requisite }}</span></div>
                    <div class="row"><span>Bank (if maintained at Bank):</span><span class="ln f">{{ $d('bank') }}</span></div>
                    <div class="row"><span>Name of Property (if converted into active Investment):</span><span class="ln"></span></div>
                    <div class="row"><span>Title No.(s) (if converted into active Investment):</span></div>
                    <div class="row small"><span>1</span><span class="ln"></span></div>
                    <div class="row small"><span>2</span><span class="ln"></span></div>
                    <div class="row small"><span>3</span><span class="ln"></span></div>
                    <div class="row"><span>Remarks:</span><span class="ln"></span></div>
                </div>
            </div>
            <div>
                <div class="bar">DETAILS OF PROPOSED INVESTMENT</div>
                <div class="cell">
                    <div class="row"><span>Title No(s).:</span><span class="ln f">{{ $file->detail('title_no') }}</span></div>
                    <div class="row"><span>Registered Owner:</span><span class="ln f">{{ $lease ? $file->detail('lessor_name') : '' }}</span></div>
                    <div class="row"><span>Sub-lessor:</span><span class="ln f">{{ $lease ? '' : $file->detail('sublessor_name') }}</span></div>
                    <div class="row"><span>Name of Property:</span><span class="ln f">{{ $file->detail('property_name') }}</span></div>
                    <div class="row"><span>Location of Property:</span><span class="ln f">{{ $file->detail('property_address') }}</span></div>
                    <div class="row"><span>Status of Completion:</span><span>{!! $box(true) !!}<b>RFO</b> &nbsp; {!! $box(false) !!}<b>PRE-SELLING</b></span></div>
                    <div class="row"><span>Term of Possession:</span><span>{!! $box(false) !!}<b>Permanent</b> &nbsp; {!! $box((int) $file->detail('sublease_years') > 0) !!}<span class="ln f" style="width:34pt;text-align:center;">{{ $file->detail('sublease_years') }}</span> <b>years</b></span></div>
                    <div class="row"><span>Encumbrances:</span><span class="ln"></span></div>
                    <div class="row"><span>Value of Property / Contract Amount:</span><span class="ln f">{{ $amount > 0 ? 'US$ '.number_format($amount, 2) : '' }}</span></div>
                    <div class="row"><span>Conversion rate:</span><span class="ln"></span></div>
                    <div class="row"><span>T.P. in Dollars <span class="small">(must be &gt;$50K)</span>:</span><span class="ln"></span></div>
                </div>
            </div>
        </div>
        <div class="two" style="border-top:0.9px solid #000;">
            <div><div class="bar">EXISTING OBLIGATION</div><div class="cell tall"></div></div>
            <div><div class="bar">NEW OBLIGATION UPON APPROVAL OF SUBSTITUTION</div><div class="cell tall"></div></div>
        </div>
    </div>

    <div class="frame" style="margin-top:8pt;">
        <div class="two">
            <div><div class="bar">REMARKS</div><div class="cell tall"></div></div>
            <div><div class="bar">RECOMMENDATION</div><div class="cell tall"></div></div>
        </div>
        <div class="sign">
            <div><span>Evaluated by:</span><span style="display:flex;gap:8pt;text-align:center;"><span style="flex:2;"><span class="ln" style="width:100%;"></span><br>Processor</span><span style="flex:1;"><span class="ln" style="width:100%;"></span><br>Date</span></span></div>
            <div><span>Reviewed by:</span><span style="text-align:center;"><span class="ln" style="width:90%;"></span><br><b>ATTY. JEROME CARLO C. CASTRO</b><br><span class="small">Division Chief III, Servicing Division</span></span></div>
            <div><span>Recommended by:</span><span style="text-align:center;"><span class="ln" style="width:90%;"></span><br><b>MARILOU F. CANTANCIO</b><br><span class="small">Department Manager III, RRSD</span></span></div>
        </div>
    </div>
    <div class="code" style="text-align:right;margin-top:3pt;">PRA-SD-FORM-0013 &nbsp;ISSUE NO. 0001 &nbsp;ISSUE DATE: OCTOBER 2022</div>
</div>

</body>
</html>
