@php
    use App\Models\SrrvServiceRequest;

    /**
     * The PRA Checklist of Documentary Requirements for Termination of Membership, PRA-SD-FORM-0008, Issue 0004,
     * July 2025, on A4, ticked from a termination request: a box is ticked when that document is in. Page 2 has the
     * PRA's fee table and, in the Official Receipt part, the principal's name and SRRV number and the fees billed on
     * this request. The PRA's pre-evaluation, deposit and acceptance boxes are left blank.
     */
    $requirements = $file->requirements();
    $received = $file->checklist ?? [];
    $in = fn (string $key) => ($requirements[$key][2] ?? false) && in_array($key, $received, true);
    $box = fn (bool $on) => '<span class="tick">'.($on ? '&#10003;' : '').'</span>';
    $members = max(1, (int) $file->detail('members', 1));
    $downgrade = (bool) $file->detail('with_downgrading');
    $withdraw = (bool) $file->detail('withdraw_deposit');
    $died = $file->detail('reason') === 'death';
    $testate = $withdraw && $died && $file->detail('estate', 'testate') === 'testate';
    $intestate = $withdraw && $died && $file->detail('estate') === 'intestate';
    $rates = SrrvServiceRequest::TERMINATION_FEES;
    $usd = (float) $file->fee_usd;
    $php = (float) $file->fee_php;
    $money = fn (float $amount) => number_format($amount, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checklist - Termination of Membership - {{ $file->retiree_name }}</title>
    @include('srrv.forms._base')
    <style>
        .sheet { padding: 22pt 34pt 0 34pt; font-family: Calibri, Carlito, Arial, sans-serif; font-size: 8.6pt; }
        .sec { border: 1.2px solid #000; margin-top: 6pt; }
        .sec h2 { background: #e6e6e6; font-size: 9pt; margin: 0; padding: 2pt 5pt; }
        .sec .body { padding: 2pt 6pt 5pt; }
        .line { display: flex; align-items: flex-start; margin-top: 3pt; }
        .tick { width: 15pt; height: 10pt; border-radius: 2pt; margin-right: 5pt; flex: none; }
        .sub { padding-left: 20pt; }
        .sub2 { padding-left: 40pt; }
        .head { font-size: 8.4pt; margin-top: 4pt; }
        .pra { font-size: 7pt; }
        .pra td { border: 0.9px solid #000; padding: 3pt 5pt; vertical-align: top; }
        table.fees { border-collapse: collapse; width: 100%; }
        table.fees td, table.fees th { border: 0.9px solid #000; padding: 3pt 5pt; font-size: 7.6pt; }
        .small { font-size: 7pt; }
        .code { color: #555; }
    </style>
</head>
<body>

<div class="toolbar">
    <button type="button" onclick="window.print()">Print form</button>
    @foreach ($links as [$linkLabel, $linkUrl])
        <a class="ghost" href="{{ $linkUrl }}">{{ $linkLabel }}</a>
    @endforeach
    <span class="hint">A4, no margins, 100% scale. Two pages. A box is ticked when that document is in.</span>
</div>

<div class="sheet">
    <div style="text-align:center;font-weight:bold;font-size:11pt;">CHECKLIST OF DOCUMENTARY REQUIREMENTS FOR TERMINATION OF MEMBERSHIP</div>
    <div class="small"><span style="color:#c00;">Reminders to retiree-members &amp; representatives:</span> <b>Check for instructions and reminders at the back (page 2)</b></div>
    <div class="small" style="margin-top:2pt;">Retiree: <span class="f">{{ $file->retiree_name }}</span> &nbsp; SRRV No.: <span class="f">{{ $file->srrv_card_number }}</span> &nbsp; Ref.: {{ $file->reference }}</div>

    <div class="sec"><h2>CANCELLATION OF THE SRRV</h2><div class="body">
        <div class="head">I. Mandatory Requirements:</div>
        <div class="line">{!! $box($in('service_request_form')) !!}<b>Accomplished Service Request Form</b></div>
        <div class="line">{!! $box($in('passport_with_srrv')) !!}<b>Passport with SRRV <sup>1</sup> :</b>&nbsp;<span class="small">( Number of passports/documents submitted: <span class="ln f" style="width:60pt;text-align:center;">{{ $in('passport_with_srrv') ? $members : '' }}</span> )</span></div>
        <div class="head">II. Other requirements, depending on circumstance:</div>
        <div class="line">{!! $box($in('valid_passport')) !!}<span><b>Valid (unexpired) Passport</b>, <i>if with downgrading of visa</i> : <span class="small">( Number of passports/documents submitted: <span class="ln f" style="width:40pt;text-align:center;">{{ $in('valid_passport') ? $members : '' }}</span> )</span></span></div>
        <div class="line">{!! $box($in('certificate_of_payment')) !!}<span>Certificate of Payment / Bill of Lading <sup>2</sup>, (<i>If availed Tax-Free Importation and filed for the termination of membership of the Principal within three (3) years from the issuance of the SRRV</i></span></div>
        <div class="head">III. Other Requirements in case of (a) <u>Death</u> of Principal or Spouse or (b) <u>Subrogation</u> by Spouse <sup>3</sup></div>
        <div class="line">{!! $box($in('death_certificate')) !!}Death Certificate</div>
        <div class="line">{!! $box($in('proof_of_incapacity')) !!}<span>Proof of Incapacity<sup>3</sup> (<i>For subrogation by the member-Spouse as Principal member other than due to death of principal</i>)</span></div>
    </div></div>

    <div class="sec"><h2>WITHDRAWAL OF VISA DEPOSIT UPON TERMINATION OF MEMBERSHIP OF THE PRINCIPAL</h2><div class="body">
        <div class="head">I. Mandatory Requirements</div>
        <div class="line">{!! $box($in('letter_of_intent_bank')) !!}<span>Service Request Form / Letter of Intent with <u>Complete Bank Details</u> <sup>4</sup></span></div>
        <div class="head">II. Other Requirements in case of (i) Death of the Principal or (ii) Subrogation due to Death of Principal</div>
        <div class="line">{!! $box($in('claimant_ids')) !!}A. Valid proof of Identification of Claimants</div>
        <div class="line">{!! $box($in('estate_tax')) !!}<span>B. Settlement of Estate Tax<br>&#10148; BIR Form 1904 (<i>if filed within one year of death</i>) or<br>&#10148; BIR Form 2313/eCAR (<i>if filed after a year from date of death</i>)</span></div>
        <div class="line">{!! $box($in('letters_testamentary') || ($in('proof_of_relationship') && $in('self_adjudication') && $in('affidavit_of_publication'))) !!}C. Legal Basis to Transfer Visa Deposit to Claimant:</div>
        <div class="line sub">{!! $box($testate) !!}C1. If Principal has a Last Will &amp; Testament (<i>Principal Retiree died Testate</i>):</div>
        <div class="line sub2">{!! $box($in('letters_testamentary')) !!}Letters of Testamentary / Administration or Court Order</div>
        <div class="line sub">{!! $box($intestate) !!}C2. If Principal died without leaving a Last Will (<i>Principal Retiree died Intestate</i>):</div>
        <div class="line sub2">{!! $box($in('proof_of_relationship')) !!}Proof of relationship</div>
        <div class="line sub2">{!! $box($in('self_adjudication')) !!}Affidavit of Self-Adjudication or Extra Judicial Settlement of the Estate of the Deceased</div>
        <div class="line sub2">{!! $box($in('affidavit_of_publication')) !!}<span>Affidavit of Publication (Refers to <i>the Affidavit of Self-Adjudication or Extra Judicial Settlement</i>)</span></div>
        <div class="head">III. Other documents to be submitted:</div>
        <div class="line">{!! $box($in('quitclaim')) !!}Notarized Affidavit of Quitclaim and Release</div>
    </div></div>

    <div class="sec"><h2>REQUIREMENTS FOR AUTHORIZED REPRESENTATIVES, AGENTS, OR MARKETERS</h2><div class="body">
        <div class="line">{!! $box($in('spa')) !!}<span>Notarized Special Power of Attorney <sup>5</sup></span></div>
        <div class="line">{!! $box($in('representative_id')) !!}Valid proof of identification</div>
    </div></div>

    <div style="border-top:1.4px dashed #000;margin-top:8pt;padding-top:2pt;" class="small"><i style="color:#c00;font-weight:bold;">To be filled out by PRA personnel:</i></div>
    <table class="pra" style="width:100%;border-collapse:collapse;margin-top:2pt;">
        <tr>
            <td style="width:50%;"><div style="text-align:center;">Pre-evaluated by:</div>
                <div class="row" style="display:flex;gap:4pt;margin-top:3pt;"><span>SRRV No. (Principal):</span><span class="ln" style="flex:1;"></span></div>
                <div style="margin-top:3pt;">SRRV Scheme: {!! $box(false) !!}SMILE {!! $box(false) !!}CLASSIC {!! $box(false) !!}MSRD / SRD<br>{!! $box(false) !!}Courtesy / E-Courtesy {!! $box(false) !!}Regular {!! $box(false) !!}Human Touch {!! $box(false) !!}Pre-existing</div>
                <div class="row" style="display:flex;gap:4pt;margin-top:3pt;"><span>ID Valid until:</span><span class="ln" style="flex:1;"></span></div>
                <div style="margin-top:4pt;">Confirmed by: <span style="float:right;">Date:</span></div></td>
            <td rowspan="2"><div style="text-align:center;">Remarks</div></td>
        </tr>
        <tr><td><div style="text-align:center;">Requisite Visa Deposit of Principal</div>
            <div style="margin-top:2pt;">{!! $box(false) !!}<b>Bank Name:</b> ______________ Branch: ______________ Amount: ______________ As of: ____________</div>
            <div style="margin-top:2pt;">{!! $box(false) !!}<b>Invested</b> Visitorial Fee: ______________ &nbsp; {!! $box(false) !!}<b>Not Applicable / No visa deposit</b></div>
            <div style="margin-top:4pt;">Confirmed by: <span style="float:right;">Date:</span></div></td></tr>
        <tr><td colspan="2">Application Accepted by: Officer: ____________________ Date: __________ &nbsp; Date of Transmittal from SO to HO: __________ &nbsp; Date of Receipt of Documents at HO: __________ &nbsp; Transaction No.: __________</td></tr>
    </table>
    <div class="small" style="display:flex;justify-content:space-between;margin-top:4pt;"><span>PAGE 1 of 2</span><span class="code">PRA-SD-FORM-0008 &nbsp;Issue No. 0004 &nbsp;Issue Date July 2025</span></div>
</div>

<div class="sheet">
    <div style="font-weight:bold;">Breakdown of Fees:</div>
    <table class="fees" style="width:80%;margin:3pt auto 0;">
        <tr><th>Fees to be paid</th><th>PRA Service Fee</th><th>Bureau of Immigration Fees</th></tr>
        <tr><td>Cancellation of SRRVisa</td><td><b>US${{ $money($rates['cancellation']['usd']) }}</b> or Peso equivalent (per member)</td><td><b>Php{{ $money($rates['cancellation']['php']) }}</b> (per member)</td></tr>
        <tr><td>Cancellation with Downgrading to Temporary Visitors Visa (59 days)</td><td><b>US${{ $money($rates['downgrading']['usd']) }}</b> or Peso equivalent (per member)</td><td><b>Php{{ $money($rates['downgrading']['php']) }}</b> (per member)</td></tr>
    </table>

    <div style="font-weight:bold;margin-top:8pt;">For payments to be made through LBP:</div>
    <div style="border:0.9px solid #000;padding:4pt 6pt;width:80%;margin:3pt auto 0;" class="small">
        Bank Name: Land Bank of the Philippines<br>Account Name: Philippine Retirement Authority for (Name of the Retiree/SRRV No.)<br>
        <b><u>Dollar Account (US$): 0054 0033 58</u></b><br>Branch Name: Makati cash Center - PCSU #319 Sen. Gil J. Puyat Avenue, Makati City, Philippines<br>Swift Code: TLBPPHMMXXX
        <hr style="border:0;border-top:0.75px dashed #000;">
        Bank Name: Land Bank of the Philippines<br>Account Name: Philippine Retirement Authority for (Name of the Retiree/SRRV No.)<br>
        <b><u>Peso Account (Php.): 0052 105463</u></b><br>Branch Name: Makati cash Center - PCSU #319 Sen. Gil J. Puyat Avenue, Makati City, Philippines
    </div>

    <div style="font-weight:bold;margin-top:8pt;">Instructions:</div>
    <ol class="small" style="margin:2pt 0 0 14pt;padding:0;">
        <li><b>Notarized Affidavit of Loss or Explanation for Non-submission</b> is to be submitted in case of failure to surrender passport with SRRVisa.</li>
        <li>A certified true copy of the <b>Certificate of Payment</b> of the duties and taxes due on the household goods/personal effects to be issued by the Bureau of Customs, or <b>Bill of Lading</b> of the items shipped back to the country of origin.</li>
        <li><b>Exlusive List of Reasons for the allowance of Subrogation:</b> (a) Death of the Principal; (b) Permanent disability of the Principal; (c) Separation of the Spouses, provided that principal shall transfer in favor of the subrogee-spouse the visa deposit and same shall be maintained by the subrogee as his/her "sole account"; (d) Incapacity of the Principal to perform or commit acts with legal and binding effects by reason of: (i) civil interdiction, (ii) being under Guardianship, (iii) insanity, occurence of one or more insanity attacks, anti social personality disorder, epilepsy, drug addiction, chronic alcoholism, etc.</li>
        <li>Must indicate the details of the Principal Retiree's personal bank account such as: Bank Name, Bank Address, Account Number, Account Name, Bank SWIFT Code, Account holder's address in the country where the subject Bank is situated and if applicable, IBAN COde and Ruting Number. Include the same details for Intermediary Banks, if any. If Bank Account given is a local or a Joint Account, an Explanation must be provided.</li>
        <li>For visa deposits maintained at BDO, authorized representatives must use the Special Power of Attorney (SPA) format prescribed by BDO in transacting with the said bank.</li>
    </ol>

    <div style="font-weight:bold;margin-top:8pt;">Reminders:</div>
    <ul class="small" style="margin:2pt 0 0 14pt;padding:0;">
        <li><b>All documents obtained or executed abroad must be Apostilled or Authenticated. Original documents are required to be presented for verification.</b> Agents are encouraged to secure their own copies of documents.</li>
        <li><b><u>If there is a downgrading of SRRV to Temporary Visitor's Visa (TVV)</u>, an Emmigration Exit Clearance (ECC)</b> for each member is required by the Bureau of Immigration to be obtained prior to the departure from the Philippines. ECC is requested at and issued by the Bureau of Immigration</li>
        <li>For cancellation requests filed without Downgrading of visa, notwithstanding the retiree-member's presence in the Philippines, a valid proof of planned departure (e.g. flight ticket) is required to be submitted.</li>
        <li>The processing of the withdrawal of visa deposit is subject to strict compliance with the bank's rules and regulations, law on succession, relevant BIR memorandum circulars, and the Rules of Court. Banks may require additional documents from the retiree-members or their respective agents. Coordinate with the depository bank for their rules and requirements.</li>
        <li><b>Other requirements may be required as proof or support to the documents required herein.</b></li>
        <li><b>Valid PRA ID Cards are to be surrendered.</b></li>
    </ul>

    <div style="border-top:1.4px dashed #000;margin-top:10pt;padding-top:2pt;" class="small"><i style="color:#c00;font-weight:bold;">To be filled out by PRA personnel:</i></div>
    <div style="border:0.9px dashed #000;padding:5pt 8pt;">
        <div style="display:flex;justify-content:space-between;gap:12pt;">
            <div style="flex:1;">
                <div>Please issue Official Receipt in favor of (<b><i>Name &amp; SRRV Number of Principal</i></b>):</div>
                <div style="display:flex;gap:4pt;margin-top:3pt;"><span style="width:40pt;">Name :</span><span class="ln f" style="flex:1;">{{ $file->retiree_name }}</span></div>
                <div style="display:flex;gap:4pt;margin-top:3pt;"><span style="width:40pt;">SRRV No.:</span><span class="ln f" style="flex:1;">{{ $file->srrv_card_number }}</span></div>
            </div>
            <div style="width:150pt;" class="small">OPS issued by: <span class="ln" style="width:80pt;"></span><br>Date: <span class="ln" style="width:100pt;"></span><br>Exchange Rate: <span class="ln" style="width:70pt;"></span></div>
        </div>
        <table class="fees" style="margin-top:5pt;">
            <tr><th style="width:34%;">Account</th><th>SRRV Nos. / Particulars</th><th style="width:16%;">US Dollar ($)</th><th style="width:16%;">Philippine Peso (&#8369;)</th></tr>
            <tr><td>{!! $box(! $downgrade) !!}<b>PRA Service Fee (Cancellation)</b></td><td class="f">{{ $downgrade ? '' : $members.' member'.($members > 1 ? 's' : '') }}</td><td class="f">{{ $downgrade ? '' : $money($usd) }}</td><td></td></tr>
            <tr><td>{!! $box($downgrade) !!}<b>PRA Service Fee (Downgrading)</b></td><td class="f">{{ $downgrade ? $members.' member'.($members > 1 ? 's' : '') : '' }}</td><td class="f">{{ $downgrade ? $money($usd) : '' }}</td><td></td></tr>
            <tr><td>{!! $box(! $downgrade) !!}<b>Bureau of Immigration Fee (Cancellation)</b></td><td class="f">{{ $downgrade ? '' : $members.' member'.($members > 1 ? 's' : '') }}</td><td></td><td class="f">{{ $downgrade ? '' : $money($php) }}</td></tr>
            <tr><td>{!! $box($downgrade) !!}<b>Bureau of Immigration Fee (Downgrading)</b></td><td class="f">{{ $downgrade ? $members.' member'.($members > 1 ? 's' : '') : '' }}</td><td></td><td class="f">{{ $downgrade ? $money($php) : '' }}</td></tr>
            <tr><td style="height:22pt;">{!! $box(false) !!}<b>Other Fees/Arrears:</b></td><td></td><td></td><td></td></tr>
            <tr><td colspan="2" style="text-align:center;"><b>TOTAL</b></td><td class="f">$ {{ $money($usd) }}</td><td class="f">&#8369; {{ $money($php) }}</td></tr>
        </table>
    </div>
    <div class="small" style="display:flex;justify-content:space-between;margin-top:4pt;"><span>PAGE 2 of 2</span><span class="code">PRA-SD-FORM-0008 &nbsp;Issue No. 0004 &nbsp;Issue Date July 2025</span></div>
</div>

</body>
</html>
