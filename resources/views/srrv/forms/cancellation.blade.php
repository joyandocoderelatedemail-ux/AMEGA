@php
    use App\Models\SrrvServiceRequest;
    use App\Support\SrrvForms;

    /**
     * The PRA SRRV Cancellation Request Form (Termination of Membership), PRA-SD-FORM-0001, Issue 0003, July 2024,
     * on A4, filled from a termination request: the members (the principal, then the dependents on the linked SRRV
     * file, as many as the request covers), where they are, cancellation or downgrading, subrogation, and the bank
     * account for the visa deposit. Page 2, the exit survey, is the retiree's own. The PRA's box is left blank.
     */
    $a = $application;
    [$lastName, $firstName, $middleName] = $name;
    $principal = trim(collect([$firstName, $middleName, $lastName])->filter()->implode(' ')) ?: $file->retiree_name;
    $members = max(1, (int) $file->detail('members', 1));
    $dependents = collect(SrrvForms::dependents($a))->take($members - 1);
    $rows = ['principal' => 'Principal', 'spouse' => 'Spouse', 'child_1' => 'Child 1', 'child_2' => 'Child 2', 'child_3' => 'Child 3', 'child_4' => 'Child 4'];
    $location = $file->detail('location');
    $downgrade = (bool) $file->detail('with_downgrading');
    $withdraw = (bool) $file->detail('withdraw_deposit');
    $subrogation = $file->detail('reason') === 'subrogation';
    $ground = SrrvServiceRequest::SUBROGATION_GROUNDS[$file->detail('subrogation_ground')] ?? ($subrogation ? 'Permanent disability, incapacity or separation' : null);
    $currency = $file->detail('bank_currency');
    $bank = fn (string $field) => $withdraw ? $file->detail($field) : null;
    $addressLocal = $file->detail('address_local') ?? $d('primary_address') ?? $d('address_local');
    $addressAbroad = $d('home_address') ?? $d('address_abroad');
    $box = fn (bool $on) => '<span class="tick">'.($on ? '&#10003;' : '').'</span>';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SRRV Cancellation Request Form - {{ $file->retiree_name }}</title>
    @include('srrv.forms._base')
    <style>
        .sheet { padding: 24pt 38pt 0 38pt; font-family: Calibri, Carlito, Arial, sans-serif; font-size: 8.4pt; }
        .frame { border: 1.2px solid #000; padding: 5pt 8pt; }
        .row { display: flex; align-items: flex-end; gap: 6pt; margin-top: 4pt; }
        .row .ln { flex: 1; }
        .members td { padding: 3pt 4pt; vertical-align: bottom; }
        .members th { font-weight: normal; font-size: 7.6pt; text-align: center; padding-bottom: 2pt; }
        .tick { width: 10pt; height: 10pt; }
        .small { font-size: 6.6pt; }
        .bank .row { margin-top: 5pt; }
        .bank .row > span:first-child { width: 170pt; flex: none; }
        .foot { font-size: 6.4pt; font-style: italic; border-top: 0.75px dashed #000; margin-top: 10pt; padding-top: 4pt; }
        .survey .reason { margin-top: 3pt; display: flex; align-items: flex-start; font-weight: bold; }
        .answer { border: 0.9px solid #000; min-height: 34pt; margin: 3pt 0 8pt 18pt; }
    </style>
</head>
<body>

<div class="toolbar">
    <button type="button" onclick="window.print()">Print form</button>
    @foreach ($links as [$linkLabel, $linkUrl])
        <a class="ghost" href="{{ $linkUrl }}">{{ $linkLabel }}</a>
    @endforeach
    <span class="hint">A4, no margins, 100% scale. Two pages: the exit survey on page 2 is for the retiree.</span>
</div>

<div class="sheet">
    <div style="text-align:center;line-height:1.3;">PHILIPPINE RETIREMENT AUTHORITY<br><b>SRRV CANCELLATION REQUEST FORM<br>(TERMINATION OF MEMBERSHIP)</b></div>
    <p class="small" style="margin:6pt 0 4pt;">Mark the box with a check mark [ &#10003; ] and fill-out all necessary information. Mark the box with an X-mark [ X ] or "N/A", if not applicable or not requested.</p>

    <div class="frame">
        <table class="members" style="width:100%;border-collapse:collapse;">
            <tr><th></th><th>SRRV No.</th><th>Name</th><th colspan="2">Retiree is in:</th><th>Cancellation<br>of SRRV</th><th>Downgrade<br>(TVV <sup>1</sup>)</th></tr>
            @foreach ($rows as $key => $label)
                @php
                    $listed = $key === 'principal' || $dependents->has($key);
                    $memberName = $key === 'principal' ? $principal : $dependents->get($key);
                @endphp
                <tr>
                    <td style="width:46pt;">{{ $label }}</td>
                    <td style="width:96pt;"><span class="ln f" style="width:100%;font-size:7.6pt;white-space:nowrap;">{{ $key === 'principal' ? $file->srrv_card_number : '' }}</span></td>
                    <td><span class="ln f" style="width:100%;">{{ $memberName }}</span></td>
                    <td style="width:62pt;" class="small">{!! $box($listed && $location === 'philippines') !!}Philippines</td>
                    <td style="width:52pt;" class="small">{!! $box($listed && $location === 'abroad') !!}Abroad</td>
                    <td style="width:52pt;text-align:center;">{!! $box($listed) !!}</td>
                    <td style="width:44pt;text-align:center;">{!! $box($listed && $downgrade) !!}</td>
                </tr>
            @endforeach
        </table>
        <div class="row" style="margin-top:6pt;"><span>{!! $box($subrogation) !!}<b>Subrogation <sup>2</sup></b> due to:</span><span class="ln f">{{ $subrogation ? $ground : '' }}</span></div>
    </div>

    <div class="frame" style="border-top:0;">
        <div>Relative to the above-stated request, I/we subsequently pray for the :</div>
        <div style="margin-top:4pt;">{!! $box($withdraw) !!}<b>Transfer of the visa deposit</b> to the Bank Account with the following details:</div>
        <div class="bank" style="padding-left:22pt;">
            <div class="row"><span>Account Name</span><span class="ln f">{{ $bank('bank_account_name') }}</span></div>
            <div class="row"><span>Account Number</span><span class="ln f">{{ $bank('bank_account_number') }}</span>
                <span style="flex:none;">{!! $box($withdraw && $currency === 'usd') !!}Dollar (US$) &nbsp;{!! $box($withdraw && $currency === 'php') !!}Peso (Php)</span></div>
            <div class="row"><span>Bank Name</span><span class="ln f">{{ $bank('bank_name') }}</span></div>
            <div class="row"><span>Bank Branch</span><span class="ln f">{{ $bank('bank_branch') }}</span></div>
            <div class="row"><span>Bank Address</span><span class="ln f">{{ $bank('bank_address') }}</span></div>
            <div class="row"><span>Bank SWIFT Code <span class="small">(if Bank is located abroad)</span></span><span class="ln f">{{ $bank('bank_swift') }}</span></div>
            <div class="row"><span>IBAN Code <span class="small">(if applicable)</span></span><span class="ln f">{{ $bank('bank_iban') }}</span></div>
            <div class="row"><span>Routing No. <span class="small">(if applicable)</span></span><span class="ln f">{{ $bank('bank_routing') }}</span></div>
            <div class="row"><span>Justification <span class="small">(if Local / Joint Account)</span></span><span class="ln f">{{ $bank('bank_justification') }}</span></div>
            <div class="row small"><span style="width:auto;">Note: Kindly supply the same information for Intermediary bank, if applicable.</span><span class="ln f" style="font-size:7pt;">{{ $bank('bank_details') }}</span></div>
        </div>
        <div style="margin-top:5pt;">{!! $box(false) !!}<b>For Subrogation:</b> &nbsp; {!! $box(false) !!}Update (for deposit maintained at DBP) &nbsp; {!! $box(false) !!}Change of Account Name (for private Accredited Banks)</div>
        <div style="margin-top:4pt;">{!! $box(false) !!}<b>Cancellation of the PRA restriction</b> annotated in the property Title in lieu of the visa deposit which was converted into active investment.</div>
        <div style="margin-top:4pt;">{!! $box(! $withdraw) !!}<b>Not applicable</b> / Reserved for future transactions</div>
    </div>

    <p style="text-align:center;margin:10pt 10pt 22pt;">I signify that the information provided above are true and genuine, with no intention to defraud the government or other parties. I undertake to inform within a reasonable amount of time the Philippine Retirement Authority of any changes therein and it is further understood that such may result into a prolonged processing time, or in certain cases, toll the processing of the same.</p>
    <div style="text-align:center;"><span class="ln" style="width:300pt;"></span><br>Name &amp; signature of Retiree-member or Authorized Representative / Date Signed</div>

    <div style="display:flex;gap:16pt;margin-top:14pt;align-items:flex-start;">
        <div style="flex:1;">
            <div class="row"><span style="width:110pt;">Address of Retiree (local)</span><span class="ln f">{{ $addressLocal }}</span></div>
            <div class="row"><span style="width:110pt;">Address (abroad)</span><span class="ln f">{{ $addressAbroad }}</span></div>
            <div class="row"><span style="width:110pt;">Contact Nos.</span><span class="ln f">{{ $file->retiree_phone ?: $a?->retiree_phone }}</span></div>
            <div class="row"><span style="width:110pt;">Email Address</span><span class="ln f" style="text-transform:none;">{{ $file->retiree_email ?: $a?->retiree_email }}</span></div>
            <div class="row"><span style="width:110pt;">Relationship to Principal<br><span class="small">(If not filled-out by the Principal)</span></span><span class="ln"></span></div>
        </div>
        <div style="width:170pt;border:0.9px solid #000;font-size:7pt;">
            <div style="background:#d9d9d9;text-align:center;font-style:italic;color:#b00;padding:2pt;">To be filled-out by PRA personnel only</div>
            <div style="padding:3pt 5pt;">{!! $box(false) !!}Personal Appearance<br>{!! $box(false) !!}Filed online / via courier<br>{!! $box(false) !!}Filed thru an Authorized Agent</div>
            <div style="border-top:0.75px solid #000;padding:3pt 5pt;">Received by:<div class="row"><span>Officer:</span><span class="ln"></span></div><div class="row"><span>Date received:</span><span class="ln"></span></div><div class="row"><span>Transaction #:</span><span class="ln"></span></div></div>
        </div>
    </div>

    <div class="foot">
        <sup>1</sup> Downgrading to Temporary Visitor's Visa (TVV) under Section 9(a) of the Immigration Act of 1940 is required for those who are in the Philippines upon cancellation of the SRRV to avoid being tagged as an illegal Alien<br>
        <sup>2</sup> Under EO 1037 and its Implementing Rules &amp; Regulation, and Memorandum Circulars, Subrogation to the rights of the Principal is allowed in the following cases: (1) Death of Principal; (2) Permanent disability; (3) Incapactity of the Principal due to (a) Civil Interdiction, (b) Being under Guardianship, or (c) Insanity; (4) Separation of spouses provided that the former Principal shall transfer in favor of the subrogated spouse his/her visa deposit ad shall be maintained by the latter as his/her 'sole account'.
    </div>
    <div class="small" style="display:flex;justify-content:space-between;margin-top:6pt;"><span>PAGE 1 of 2</span><span>PRA-SD-FORM-0001 &nbsp;Issue No. 0003 &nbsp;Issue Date July 2024</span></div>
</div>

<div class="sheet survey">
    <div style="text-align:center;font-weight:bold;font-size:10pt;">EXIT SURVEY</div>
    <p>We appreciate your patience to answer this questionaire completely. Let us know how we can be of better service.</p>
    <p style="font-weight:bold;margin-top:8pt;">REASONS FOR TERMINATION OF MEMBERSHIP</p>
    @foreach ([
        'Death of Principal or of the Dependent-member', 'Relocate/Migrate to another country (exluding home country)',
        'Adjustment / Acclimatization-related difficulties (Community-related, cultural, weather, language, etc).', 'Health / Medical-related reasons',
        'Financial / Economic issues', 'Marriage to a Filipino citizen (Immigrant Visa by Marriage (13A))',
        'Convert to Another Philippine Visa. (e.g. Quota, Employment, Investors, Student Type, Special, etc) of Visa: __________________',
        'Naturalized / Reacquired Filipino Citizenship', 'Study / Education other than in the Philippines', 'Employment or Business-related reasons',
        'Travelling and mobility issues', 'Cessation of legal ties with Principal (e.g. Divorce, Legal Separation, Annulment of Marriage)',
        'Re-application (e.g. Change SRRV Scheme, Replacement of Member)', 'Prefer not to disclose', 'Program- / Service-related Issues',
        'With Deportation Order from the B.I. or Court / Black-listed / Undesirable Alien', 'Due to COVID-19 (Pandemic-induced)',
    ] as $survey)
        {{-- Only a death is known from the file; the rest is the retiree's to answer. --}}
        <div class="reason">{!! $box($loop->first && $file->detail('reason') === 'death') !!}{{ $survey }}</div>
    @endforeach
    <div class="reason">{!! $box(false) !!}Change in retirement plans (e.g. return to/reside in home country for good; changes in personal circumstances, family reasons, emergencies, etc.) (Kindly expound reason below)</div>
    <div class="answer"></div>
    <div class="reason">{!! $box(false) !!}Others (Kindly expound)</div>
    <div class="answer"></div>
    <p style="font-weight:bold;margin-top:8pt;">TELL US ABOUT YOUR EXPERIENCE?</p>
    @foreach ([
        ['1. How was your experience living in the Philippines as a retirement destination or as a second home? If answered \'Unsatisfactory\', please elaborate why.', ['Excellent', 'Great', 'Fair', 'Unsatisfactory']],
        ['2. Would you recommend the SRRV to those who plan to stay long-term in the Philippines? If answered \'Undecided\', please elaborate why.', ['Definitely Yes', 'Yes', 'Undecided', 'No']],
        ['3. Do you find the SRRV helpful, relevant or convenient during your stay in the Philippines? If answered \'Undecided\', please elaborate why.', ['Definitely Yes', 'Yes', 'Undecided', 'No']],
    ] as [$question, $answers])
        <div style="display:flex;justify-content:space-between;gap:10pt;margin-top:6pt;"><span>{{ $question }}</span><span class="small" style="white-space:nowrap;">@foreach ($answers as $answer){!! $box(false) !!}{{ $answer }} &nbsp;@endforeach</span></div>
        <div class="answer" style="margin-left:0;"></div>
    @endforeach
    <div>4. Any other comments or suggestions to improve the program / benefits / services?</div>
    <div class="answer" style="margin-left:0;min-height:50pt;"></div>
    <div class="small" style="display:flex;justify-content:space-between;margin-top:6pt;"><span>PAGE 2 of 2</span><span>PRA-SD-FORM-0001 &nbsp;Issue No. 0003 &nbsp;Issue Date July 2024</span></div>
</div>

</body>
</html>
