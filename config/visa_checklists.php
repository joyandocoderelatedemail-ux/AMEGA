<?php

/**
 * Document checklists for the Non-Immigrant flow, transcribed from the counter's
 * per-country checklist sheets (ORIG and COPY columns). Keys are the destination
 * names on the fee schedule; each destination has one or more variants.
 *
 * A variant is split into sections:
 *  - applicant (and the US "to start the application" part) gate the Receiving
 *    Documents step: every row must be received (original or copy ticked),
 *    except rows marked `optional`, and a `group` needs at least one of its items.
 *  - minor gates only for an applicant under 18.
 *  - sponsor / inviter is ticked off but never gates, since not every file has one.
 *
 * Row ids are unique per owner (applicant rows and minor rows share one namespace,
 * sponsor rows use the sp_ prefix). `doc` ties a row to an upload type, so an
 * uploaded passport scan counts as the passport copy being received.
 */
$r = fn (string $id, string $label, array $o = []): array => ['id' => $id, 'label' => $label] + $o;
$g = fn (string $id, string $label, array $items, array $o = []): array => ['id' => $id, 'label' => $label, 'items' => $items] + $o;

// ---- Applicant rows, shared across sheets --------------------------------------------------
$origPassport = $r('orig_passport', 'Original current and old passport');
$passportCopy = $r('passport_copy', 'Copy of passport: bio page and all used pages with amendments, visas and entry/exit stamps (current and old)', ['doc' => 'passport_scan']);
$photos = $r('photos', '2 pcs passport-sized photo (colored / white background)');
$photos2x2 = $r('photos', '2 pcs 2x2 photo (colored / white background)');
$formAmega = $r('app_form', 'Application form c/o Amega');
$form = $r('app_form', 'Application form');
$psaBirth = $r('psa_birth', 'PSA birth certificate, issued within a year (late registered: baptismal certificate and Form 137)');
$psaMarriage = $r('psa_marriage', 'PSA marriage certificate, issued within a year', ['optional' => true]);
$prevVisa = $r('prev_visa', 'Copy of previous visa (if any)', ['optional' => true]);
$govId = $r('gov_id', 'Government ID');
$itinerary = $r('itinerary', 'Daily itinerary');
$flightHotel = $r('flight_hotel', 'Flight reservation and hotel accommodation');
$coverLetter = $r('cover_letter', 'Cover letter');
$prcId = $r('prc_id', 'PRC ID', ['optional' => true]);

// Proof of income / financial support: any one of these will do, for the applicant
$income = fn (string $id, string $label, string $bank, bool $bankStatementsRow = true): array => $g($id, $label, [
    $r('bank_cert', $bank),
    $r('employment_cert', 'Employment certification'),
    $r('pay_slip', 'Pay slip'),
    $r('itr', 'Income tax return'),
    $r('leave_of_absence', 'Leave of absence'),
    $r('company_id', 'Company ID'),
    $r('company_profile', 'Company profile (business)'),
    $r('business_reg', 'Business registration (Mayors permit, DTI, Brgy. clearance)'),
]);

$minor = [
    $r('minor_school', 'School registration'),
    $r('minor_baptismal', 'Certificate of baptismal'),
    $r('minor_letter', 'Letter of explanation to support travel'),
];

// ---- Sponsor / inviter rows ----------------------------------------------------------------
$spPassport = $r('sp_passport', 'Copy of passport: bio page and all used pages with amendments, visas and entry/exit stamps');
$spInvitation = $r('sp_invitation', 'Invitation letter');
$spGuarantee = $r('sp_guarantee', 'Guarantee letter');
$spObligation = $r('sp_obligation', 'Formal obligation');
$spIncome = fn (string $bank = 'Bank certification with bank statements for the past 6 months'): array => $g('sp_income', 'Proof of income', [
    $r('sp_bank_cert', $bank),
    $r('sp_employment_cert', 'Employment certification'),
    $r('sp_company_profile', 'Company profile (business)'),
    $r('sp_business_reg', 'Business registration (Mayors permit, DTI, Brgy. clearance)'),
    $r('sp_itr', 'Income tax return'),
]);
$spRelationshipDocs = $r('sp_relationship_docs', 'PSA birth certificate / marriage certificate (to prove the relationship), if any', ['optional' => true]);
$spRelationship = $g('sp_relationship', 'Proof of relationship with sponsor', [
    $r('sp_rel_pictures', 'Pictures'),
    $r('sp_rel_conversation', 'Conversation'),
    $r('sp_rel_remittances', 'Remittances'),
]);

/**
 * Assemble a variant from its rows.
 *
 * @param  list<array<string, mixed>>  $applicant
 * @param  list<array<string, mixed>>  $sponsor
 */
$variant = fn (string $label, string $purpose, array $applicant, array $sponsor, ?array $minorRows = null, ?string $note = null, array $extra = []): array => [
    'label' => $label,
    'purpose' => $purpose,
    'note' => $note,
    'sections' => array_values(array_filter([
        ['key' => 'applicant', 'label' => 'For applicant', 'owner' => 'applicant', 'gating' => true, 'rows' => $applicant],
        ...$extra,
        $minorRows ? ['key' => 'minor', 'label' => 'For a minor applicant', 'owner' => 'applicant', 'gating' => 'minor', 'rows' => $minorRows] : null,
        ['key' => 'sponsor', 'label' => 'For sponsor / inviter', 'owner' => 'sponsor', 'gating' => false, 'rows' => $sponsor],
    ])),
];

$checklists = [
    // Japan Temporary Visitor Visa Requirements Flow (December 2026): the core baseline documents, then one of the
    // four tracks (Track 2 split into a sponsor in the Philippines and in Japan). Its own flow is in config/visa_flows.php.
    'Japan' => (function () use ($r, $variant, $minor): array {
        $core = [
            $r('passport_copy', 'Philippine passport and bio-page photocopy', ['doc' => 'passport_scan']),
            $r('form_amega', 'Accomplished visa application form'),
            $r('photos', '2 pcs passport visa photo (4.5 cm × 3.5 cm)'),
            $r('psa_birth', 'PSA birth certificate and PSA authorization letter'),
            $r('psa_marriage', 'PSA marriage certificate, if married', ['optional' => true]),
            $r('itinerary', 'Schedule of stay (Japan travel itinerary)'),
        ];
        // Who is invited by someone in Japan may shoulder part of the trip: their own funds are then needed too.
        $partly = [
            $r('bank_cert', "Applicant's bank certificate, if the applicant shoulders part of the trip", ['optional' => true]),
            $r('itr', "Applicant's latest ITR, if the applicant shoulders part of the trip", ['optional' => true]),
        ];
        $jpFinancial = $r('sp_financial', "Sponsor's financial proof in Japan (Shotoku-shomeisho, Nozei-shomeisho, or bank certificate)");
        $note = 'Fees PHP 3,500 (service fee of Amega; appointment fee excluded). A Letter of Guarantee is needed only when a guarantor undertakes its commitments. Follow the latest Embassy of Japan and Japan Visa Application Centre instructions; complete documents do not guarantee approval.';

        return [
            // Track 1. The key of the earlier Tourist list, so a file opened on it keeps its checklist.
            'japan_tourist' => $variant('Tourist – Self-Funded', 'tourist', [
                ...$core,
                $r('bank_cert', 'Original bank certificate (with 6-month ADB or 6 months bank statements)'),
                $r('itr', 'Latest Income Tax Return (BIR Form 2316 or 1701)'),
                $r('employment_cert', "Certificate of Employment (COE), or DTI / SEC business registration and Mayor's Permit"),
            ], [], $minor, $note),
            // Track 2A.
            'japan_sponsor_ph' => $variant('With Sponsor in the Philippines', 'tourist', $core, [
                $r('sp_guarantee', 'Letter of Guarantee'),
                $r('sp_relationship', 'Proof of relationship (PSA birth / marriage certificates)'),
                $r('sp_bank_cert', "Sponsor's original bank certificate (with 6-month ADB or 6 months bank statements)"),
                $r('sp_itr', "Sponsor's latest ITR (BIR Form 2316 or 1701)"),
                $r('sp_passport', "Sponsor's valid ID / passport bio-page photocopy"),
            ], $minor, $note),
            // Track 2B.
            'japan_sponsor_japan' => $variant('Visit Friends – Sponsor / Friend in Japan', 'family', $core, [
                $r('sp_invitation', 'Invitation letter and Letter of Guarantee'),
                $r('sp_relationship', 'Proof of relationship (photos, chat / email logs, remittance receipts, or passport stamps)'),
                $r('sp_residence', "Sponsor's residence certificate (Jumin-hyo)"),
                $r('sp_residence_id', "Sponsor's residence card photocopy, front and back (if non-Japanese)", ['optional' => true]),
                $jpFinancial,
            ], $minor, $note),
            // Track 3. The key of the earlier Visit Relative list.
            'japan_visit_relative' => $variant('Visit Family / Relatives in Japan', 'family', [
                ...$core,
                $r('lineage', 'Complete chain of PSA birth and marriage certificates'),
                ...$partly,
            ], [
                $r('sp_invitation', 'Invitation letter and Letter of Guarantee'),
                $r('sp_residence', 'Residence certificate (Jumin-hyo)'),
                $r('sp_koseki', 'Family register (Koseki-tohon) if Japanese, or residence card photocopy if non-Japanese'),
                $r('sp_financial', 'Financial proof of the guarantor in Japan (Shotoku-shomeisho, Nozei-shomeisho, or bank certificate)'),
            ], $minor, $note),
            // Track 4. The key of the earlier SOFA Status list.
            'japan_sofa' => $variant('US Military Sponsor in Japan (SOFA Status)', 'family', [
                ...$core,
                $r('relationship', 'Proof of genuine relationship (photos, chat / call / email logs, remittance receipts, passport stamps)'),
                ...$partly,
            ], [
                $r('sp_invitation', 'Invitation letter'),
                $r('sp_guarantee', 'Letter of Guarantee'),
                $r('sp_service', 'Statement of Service / Certificate of Employment'),
                $r('sp_passport', 'Photocopy of US passport (bio-data page and Japan entry / SOFA stamps)'),
                $r('sp_income', 'US tax / income proof (IRS Form 1040, Form W-2, and Leave and Earnings Statement)'),
            ], $minor, $note),
        ];
    })(),

    // Australia Visa Requirements Checklist (December 2026): its own flow is in config/visa_flows.php.
    'Australia' => (function () use ($r, $variant, $minor): array {
        $identity = $r('passport_copy', 'Valid passport bio-data page (plus travel history or previous passports), birth certificate, ID, and name-change documents', ['doc' => 'passport_scan']);
        $returnHome = $r('return_home', "Applicant's personal financial documents, reasons to return home (work / leave, business, family, property / study), and itinerary");
        $note = 'Additional documents may be requested depending on the applicant\'s circumstances and sponsorship details. Supporting and financial records must align with the stated purpose and duration of travel. Complete documentation does not guarantee visa approval.';

        return [
            // The key of the earlier Tourist list, so a file opened on it keeps its checklist.
            'australia_tourist' => $variant('Tourist – Self-Funded', 'tourist', [
                $r('passport_copy', 'Valid passport bio-data page (plus travel history or previous passports)', ['doc' => 'passport_scan']),
                $r('psa_birth', 'Birth certificate, national ID, and name-change documents (e.g. marriage certificate), if applicable'),
                $r('bank_statements', 'Recent personal bank statements (last 3 to 6 months) showing consistent balances and regular income'),
                $r('income', 'Recent payslips, tax records, or term deposit and savings evidence'),
                $r('employer_letter', 'Employer letter confirming position, salary, approved leave, and expected return to work'),
                $r('ties', 'Proof of ties to the Philippines (land title, car registration, deed of sale, family ties, or ongoing commitments)'),
                $r('cover_letter', 'Cover letter explaining the purpose and duration of the visit'),
            ], [], $minor, $note),
            'australia_partner' => $variant('Visit Boyfriend / Fiancée – Sponsored', 'family', [
                $identity,
                $r('relationship', 'Proof of genuine relationship (photos, call / chat logs, travel history, engagement / future plans) and relationship statement'),
                $returnHome,
            ], [
                $r('sp_invitation', 'Sponsor invitation letter stating purpose, length of stay, accommodation, and financial support details'),
                $r('sp_status', "Proof of the sponsor's Australian citizenship or permanent residency (passport, citizenship certificate, or visa) and photo ID"),
                $r('sp_financial', "Sponsor's financial capacity proof (bank statements, payslips, or tax records) and residential address proof"),
            ], $minor, $note),
            // The key of the earlier Business list (it also picks Australia's business visa form).
            'australia_business' => $variant('Self-Employed / Business Owner', 'business', [
                $identity,
                $r('business_reg', 'Business registration certificate or permit, registration papers, tax registration or income tax returns, and licenses'),
                $r('business_finance', 'Recent business and personal bank statements, financial statements or audited accounts, and operation records'),
                $r('business_letter', 'Letter explaining role in the business, business continuity while away, return plans, and family or property ties'),
                $r('itinerary', 'Planned travel itinerary, accommodation bookings or host invitation letter, and cover letter'),
            ], [], null, $note),
            'australia_visit_relative' => $variant('Visiting Relative – Sponsored by Family', 'family', [
                $identity,
                $r('relationship', 'Proof of family relationship (birth certificates, marriage certificates, family records, or photos)'),
                $returnHome,
            ], [
                $r('sp_invitation', "Relative's invitation letter stating purpose, length of stay, accommodation, and financial support details"),
                $r('sp_status', "Proof of the relative's Australian citizenship or permanent residency (passport, citizenship certificate, or visa) and photo ID"),
                $r('sp_financial', "Relative's financial capacity proof (bank statements, payslips, or tax records) and residential address proof"),
            ], $minor, $note),
        ];
    })(),

    // Canada Visa Document Checklist (November 2026): its own flow is in config/visa_flows.php.
    'Canada' => (function () use ($r, $variant): array {
        $opt = ['optional' => true];
        $base = [
            $r('passport_copy', 'Valid passport: bio-data page and pages with visa stamps', ['doc' => 'passport_scan']),
            $r('prev_passport', 'Previous passport, if available', $opt),
            $r('photos', 'Passport-size photograph'),
            $r('psa_birth', 'Birth certificate'),
            $r('psa_marriage', 'Marriage certificate, if married', $opt),
            $r('gov_id', 'National ID or government-issued ID'),
        ];
        // Additional requirements: students and senior citizens (a minor's are in their own section).
        $additional = [
            $r('student_enrollment', 'Student: Certificate of Enrollment', $opt),
            $r('student_id', 'Student: copy of School ID', $opt),
            $r('senior_id', 'Senior Citizen: Senior Citizen ID', $opt),
            $r('pension', 'Senior Citizen: pension statement, if applicable', $opt),
        ];
        $selfFunded = [
            ...$base,
            $r('bank_statements', 'Bank statements for the past 6 months'),
            $r('bank_cert', 'Updated bank certificate'),
            $r('employment_cert', 'Certificate of Employment (COE), if employed', $opt),
            $r('leave', 'Approved leave of absence, if employed', $opt),
            $r('itr', 'Latest ITR, if available', $opt),
            $r('business_reg', 'Business registration and business permit, if business owner', $opt),
            $r('ties', 'Proof of property ownership or other ties to the Philippines'),
            $r('cover_letter', 'Personal cover letter explaining the purpose of travel'),
            $r('itinerary', 'Proposed travel itinerary and accommodation details'),
            ...$additional,
        ];
        $sponsored = [
            ...$base,
            $r('bank_statements', 'Bank statements and bank certificate, if available', $opt),
            $r('employment_cert', 'COE and approved leave, if employed', $opt),
            $r('itr', 'Latest ITR, if available', $opt),
            $r('business_reg', 'Business registration, if business owner', $opt),
            $r('ties', 'Proof of ties to the Philippines'),
            $r('cover_letter', 'Personal cover letter'),
            ...$additional,
        ];
        $business = [
            ...$base,
            $r('employment_cert', 'Certificate of Employment (COE)'),
            $r('company_id', 'Company ID'),
            $r('travel_authorization', 'Approved business travel authorization'),
            $r('itr', 'Latest ITR, if available', $opt),
            $r('bank_statements', 'Personal bank statements, if applicable', $opt),
            $r('cover_letter', 'Business travel cover letter'),
            $r('itinerary', 'Proposed business travel itinerary'),
            ...$additional,
        ];
        // The sponsor's income proof, for a sponsored tourist and a sponsoring inviter.
        $sponsorIncome = [
            $r('sp_employment_cert', 'COE or employment confirmation, if employed', $opt),
            $r('sp_payslips', 'Recent payslips, if available', $opt),
            $r('sp_noa', 'Latest Notice of Assessment (NOA), if available', $opt),
            $r('sp_business_reg', 'Business registration, if self-employed', $opt),
            $r('sp_bank_statements', 'Bank statements for the past 6 months'),
        ];
        $sponsor = [
            $r('sp_passport', "Sponsor's passport or valid government-issued ID"),
            $r('sp_status', 'Proof of legal status in Canada, if applicable', $opt),
            $r('sp_letter', 'Sponsorship letter'),
            ...$sponsorIncome,
            $r('sp_relationship', 'Proof of relationship, if applicable', $opt),
            $r('sp_address', 'Proof of residential address in Canada, if applicable', $opt),
        ];
        $inviter = [
            $r('sp_invitation', 'Invitation letter'),
            $r('sp_passport', 'Copy of Canadian passport or valid identification'),
            $r('sp_status', 'Proof of legal status in Canada'),
            $r('sp_address', 'Proof of residential address in Canada'),
            $r('sp_relationship', 'Proof of relationship, if visiting a relative', $opt),
            $r('sp_contact', "Inviter's contact details"),
        ];
        $inviterSponsor = [
            $r('sp_invitation', 'Invitation and sponsorship letter'),
            $r('sp_passport', 'Copy of passport or government-issued ID'),
            $r('sp_status', 'Proof of legal status in Canada'),
            $r('sp_address', 'Proof of residential address in Canada'),
            $r('sp_relationship', 'Proof of relationship, if applicable', $opt),
            ...$sponsorIncome,
            $r('sp_financial', 'Proof of financial capacity'),
        ];
        // Business: the Philippine employer's documents, then the Canadian company's.
        $companies = [
            $r('sp_company_letter', 'Philippine employer: company sponsorship letter'),
            $r('sp_company_reg', 'Philippine employer: company registration (SEC / DTI, as applicable)'),
            $r('sp_company_permit', 'Philippine employer: business permit, if applicable', $opt),
            $r('sp_company_profile', 'Philippine employer: company profile, if available', $opt),
            $r('sp_position', "Philippine employer: confirmation of the applicant's position and employment"),
            $r('sp_expenses', 'Philippine employer: details of expenses covered by the company'),
            $r('sp_invitation', 'Canadian company: official business invitation letter'),
            $r('sp_ca_registration', 'Canadian company: company registration or business profile, if available', $opt),
            $r('sp_ca_contact', 'Canadian company: address and contact details'),
            $r('sp_ca_rep', 'Canadian company: name and identification of the company representative'),
            $r('sp_ca_purpose', 'Canadian company: purpose and schedule of the business visit'),
            $r('sp_ca_expenses', 'Canadian company: details of expenses it covers, if applicable', $opt),
        ];
        $minor = [
            $r('minor_birth', 'Birth certificate'),
            $r('minor_parents_id', "Parents' valid identification"),
            $r('minor_consent', 'Parental consent, if applicable', $opt),
        ];
        $note = 'All documents must be submitted as clear and readable scanned copies. Documents marked "if applicable" are required only when relevant. Additional documents may be requested depending on the applicant\'s circumstances. Check final requirements against the latest official IRCC instructions and personalized document checklist. Submission does not guarantee visa approval.';

        return [
            // The key of the earlier single Canada list, so a file opened on it keeps its checklist.
            'canada_tourist' => $variant('Tourist Visa – Self-Funded', 'tourist', $selfFunded, [], $minor, $note),
            'canada_tourist_sponsored' => $variant('Tourist Visa – Sponsored', 'tourist', $sponsored, $sponsor, $minor, $note),
            'canada_visit_relatives' => $variant('Visiting Friends / Relatives – Self-Funded', 'family', $selfFunded, $inviter, $minor, $note),
            'canada_visit_relatives_sponsored' => $variant('Visiting Friends / Relatives – Sponsored', 'family', $sponsored, $inviterSponsor, $minor, $note),
            'canada_business' => $variant('Business Visa – Company Sponsored', 'business', $business, $companies, null, $note),
        ];
    })(),

    // UAE Visa Application Flow and Checklist (November 2026): its own flow is in config/visa_flows.php.
    'United Arab Emirates' => (function () use ($r, $variant): array {
        $applicant = fn (bool $hotelIfApplicable) => [
            $r('passport_copy', 'Clear scanned copy of passport', ['doc' => 'passport_scan']),
            $r('prev_visa', 'Previous UAE visa, if any', ['optional' => true]),
            $r('photos', '1 passport-size photo (white background)'),
            $r('employment_cert', 'COE, if employed', ['optional' => true]),
            $r('itr', 'ITR Form 2316 or 1701, if applicable', ['optional' => true]),
            $r('bir_2303', 'BIR Form 2303, if business owner', ['optional' => true]),
            $r('business_permit', "Business Permit / Mayor's Permit, if business owner", ['optional' => true]),
            $r('hotel', $hotelIfApplicable ? 'Hotel accommodation, if applicable' : 'Hotel accommodation', $hotelIfApplicable ? ['optional' => true] : []),
            $r('flight', 'Round-trip flight ticket'),
            $r('psa_birth', 'Birth certificate'),
            $r('bank_statements', 'Bank statements for the past 6 months'),
        ];
        $note = 'All documents must be submitted as clear scanned copies. Additional documents may be required depending on the applicant\'s circumstances or upon request.';

        return [
            'uae_tourist' => $variant('Tourist Visa', 'tourist', $applicant(false), [], null, $note),
            'uae_visit_relatives' => $variant('Visiting Relatives / Friends', 'family', $applicant(true), [
                $r('sp_ejari', 'Ejari / Contract of Lease'),
                $r('sp_emirates_id', 'Emirates ID copy'),
                $r('sp_passport', 'Passport copy'),
                $r('sp_bank_statements', 'Bank statements for the past 6 months, if sponsoring', ['optional' => true]),
            ], null, $note),
        ];
    })(),

    'United Kingdom' => [
        'uk_tourist' => $variant('Tourist', 'tourist', [
            $origPassport, $passportCopy, $photos, $form, $psaBirth, $psaMarriage,
            $income('income', 'Proof of financial support', 'Bank certification with bank statements for the past 3 months'),
            $prevVisa, $govId, $r('ticket_copy', 'Copy of ticket'), $r('hotel', 'Hotel accommodation'),
        ], [
            $spPassport, $spInvitation, $spIncome(), $spRelationshipDocs, $spRelationship, $r('sp_residence', 'Proof of residence in the UK'),
        ], $minor),
    ],

    // US Visa Document Checklist Flows (B1/B2, and B1 Domestic Employee): the same shape as the UAE's, a visa type
    // and its documents as clear scanned copies, plus the DS-160 the application is made on.
    'USA' => (function () use ($r, $variant): array {
        $photos = $r('photos', '2 pieces of recent 2x2 ID pictures, taken within the past 6 months');
        $passport = $r('passport_copy', "Clear scanned copy of the passport biographical page, including the passport holder's signature", ['doc' => 'passport_scan']);
        $form = ['form' => ['name' => 'DS-160 Online Nonimmigrant Visa Application Form', 'url' => 'https://ceac.state.gov/GenNIV/']];
        $note = 'Fees PHP 21,000 (visa fee and service fee of Amega; other fees excluded).';

        return [
            'us_tourist_business' => $variant('B1/B2 – Business / Tourism Visitor', 'tourist', [$photos, $passport], [], null, $note) + $form,
            'us_b1_domestic' => $variant('B1 – Domestic Employee', 'business', [
                $photos,
                $r('employment_contract', 'Original Employment Contract'),
                $r('passport_copy', "Clear scanned copy of the applicant's passport biographical page, including the passport holder's signature", ['doc' => 'passport_scan']),
                $r('employer_passport', "Clear scanned copy of the employer's passport biographical page"),
            ], [], null, $note) + $form,
        ];
    })(),

    'Schengen (Europe)' => [

        // Netherlands Visa Document Checklist (December 2026). Each Schengen country's lists are named after it.
        ...(function () use ($r, $variant): array {
            $opt = ['optional' => true];
            $base = fn (bool $splitPassport) => [
                $r('form_amega', 'Completed and signed Schengen visa application form'),
                ...($splitPassport
                    ? [$r('orig_passport', 'Valid passport'), $r('passport_copy', 'Copy of passport bio page', ['doc' => 'passport_scan'])]
                    : [$r('passport_copy', 'Valid passport and passport bio page copy', ['doc' => 'passport_scan'])]),
                $r('prev_visa', 'Previous passports, visas and travel stamps, if applicable', $opt),
                $r('photos', 'Recent passport-size photograph, if applicable', $opt),
                $r('psa_birth', 'Birth Certificate'),
                $r('psa_marriage', 'Marriage Certificate, if applicable', $opt),
                $r('gov_id', 'National ID or government-issued ID'),
                $r('residence', 'Proof of legal residence in the Philippines, if applicable', $opt),
            ];
            $work = [
                $r('employment_cert', 'Certificate of Employment, if applicable', $opt),
                $r('leave', 'Approved Leave of Absence, if applicable', $opt),
                $r('itr', 'Latest ITR, if applicable', $opt),
                $r('business_reg', 'Business Registration and Business Permit, if applicable', $opt),
            ];
            $ownFunds = [$r('bank_statements', 'Personal bank statements for the last 6 months'), $r('bank_cert', 'Bank Certificate')];
            $sponsoredFunds = [$r('bank_statements', 'Personal bank statements, if applicable', $opt)];
            $trip = fn (string $cover, bool $hotel) => [
                $r('cover_letter', $cover),
                $r('itinerary', 'Day-by-day travel itinerary'),
                $r('flight', 'Round-trip flight reservation'),
                ...($hotel ? [$r('hotel', 'Hotel or accommodation reservation')] : []),
                $r('travel_insurance', 'Travel medical insurance with minimum EUR 30,000 coverage, valid throughout the Schengen Area and the entire stay'),
            ];
            $additional = [
                $r('student_docs', 'Student: copy of School ID and Certificate of Enrollment', $opt),
                $r('senior_docs', 'Senior Citizen: Senior Citizen ID and proof of pension, if applicable', $opt),
            ];
            $sponsorIncome = [
                $r('sp_employment_cert', 'Certificate of Employment, if applicable', $opt),
                $r('sp_payslips', 'Recent payslips, if applicable', $opt),
                $r('sp_itr', 'Latest ITR or tax document, if applicable', $opt),
                $r('sp_business_reg', 'Business Registration, if applicable', $opt),
                $r('sp_financial', 'Bank statements or proof of financial capacity'),
                $r('sp_relationship', 'Proof of relationship'),
                $r('sp_expenses', 'Details of expenses covered by the sponsor'),
            ];
            $nlForm = $r('sp_nl_form', 'Proof of Sponsorship and/or Private Accommodation form, if applicable', $opt);
            $note = 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the Dutch authorities may ask for more. Visa approval is not guaranteed. Apply through VFS Global Netherlands – Philippines: https://visa.vfsglobal.com/phl/en/nld/';

            return [
                'netherlands_tourist' => $variant('Netherlands: Tourist – Self-Funded', 'tourist', [...$base(true), ...$work, ...$ownFunds,
                    $r('ties', 'Proof of property ownership or other ties to the Philippines, if applicable', $opt),
                    ...$trip('Cover Letter explaining the purpose of travel', true), ...$additional], [], null, $note),
                'netherlands_tourist_sponsored' => $variant('Netherlands: Tourist – Sponsored', 'tourist', [...$base(false), ...$work, ...$sponsoredFunds,
                    ...$trip('Cover Letter', true), ...$additional], [
                        $r('sp_passport', "Sponsor's passport or valid government-issued ID"),
                        $r('sp_residence', 'Proof of legal residence, if applicable', $opt),
                        $r('sp_letter', 'Sponsorship Letter'),
                        ...$sponsorIncome,
                        $nlForm,
                    ], null, $note),
                'netherlands_visit_relatives' => $variant('Netherlands: Visiting Friends / Relatives – Self-Funded', 'family', [...$base(false), ...$work, ...$ownFunds,
                    ...$trip('Cover Letter explaining the visit', false), ...$additional], [
                        $r('sp_invitation', 'Invitation Letter'),
                        $r('sp_passport', 'Copy of Dutch passport or valid residence permit'),
                        $r('sp_address', 'Proof of residential address in the Netherlands'),
                        $r('sp_contact', "Host's contact information"),
                        $r('sp_relationship', 'Proof of relationship, if visiting a relative', $opt),
                        $r('sp_accommodation', 'Proof of accommodation'),
                        $nlForm,
                    ], null, $note),
                'netherlands_visit_relatives_sponsored' => $variant('Netherlands: Visiting Friends / Relatives – Sponsored', 'family', [...$base(false), ...$work, ...$sponsoredFunds,
                    ...$trip('Cover Letter explaining the visit and sponsorship', false), ...$additional], [
                        $r('sp_invitation', 'Invitation and Sponsorship Letter'),
                        $r('sp_passport', 'Copy of Dutch passport or valid residence permit'),
                        $r('sp_address', 'Proof of residential address'),
                        $r('sp_nl_form', 'Completed Proof of Sponsorship and/or Private Accommodation form, if applicable', $opt),
                        $r('sp_employment_cert', "Sponsor's Certificate of Employment, if applicable", $opt),
                        $r('sp_payslips', 'Recent payslips'),
                        $r('sp_itr', 'Latest tax document, if applicable', $opt),
                        $r('sp_business_reg', 'Business Registration, if applicable', $opt),
                        $r('sp_financial', 'Bank statements or proof of financial capacity'),
                        $r('sp_relationship', 'Proof of relationship'),
                        $r('sp_expenses', 'Details of expenses covered by the sponsor'),
                    ], null, $note),
                'netherlands_business' => $variant('Netherlands: Business – Short-Stay', 'business', [...$base(false),
                    $r('employment_cert', 'Certificate of Employment'),
                    $r('company_id', 'Company ID'),
                    $r('travel_authorization', 'Approved business travel authorization or leave approval'),
                    $r('itr', 'Latest ITR, if applicable', $opt),
                    $r('bank_statements', 'Personal bank statements, if applicable', $opt),
                    $r('cover_letter', 'Cover Letter explaining the business trip'),
                    $r('itinerary', 'Business itinerary and meeting schedule'),
                    $r('flight', 'Round-trip flight reservation'),
                    $r('hotel', 'Hotel or accommodation reservation'),
                    $r('travel_insurance', 'Travel medical insurance with minimum EUR 30,000 coverage'),
                    ...$additional], [
                        $r('sp_company_letter', 'Philippine employer: Company Sponsorship or Endorsement Letter'),
                        $r('sp_company_reg', 'Philippine employer: SEC or DTI Registration, if applicable', $opt),
                        $r('sp_company_permit', 'Philippine employer: Business Permit, if applicable', $opt),
                        $r('sp_company_profile', 'Philippine employer: Company Profile, if applicable', $opt),
                        $r('sp_position', "Philippine employer: confirmation of the applicant's position and employment"),
                        $r('sp_company_finance', 'Philippine employer: company bank statements or proof of financial capacity, if covering expenses', $opt),
                        $r('sp_invitation', 'Netherlands company: Official Invitation Letter'),
                        $r('sp_nl_contact', 'Netherlands company: name, address and contact details'),
                        $r('sp_nl_purpose', 'Netherlands company: purpose and duration of the business visit'),
                        $r('sp_nl_schedule', 'Netherlands company: meeting or event schedule'),
                        $r('sp_nl_signatory', 'Netherlands company: name and position of the authorized signatory'),
                        $r('sp_nl_expenses', 'Netherlands company: statement of who covers the expenses'),
                        $r('sp_nl_correspondence', 'Netherlands company: supporting business correspondence, if applicable', $opt),
                    ], null, $note),
                // Long-term: the Dutch national process through the IND, not the short-stay Schengen one.
                'netherlands_mvv' => $variant('Netherlands: Long-Term National Visa D / MVV (Family Reunification)', 'family', [
                    $r('orig_passport', 'Valid passport'),
                    $r('passport_copy', 'Passport bio page copy', ['doc' => 'passport_scan']),
                    $r('form_amega', 'Required application forms'),
                    $r('photos', 'Recent passport-size photograph'),
                    $r('psa_birth', 'Birth Certificate'),
                    $r('psa_marriage', 'Marriage or registered partnership certificate, if applicable', $opt),
                    $r('relationship', 'Documents proving the family relationship (spouse / partner: evidence of a genuine relationship)'),
                    $r('civic_exam', 'Civic Integration Examination Abroad result, if applicable', $opt),
                    $r('ind_other', 'Other documents required by the IND', $opt),
                ], [
                    $r('sp_passport', 'Copy of Dutch passport or valid residence permit'),
                    $r('sp_address', 'Proof of residential address'),
                    $r('sp_relationship', 'Proof of relationship with the applicant'),
                    $r('sp_employment', "Employment contract or employer's declaration, if applicable", $opt),
                    $r('sp_payslips', 'Recent payslips'),
                    $r('sp_income', 'Proof of sufficient and sustainable income, if applicable', $opt),
                    $r('sp_ind_other', 'Other documents requested by the IND', $opt),
                ], [
                    $r('minor_birth', "Child's Birth Certificate"),
                    $r('minor_parents_passports', "Parents' passport copies"),
                    $r('minor_relationship', 'Proof of parent-child relationship'),
                    $r('minor_custody', 'Custody or parental authority documents, if applicable', $opt),
                    $r('minor_consent', 'Consent from the other parent, if applicable', $opt),
                ], 'Long-term stay over 90 days. Family reunification eligibility and requirements depend on the sponsor\'s status and the relationship: follow the applicable IND instructions.') + ['flow' => 'Schengen National Visa'],
            ];
        })(),

        // Germany, Switzerland, France, Italy and Sweden Visa Document Checklists (December 2026): the same six
        // categories as the Netherlands, each country's lists in its own words. A row "if …", "when …" or
        // "as applicable" is optional; the passport copy row takes the passport scan.
        ...(function () use ($r, $variant): array {
            // Sponsor rows' ids start with sp_, as everywhere.
            $list = fn (array $items, string $prefix = ''): array => array_map(function ($item) use ($r, $prefix): array {
                [$id, $label, $o] = is_array($item) ? $item + [2 => []] : [null, $item, []];
                $id ??= $prefix.substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_'), 0, 48);
                if (preg_match('/\b(if|when)\b|as applicable|where available/i', $label)) {
                    $o += ['optional' => true];
                }

                return $r($id, $label, $o);
            }, $items);
            $optional = fn (array $rows): array => array_map(fn (array $row): array => $row + ['optional' => true], $rows);
            $additional = $list([
                'Student: copy of School ID, if a student',
                'Student: Certificate of Enrollment, if a student',
                'Senior Citizen: Senior Citizen ID, if a senior citizen',
                'Senior Citizen: proof of pension, if applicable',
            ]);

            // One country's six categories. Applicant lists: core identity and trip rows, own funds (optional when
            // sponsored), work, and the cover letter of each category; sponsor lists as written for the country.
            $country = function (string $key, string $name, array $c) use ($list, $optional, $variant, $additional): array {
                $core = $list($c['core']);
                $hotel = $list([$c['hotel']]);
                $funds = $list($c['funds']);
                $work = $list($c['work']);
                $ties = $list($c['ties']);
                $own = $list(["Applicant's own financial documents, if available"]);
                $visitRows = fn (bool $sponsored) => [
                    ...$core, ...($c['visit_hotel'] ? $hotel : []), ...($sponsored ? [...$optional($funds), ...$own] : $funds), ...$work, ...$ties,
                    ...$list([$sponsored ? $c['cover_visit_sponsored'] : $c['cover_visit']]), ...$list($c['visit_extra'] ?? []), ...$additional,
                ];

                return [
                    "{$key}_tourist" => $variant("$name: Tourist – Self-Funded", 'tourist',
                        [...$core, ...$hotel, ...$funds, ...$work, ...$ties, ...$list([$c['cover_tourist']]), ...$additional], [], null, $c['note']),
                    "{$key}_tourist_sponsored" => $variant("$name: Tourist – Sponsored", 'tourist',
                        [...$core, ...$hotel, ...$optional($funds), ...$own, ...$work, ...$ties, ...$list([$c['cover_sponsored']]), ...$list($c['sponsored_extra'] ?? []), ...$additional],
                        $list($c['sponsor'], 'sp_'), null, $c['note']),
                    // Germany's visiting list keeps the key of its earlier Visit Relative list.
                    ($key === 'germany' ? 'germany_visit_relative' : "{$key}_visit_relatives") => $variant("$name: Visiting Friends / Relatives – Self-Funded", 'family',
                        $visitRows(false), $list($c['host'], 'sp_'), null, $c['note']),
                    "{$key}_visit_relatives_sponsored" => $variant("$name: Visiting Friends / Relatives – Sponsored", 'family',
                        $visitRows(true), $list($c['host_sponsor'], 'sp_'), null, $c['note']),
                    "{$key}_business" => $variant("$name: Business – Short-Stay", 'business',
                        [...$core, ...$hotel, ...$list($c['business']), ...$additional], $list($c['companies'], 'sp_'), null, $c['note']),
                    "{$key}_long_term" => $variant("$name: Long-Term National Visa D (Family Reunification)", 'family',
                        $list($c['lt_applicant']), $list($c['lt_sponsor'], 'sp_'), $c['lt_minor'] ? $list($c['lt_minor']) : null, $c['lt_note']) + ['flow' => 'Schengen National Visa'],
                ];
            };

            $insurance = 'Travel medical insurance with minimum EUR 30,000 coverage, valid throughout the Schengen Area and the entire intended stay';
            $schengenForm = ['form_amega', 'Completed and signed Schengen visa application form'];

            return [
                ...$country('germany', 'Germany', [
                    'core' => [
                        ['orig_passport', 'Original valid passport'],
                        ['passport_copy', 'One photocopy of passport bio page', ['doc' => 'passport_scan']],
                        'Photocopies of previous visas and immigration stamps, if available',
                        ['photos', 'Two recent biometric passport photographs (45 x 35 mm, white background)'],
                        $schengenForm,
                        'Completed and signed declaration under Section 54 of the German Residence Act, when required',
                        'Travel destination details and day-by-day itinerary',
                        'Details of outward and return transportation (flight reservation is not necessarily required)',
                        'Travel medical insurance covering the entire Schengen Area and travel period, with minimum EUR 30,000 coverage',
                    ],
                    'hotel' => 'Hotel or accommodation confirmation covering the entire stay',
                    'visit_hotel' => true,
                    'funds' => ['Bank statements for the last 6 months with bank confirmation', 'Bank certificate, if available'],
                    'work' => [
                        'Certificate of Employment stating position, salary, and employment details, if employed',
                        'Approved leave of absence, if employed',
                        'Latest ITR, if applicable',
                        'Business registration and proof of commercial activity, if self-employed',
                        'Business financial documents, if self-employed',
                        'PSA marriage certificate, if married',
                        'PSA birth certificates of minor children, if applicable',
                        'Proof of property ownership, if applicable',
                    ],
                    'ties' => ['Informal declaration explaining reasons to return to the Philippines, particularly for first-time travellers, with supporting evidence where available'],
                    'cover_tourist' => 'Cover letter explaining the purpose of travel and financial arrangements',
                    'cover_sponsored' => 'Cover letter explaining the trip and sponsorship arrangement',
                    'sponsored_extra' => ['Proof of relationship with the sponsor, if applicable'],
                    'cover_visit' => 'Cover letter explaining the visit and relationship with the host',
                    'cover_visit_sponsored' => 'Cover letter explaining the visit and sponsorship arrangement',
                    'visit_extra' => ['Proof of relationship with the host, if visiting a relative'],
                    'sponsor' => [
                        "Copy of sponsor's valid passport or government-issued ID",
                        'Proof of legal residence in Germany, if the sponsor is a foreign national',
                        'Formal Declaration of Commitment (Verpflichtungserklärung), when applicable or required',
                        'Informal sponsorship letter explaining the relationship and expenses covered, if applicable',
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Proof of income and financial capacity',
                        'Recent bank statements, if requested',
                        'Proof of residential address in Germany',
                        'Proof of relationship with the applicant, if applicable',
                    ],
                    'host' => [
                        'Invitation letter stating the purpose and full duration of the visit',
                        'Copy of German passport or valid German residence permit',
                        'Proof of residential address in Germany',
                        "Host's complete contact details",
                        'Proof of relationship, if visiting a relative',
                        'Informal invitation letter if no formal Declaration of Commitment is submitted',
                    ],
                    'host_sponsor' => [
                        'Invitation and sponsorship letter',
                        'Copy of German passport or valid German residence permit',
                        'Proof of residential address in Germany',
                        "Formal Declaration of Commitment (Verpflichtungserklärung), if formally guaranteeing the applicant's expenses",
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Proof of income and financial capacity',
                        'Proof of relationship with the applicant, if applicable',
                        'Supporting evidence of the relationship, such as correspondence or other relevant records, when applicable',
                    ],
                    'business' => [
                        'Business travel itinerary and schedule',
                        'Certificate of Employment stating position and salary',
                        'Company ID, if available',
                        'Approved business travel authorization or leave',
                        'Latest ITR, if applicable',
                        'Bank statements, if applicable',
                        'Cover letter explaining the business purpose and travel arrangements',
                    ],
                    'companies' => [
                        'Philippine company: company endorsement or sponsorship letter',
                        'Philippine company: SEC or DTI registration, as applicable',
                        'Philippine company: business permit, if applicable',
                        'Philippine company: company profile',
                        "Philippine company: proof of the applicant's position and employment",
                        'Philippine company: confirmation of business travel purpose',
                        "Philippine company: covering letter and original bank certificate of the company's account, if the company is funding the trip",
                        'German company: official invitation letter on company letterhead',
                        'German company: business details and address',
                        'German company: name and position of the inviting representative',
                        'German company: purpose and schedule of the business visit',
                        'German company: details of meetings, conferences, training, exhibitions, or other business activities',
                        'German company: covering letter confirming the expenses it bears under German law, if covering expenses',
                    ],
                    'lt_applicant' => [
                        ['orig_passport', 'Valid passport'],
                        ['form_amega', 'Completed and signed National Visa application form'],
                        ['photos', 'Two recent biometric passport photographs'],
                        ['passport_copy', 'Copy of passport bio page', ['doc' => 'passport_scan']],
                        'PSA birth certificate, when applicable',
                        'PSA marriage certificate, when applicable',
                        'Proof of family relationship with the sponsor',
                        'Spouse: required marriage registration or civil status documents, if joining a spouse',
                        'Spouse: A1 German language certificate, if required for the particular application',
                        'Parent joining a child: proof of eligibility under the exceptional family reunification provisions, if applicable',
                        'Other documents required for the specific family reunification category, if any',
                    ],
                    'lt_sponsor' => [
                        "Sponsor's German passport, German identity card, or valid residence permit copy",
                        "Sponsor's proof of residence in Germany",
                        'Proof of residential address in Germany',
                        'Proof of adequate living space and financial resources, when required',
                    ],
                    'lt_minor' => [
                        "Child's valid passport",
                        'PSA birth certificate',
                        "Parents' marriage certificate, if applicable",
                        "Copy of the joining parent's German passport or residence permit",
                        "Proof of the parent's residence in Germany",
                        'Custody documents or parental consent, when applicable',
                    ],
                    'note' => 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the German Embassy may ask for more. Visa approval is not guaranteed. German Embassy Manila: https://manila.diplo.de/ph-en/service/visa · VFS Global Germany: https://visa.vfsglobal.com/one-pager/germany/philippines/english/',
                    'lt_note' => 'Long-term stay over 90 days. Eligibility differs with the sponsor\'s nationality, residence status and the family relationship: follow the exact German Embassy checklist. Long-stay requirements: https://manila.diplo.de/ph-en/service/visa/2439020-2439020 · Consular portal: https://digital.diplo.de/visa/',
                ]),

                ...$country('switzerland', 'Switzerland', [
                    'core' => [
                        ['orig_passport', 'Valid passport'],
                        ['passport_copy', 'Copy of passport bio page and relevant pages', ['doc' => 'passport_scan']],
                        'Previous passports and previous visas, if available',
                        ['photos', 'Two recent passport-size photographs'],
                        $schengenForm,
                        'Birth Certificate',
                        'Marriage Certificate, if married',
                        'National ID or government-issued ID',
                        'Proposed travel itinerary',
                        'Round-trip flight reservation',
                        $insurance,
                    ],
                    'hotel' => 'Hotel or accommodation reservation covering the planned stay',
                    'visit_hotel' => false,
                    'funds' => ['Personal bank statements for the last 6 months', 'Bank Certificate'],
                    'work' => [
                        'Certificate of Employment, if employed',
                        'Approved Leave of Absence, if employed',
                        'Latest ITR, if available or applicable',
                        'Business Registration and Business Permit, if self-employed or a business owner',
                        'Proof of income or other financial resources, if applicable',
                    ],
                    'ties' => ['Proof of property ownership or other ties to the Philippines, if applicable'],
                    'cover_tourist' => 'Cover Letter explaining the purpose of travel',
                    'cover_sponsored' => 'Cover Letter explaining the purpose of travel',
                    'cover_visit' => 'Cover Letter explaining the purpose of the visit',
                    'cover_visit_sponsored' => 'Cover Letter explaining the purpose of the visit',
                    'sponsor' => [
                        "Sponsor's passport copy or valid government-issued ID",
                        "Proof of legal residence in the sponsor's country of residence, if applicable",
                        'Sponsorship Letter explaining the relationship and financial support',
                        "Sponsor's Certificate of Employment, if employed",
                        "Sponsor's latest payslips, if available or applicable",
                        "Sponsor's latest ITR or equivalent tax document, if applicable",
                        "Sponsor's business registration, if self-employed or a business owner",
                        "Sponsor's bank statements for the last 6 months",
                        "Sponsor's Bank Certificate, if available or applicable",
                        'Proof of relationship between applicant and sponsor',
                        "Proof of sponsor's financial capacity to cover the trip",
                        'Formal Declaration of Sponsorship, if required by the Embassy',
                    ],
                    'host' => [
                        'Invitation Letter stating the purpose and duration of the visit',
                        'Copy of Swiss passport or valid Swiss residence permit',
                        'Proof of residential address in Switzerland',
                        "Host's contact information",
                        'Proof of relationship, if visiting a relative',
                        'Proof of accommodation, if the applicant will stay with the host',
                    ],
                    'host_sponsor' => [
                        'Invitation and Sponsorship Letter',
                        'Copy of Swiss passport or valid Swiss residence permit',
                        'Proof of residential address in Switzerland',
                        "Sponsor's Certificate of Employment, if employed",
                        "Sponsor's recent payslips, if available or applicable",
                        "Sponsor's latest tax document, if applicable",
                        "Sponsor's business registration, if self-employed or a business owner",
                        "Sponsor's bank statements, if required or applicable",
                        'Proof of relationship between applicant and host',
                        'Proof of financial capacity to support the applicant',
                        'Formal Swiss Declaration of Sponsorship, if required by the Embassy',
                    ],
                    'business' => [
                        'Certificate of Employment',
                        'Company ID',
                        'Approved business travel authorization or leave approval',
                        'Latest ITR, if available or applicable',
                        'Personal bank statements, if required or applicable',
                        'Cover Letter explaining the purpose of the business trip',
                    ],
                    'companies' => [
                        'Philippine company: Company Sponsorship or Endorsement Letter',
                        'Philippine company: Company Registration (SEC or DTI), as applicable',
                        'Philippine company: Business Permit, if applicable',
                        'Philippine company: Company Profile, if available',
                        "Philippine company: confirmation of the applicant's position and employment",
                        'Philippine company: company bank certificate and bank statements, if it will cover the trip expenses',
                        'Swiss company: Official Invitation Letter on company letterhead',
                        'Swiss company: full company address and contact details',
                        'Swiss company: name and position of the authorized signatory',
                        "Swiss company: applicant's full name and passport details",
                        'Swiss company: purpose and duration of the business visit',
                        'Swiss company: detailed business program or meeting schedule',
                        'Swiss company: statement identifying who will cover travel, accommodation, and other expenses',
                        'Swiss company: Commercial Register extract, as required by the Embassy',
                    ],
                    'lt_applicant' => [
                        ['orig_passport', 'Valid passport'],
                        ['passport_copy', 'Copies of relevant passport pages', ['doc' => 'passport_scan']],
                        ['form_amega', 'Completed and signed National Visa Type D application forms, in the number of copies required'],
                        ['photos', 'Recent passport-size photographs'],
                        'Birth Certificate',
                        'Marriage Certificate, if applicable',
                        'National ID or government-issued ID',
                        'Documents establishing the family relationship',
                        "Spouse: proof of the spouse's identity and status in Switzerland, and of a genuine marriage, if requested",
                        'Parent joining a child: documents proving dependency or eligibility, where required, if applicable',
                        'Supporting documents required for the specific family reunification category, if any',
                    ],
                    'lt_sponsor' => [
                        'Copy of Swiss passport or valid Swiss residence permit',
                        'Proof of residential address in Switzerland',
                        'Proof of family relationship',
                        'Proof of income or financial capacity, if required',
                        'Proof of suitable accommodation, if required',
                        'Other documents requested by the competent cantonal migration authority, if any',
                    ],
                    'lt_minor' => [
                        "Child's Birth Certificate",
                        'Passport copies of parents',
                        "Proof of the parent's legal status in Switzerland",
                        'Parental consent or custody documents, if applicable',
                    ],
                    'note' => 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the Swiss Embassy may ask for more; it decides whether a formal Declaration of Sponsorship is needed. Visa approval is not guaranteed. Embassy: https://www.schweiz-philippinen.eda.admin.ch/en/schengen-visa · VFS Global Switzerland: https://www.vfsglobal.com/switzerland/philippines/',
                    'lt_note' => 'Long-term stay over 90 days. Eligibility depends on the sponsor\'s nationality or residence status, the relationship, and Swiss and cantonal rules. National visa requirements: https://www.schweiz-philippinen.eda.admin.ch/en/documents-national-visa',
                ]),

                ...$country('france', 'France', [
                    'core' => [
                        ['orig_passport', 'Valid passport'],
                        'Previous passports, if available',
                        ['form_amega', 'Completed France-Visas application form and registration receipt'],
                        ['photos', 'Recent passport-size photograph following applicable specifications'],
                        ['passport_copy', 'Copy of passport bio page and relevant visa / stamp pages', ['doc' => 'passport_scan']],
                        'Travel medical insurance covering the entire Schengen stay',
                        'Round-trip flight reservation',
                    ],
                    'hotel' => 'Hotel or accommodation reservation',
                    'visit_hotel' => true,
                    'funds' => ['Personal bank statements', 'Bank certificate, if available'],
                    'work' => [
                        'Day-by-day travel itinerary',
                        'Certificate of Employment and approved leave, if employed',
                        'Latest ITR, if available',
                        'Business registration and proof of business, if self-employed',
                        'PSA birth certificate, if applicable',
                        'PSA marriage certificate, if married',
                    ],
                    'ties' => ['Proof of ties and reasons to return to the Philippines'],
                    'cover_tourist' => 'Cover letter explaining the purpose of travel and financial arrangements',
                    'cover_sponsored' => 'Cover letter explaining the trip and sponsorship arrangement',
                    'cover_visit' => 'Cover letter explaining the visit and relationship with the host',
                    'cover_visit_sponsored' => 'Cover letter explaining the visit and sponsorship arrangement',
                    'visit_extra' => ['Proof of relationship, if visiting a relative'],
                    'sponsor' => [
                        "Copy of sponsor's passport or government-issued ID",
                        'Proof of legal residence in France, if applicable',
                        'Sponsorship letter explaining the relationship and expenses covered',
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Recent bank statements',
                        'Proof of income and financial capacity',
                        'Latest tax document, if available',
                        'Proof of relationship, if applicable',
                    ],
                    'host' => [
                        'Invitation letter stating the purpose and duration of the visit',
                        'Copy of French passport or valid residence permit',
                        'Proof of residential address in France',
                        "Host's contact details",
                        'Proof of relationship, if applicable',
                        "Attestation d'accueil issued by the local town hall in France, when staying with a private individual and when required",
                    ],
                    'host_sponsor' => [
                        'Invitation and sponsorship letter',
                        'Copy of French passport or valid residence permit',
                        'Proof of residential address in France',
                        "Attestation d'accueil, when required",
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Recent bank statements',
                        'Proof of income and financial capacity',
                        'Proof of relationship, if applicable',
                        'Statement of expenses the sponsor will cover',
                    ],
                    'business' => [
                        'Business travel itinerary and schedule',
                        'Certificate of Employment',
                        'Company ID, if available',
                        'Approved business travel authorization or leave',
                        'Latest ITR, if available',
                        'Personal bank statements, if applicable',
                        'Cover letter explaining the business purpose and travel arrangements',
                    ],
                    'companies' => [
                        'Philippine company: company endorsement or sponsorship letter',
                        'Philippine company: SEC or DTI registration, as applicable',
                        'Philippine company: business permit, if applicable',
                        'Philippine company: company profile',
                        "Philippine company: proof of the applicant's position and employment",
                        'Philippine company: statement of expenses to be covered by the company',
                        'French company: official invitation letter',
                        'French company: registration or business details, if applicable',
                        'French company: address and contact information',
                        'French company: name and position of the inviting representative',
                        'French company: purpose and schedule of the business visit',
                        'French company: confirmation of expenses it covers, if applicable',
                    ],
                    'lt_applicant' => [
                        ['orig_passport', 'Valid passport'],
                        'Previous passports, if available',
                        ['form_amega', 'Completed France-Visas Long-Stay application form'],
                        ['photos', 'Recent passport-size photographs'],
                        ['passport_copy', 'Copy of passport bio page and relevant visa / stamp pages', ['doc' => 'passport_scan']],
                        'Proof of purpose of long-term stay in France',
                        'Proof of accommodation in France',
                        'Proof of financial resources or sponsorship, as applicable',
                        'Birth certificate, if applicable',
                        'Marriage certificate, if applicable',
                        'Other civil status documents, when required',
                        'Supporting documents specific to the selected Type D visa purpose',
                        'Family reunification: proof of family relationship, such as birth or marriage certificate, when applicable',
                    ],
                    'lt_sponsor' => [
                        "Copy of sponsor's French passport or residence permit",
                        "Proof of sponsor's legal residence in France",
                        'Family reunification authorization or approval, when required',
                        'Proof of accommodation and financial capacity, when required',
                        'Other documents required by the relevant French authority, if any',
                    ],
                    'lt_minor' => [],
                    'note' => 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the French Embassy may ask for more. Visa approval is not guaranteed. France-Visas: https://www.france-visas.gouv.fr/en/web/france-visas/philippines · TLScontact France: https://visas-fr.tlscontact.com/country/ph/vac/phMNL2fr',
                    'lt_note' => 'Long-term stay over 90 days: the documents depend on the exact Type D purpose selected through France-Visas (family reunification, employment, long-term visit or another authorized reason). https://france-visas.gouv.fr/',
                ]),

                ...$country('italy', 'Italy', [
                    'core' => [
                        ['orig_passport', 'Original valid passport'],
                        'Previous passports, if available',
                        $schengenForm,
                        ['photos', 'Recent passport-size photograph following applicable specifications'],
                        ['passport_copy', 'Copy of passport bio page and relevant visa / stamp pages', ['doc' => 'passport_scan']],
                        'Travel medical insurance covering the entire Schengen stay, with minimum EUR 30,000 coverage',
                        'Round-trip flight reservation',
                    ],
                    'hotel' => 'Hotel or accommodation reservation covering the entire stay',
                    'visit_hotel' => true,
                    'funds' => ['Personal bank statements for the last 6 months', 'Bank certificate'],
                    'work' => [
                        'Detailed day-by-day travel itinerary',
                        'Certificate of Employment, if employed',
                        'Approved leave of absence, if employed',
                        'Latest ITR, if available',
                        'Business registration and proof of business, if self-employed',
                        'PSA birth certificate, if applicable',
                        'PSA marriage certificate, if married',
                    ],
                    'ties' => ['Proof of ties and reasons to return to the Philippines'],
                    'cover_tourist' => 'Cover letter explaining the purpose of travel and financial arrangements',
                    'cover_sponsored' => 'Cover letter explaining the trip and sponsorship arrangement',
                    'cover_visit' => 'Cover letter explaining the visit and relationship with the host',
                    'cover_visit_sponsored' => 'Cover letter explaining the visit and sponsorship arrangement',
                    'visit_extra' => ['Proof of relationship, if visiting a relative'],
                    'sponsor' => [
                        "Copy of sponsor's valid passport or government-issued ID",
                        'Proof of legal residence in Italy or country of residence, if applicable',
                        'Sponsorship letter explaining the relationship and expenses covered',
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Recent bank statements',
                        'Proof of income and financial capacity',
                        'Latest tax document, if available',
                        'Proof of relationship, if applicable',
                    ],
                    'host' => [
                        'Invitation letter stating the purpose and duration of the visit',
                        'Copy of Italian passport or valid Italian residence permit',
                        'Proof of residential address in Italy',
                        "Host's contact details",
                        'Proof of relationship, if applicable',
                        'Proof of accommodation or hospitality declaration, when required by the official checklist',
                    ],
                    'host_sponsor' => [
                        'Invitation and sponsorship letter',
                        'Copy of Italian passport or valid Italian residence permit',
                        'Proof of residential address in Italy',
                        'Proof of accommodation or hospitality declaration, when required',
                        'Certificate of Employment or proof of business, if applicable',
                        'Recent payslips, if employed',
                        'Recent bank statements',
                        'Proof of income and financial capacity',
                        'Proof of relationship, if applicable',
                        'Statement of expenses the sponsor will cover',
                    ],
                    'business' => [
                        'Business travel itinerary and schedule',
                        'Certificate of Employment',
                        'Company ID, if available',
                        'Approved business travel authorization or leave',
                        'Latest ITR, if available',
                        'Personal bank statements, if applicable',
                        'Cover letter explaining the business purpose and travel arrangements',
                    ],
                    'companies' => [
                        'Philippine company: company endorsement or sponsorship letter',
                        'Philippine company: SEC or DTI registration, as applicable',
                        'Philippine company: business permit, if applicable',
                        'Philippine company: company profile',
                        "Philippine company: proof of the applicant's position and employment",
                        'Philippine company: statement of expenses to be covered by the company',
                        'Italian company: official invitation letter on company letterhead',
                        'Italian company: business details and address',
                        'Italian company: name and position of the inviting representative',
                        'Italian company: purpose and schedule of the business visit',
                        'Italian company: details of meetings, conferences, training, or other business activities',
                        'Italian company: confirmation of expenses it covers, if applicable',
                    ],
                    'lt_applicant' => [
                        ['form_amega', 'Completed Italian National Visa Type D application form'],
                        ['orig_passport', 'Valid passport'],
                        'Previous passports, if available',
                        ['photos', 'Recent passport-size photograph following applicable specifications'],
                        ['passport_copy', 'Copy of passport bio page', ['doc' => 'passport_scan']],
                        'PSA birth certificate, as applicable',
                        'PSA marriage certificate or proof of a legally recognized civil union, if applicable',
                        'Required civil status documents',
                        'Proof of family relationship with the sponsor',
                        'Official family reunification authorization (Nulla Osta) from the Italian immigration authority, when required',
                        'Adult dependent child: proof of dependency and inability to support themselves, with medical or other documents, when required',
                        'Parent joining a child: proof of dependency or financial support and of family composition, when required',
                        'Other documents requested by the Italian Embassy, if any',
                    ],
                    'lt_sponsor' => [
                        'Copy of Italian passport or valid Italian residence permit',
                        "Copy of sponsor's passport bio page",
                        'Proof of residential address in Italy',
                        'Proof of accommodation, when required',
                        'Relevant family reunification authorization or Nulla Osta, if applicable',
                        'Other documents required by the competent Italian authority, if any',
                    ],
                    'lt_minor' => [
                        'PSA birth certificate',
                        "Parents' marriage certificate, if applicable",
                        'Death certificate of a deceased parent, if applicable',
                        'Notarized consent of the other parent, when required',
                        'Valid identification of the consenting parent, if consent is required',
                        'DSWD travel clearance, when applicable',
                    ],
                    'note' => 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the Italian Embassy may ask for more. Visa approval is not guaranteed. Italian Embassy Manila: https://ambmanila.esteri.it/en/servizi-consolari-e-visti/ · VFS Global Italy: https://visa.vfsglobal.com/phl/en/ita/',
                    'lt_note' => 'Long-term stay over 90 days. The Italian Embassy\'s current National Visa Type D and family reunification checklist decides the final requirements; relationship categories differ. https://vistoperitalia.esteri.it/',
                ]),

                ...$country('sweden', 'Sweden', [
                    'core' => [
                        $schengenForm,
                        ['orig_passport', 'Valid passport'],
                        ['passport_copy', 'Copy of passport bio page', ['doc' => 'passport_scan']],
                        'Previous passports, visas, and travel stamps, if applicable',
                        ['photos', 'Recent passport-size photograph, according to current application requirements'],
                        'Proof of legal residence in the Philippines, if applicable',
                        'Birth Certificate',
                        'Marriage Certificate, if married',
                        'National ID or government-issued ID',
                        'Day-by-day travel itinerary',
                        'Round-trip flight reservation or other proof of travel plans',
                        $insurance,
                    ],
                    'hotel' => 'Hotel or accommodation reservation',
                    'visit_hotel' => false,
                    'funds' => ['Personal bank statements for the last 6 months', 'Bank Certificate'],
                    'work' => [
                        'Certificate of Employment, if employed',
                        'Approved Leave of Absence, if applicable',
                        'Latest ITR, if applicable',
                        'Business Registration and Business Permit, if self-employed',
                    ],
                    'ties' => ['Proof of property ownership or other ties to the Philippines, if applicable'],
                    'cover_tourist' => 'Cover Letter explaining the purpose of travel',
                    'cover_sponsored' => 'Cover Letter',
                    'cover_visit' => 'Cover Letter explaining the purpose of the visit',
                    'cover_visit_sponsored' => 'Cover Letter explaining the visit and sponsorship',
                    'sponsor' => [
                        "Sponsor's passport or valid government-issued ID",
                        'Proof of legal residence in Sweden or country of residence, if applicable',
                        'Sponsorship Letter explaining the relationship and financial support',
                        "Sponsor's Certificate of Employment, if employed",
                        'Recent payslips, if applicable',
                        'Latest tax document, if applicable',
                        'Business Registration, if self-employed or a business owner',
                        'Bank statements or proof of financial capacity',
                        'Proof of relationship between applicant and sponsor',
                        'Details of expenses covered by the sponsor',
                    ],
                    'host' => [
                        'Invitation Letter',
                        'Copy of Swedish passport or valid residence permit',
                        'Swedish Population Registration Certificate or proof of registered address, if applicable',
                        "Host's complete address and contact information",
                        'Proof of relationship, if visiting a relative',
                        'Details of accommodation arrangements',
                    ],
                    'host_sponsor' => [
                        'Invitation and Sponsorship Letter',
                        'Copy of Swedish passport or valid residence permit',
                        'Proof of address in Sweden',
                        'Swedish Population Registration Certificate, if applicable',
                        "Sponsor's Certificate of Employment, if employed",
                        'Recent payslips, if applicable',
                        'Latest tax document, if applicable',
                        'Business Registration, if self-employed',
                        'Bank statements or proof of financial capacity',
                        'Proof of relationship between applicant and host',
                        'Details of expenses covered by the sponsor',
                    ],
                    'business' => [
                        'Certificate of Employment',
                        'Company ID',
                        'Approved business travel authorization or leave approval',
                        'Latest ITR, if applicable',
                        'Personal bank statements, if applicable',
                        'Cover Letter explaining the business trip',
                        'Business itinerary and meeting schedule',
                    ],
                    'companies' => [
                        'Philippine company: Company Sponsorship or Endorsement Letter',
                        'Philippine company: SEC or DTI Registration, if applicable',
                        'Philippine company: Business Permit, if applicable',
                        'Philippine company: Company Profile, if applicable',
                        "Philippine company: confirmation of the applicant's position and employment",
                        'Philippine company: company bank statements or proof of financial capacity, if covering expenses',
                        'Swedish company: Official Invitation Letter',
                        'Swedish company: name, address, and contact details',
                        'Swedish company: purpose and duration of the business visit',
                        'Swedish company: meeting or event schedule',
                        'Swedish company: name and position of the authorized signatory',
                        'Swedish company: statement identifying who will cover the expenses',
                        'Swedish company: supporting business correspondence, if applicable',
                    ],
                    'lt_applicant' => [
                        ['orig_passport', 'Valid passport'],
                        ['passport_copy', 'Passport bio page copy', ['doc' => 'passport_scan']],
                        ['form_amega', 'Completed applicable residence permit application'],
                        ['photos', 'Recent passport-size photograph, if applicable'],
                        'Birth Certificate',
                        'Marriage Certificate or registered partnership document, if applicable',
                        'Documents proving the family relationship (partner: evidence of a genuine relationship)',
                        'Other supporting documents required by the Swedish Migration Agency, if any',
                    ],
                    'lt_sponsor' => [
                        'Copy of Swedish passport or valid residence permit',
                        'Proof of residential address in Sweden',
                        'Swedish Population Registration Certificate, if applicable',
                        'Proof of relationship with the applicant',
                        "Employment contract or employer's certificate, if applicable",
                        'Recent payslips, if applicable',
                        'Proof of sufficient income and suitable accommodation, if applicable',
                        'Other documents requested by the Swedish Migration Agency, if any',
                    ],
                    'lt_minor' => [
                        "Child's Birth Certificate",
                        "Parents' passport copies",
                        'Proof of parent-child relationship',
                        'Custody or parental authority documents, if applicable',
                        'Consent from the other parent, if applicable',
                    ],
                    'note' => 'Documents must be clear. Requirements may differ with the applicant\'s circumstances and visa category, and the Swedish Embassy may ask for more. Visa approval is not guaranteed. VFS Global Sweden – Philippines: https://visa.vfsglobal.com/phl/en/swe/',
                    'lt_note' => 'Long-term stay over 90 days. Sweden generally processes family reunification through a residence permit application, not always a National Visa Type D: follow the Swedish Migration Agency instructions for the applicant\'s circumstances.',
                ]),
            ];
        })(),
    ],

    // South Korea Visa Application Flow and Checklist (office, November 2026): one checklist per sub-category.
    // korea_tourist keeps its key (files already open on it), now the Self-Funded checklist.
    'Korea' => (function () use ($r, $variant, $minor) {
        $form = $r('app_form', 'Application form and data privacy consent form (KVAC)');
        $passport = $r('orig_passport', 'Original passport, valid at least 6 months');
        $passportCopy = $r('passport_copy', 'Passport bio page photocopy', ['doc' => 'passport_scan']);
        $photos = $r('photos', '2 pcs passport size photo (3.5 cm x 4.5 cm, white background)');
        $psa = $r('psa_birth', 'PSA birth certificate (and PSA marriage certificate, if married)');
        $coe = $r('employment_cert', 'Original Certificate of Employment with position, hire date, salary and HR contact');
        $payslip = $r('pay_slip', 'Payslip (if applicable) and company ID photocopy', ['optional' => true]);
        $itr = $r('itr', 'Latest income tax return (BIR Form 2316 or 1701) with stamp / filing proof');
        $bankCert = $r('bank_cert', 'Original bank certificate (account type, balance, opening date and ADB)');
        $bankStatements = $r('bank_statements', 'Bank statements or passbook copies for the last 3 to 6 months');
        $base = [$form, $passport, $passportCopy, $photos, $psa];
        $fees = 'Fees PHP 3,500 (visa fee and service fee of Amega; other fees excluded).';

        return [
            'korea_tourist' => $variant('Self-Funded Tourist (C-3-9)', 'tourist', [...$base, $coe, $payslip, $itr, $bankCert, $bankStatements], [], $minor, $fees),
            'korea_boyfriend' => $variant('Sponsored by Korean Boyfriend (C-3-9)', 'tourist', [
                ...$base,
                $r('employment_cert', 'Original Certificate of Employment with position, hire date, salary and HR contact (or business documents if self-employed)'),
                $payslip, $itr, $bankCert, $bankStatements,
                $r('relationship_proof', 'Proof of genuine relationship (dated photos together, travel / entry stamps, chat / call logs)'),
            ], [
                $r('sp_invitation', 'Original invitation letter (relationship, travel dates, purpose and Korean address)'),
                $r('sp_guarantee', 'Original letter of guarantee / sponsorship covering all travel and stay expenses'),
                $r('sp_id', 'Korean National ID (front and back) or Korean passport bio page photocopy'),
                $r('sp_employment', 'Inviter\'s certificate of employment / business registration and income tax certificate'),
                $r('sp_bank', 'Inviter\'s bank certificate and 3 to 6 months bank transaction history'),
            ], $minor, $fees),
            'korea_business' => $variant('Self-Employed / Business Owner', 'tourist', [
                ...$base,
                $r('employment_cert', 'Certificate of Employment, payslip and company ID (if also employed)', ['optional' => true]),
                $r('business_reg', 'DTI Business Name Certificate (sole proprietor) or SEC registration and GIS (corporation)'),
                $r('business_permit', 'Valid Mayor\'s / business permit photocopy and BIR Certificate of Registration (Form 2303)'),
                $r('itr', 'Latest income tax return (BIR Form 1701, 1702 or 2316) with proof of filing / payment'),
                $bankCert, $bankStatements,
                $r('prc_ibp_id', 'PRC ID / IBP ID photocopy (if a practicing licensed professional)', ['optional' => true]),
            ], [], $minor, $fees),
            'korea_family' => $variant('Visiting Family (C-3-1 / F-1)', 'family', [
                $form, $passport, $passportCopy, $photos,
                $r('psa_birth', 'PSA birth certificate and / or PSA marriage certificate proving the family kinship'),
                $r('employment_cert', 'Original Certificate of Employment with position, hire date, salary and HR contact (if employed)', ['optional' => true]),
                $payslip, $itr, $bankCert, $bankStatements,
            ], [
                $r('sp_invitation', 'Original invitation letter from the family member (relationship, visit dates and Korean address)'),
                $r('sp_id', 'Relative\'s Korean National ID, Alien Registration Card (ARC) or passport bio page copy'),
                $r('sp_family_cert', 'Korean Family Relation Certificate (Gajok Gwangye Jeungmyeongseo), if applicable', ['optional' => true]),
                $r('sp_guarantee', 'If family-sponsored: original letter of guarantee, bank certificate, statements and income / tax proof', ['optional' => true]),
            ], $minor, $fees),
            'korea_senior' => $variant('Senior Citizen', 'tourist', [
                $r('orig_passport', 'Passport'),
                $r('photos', '2 pcs passport size photo'),
                $r('psa_birth', 'Birth certificate'),
                $r('senior_id', 'Copy of senior citizen ID'),
            ], [], null, $fees),
        ];
    })(),

    // China Visa Document Checklist (office, November 2026): Philippine or foreign passport (residing in the
    // Philippines), first-time or re-application, tourist or business. The inviter rows count when the client has one.
    'China' => (function () use ($r, $variant, $minor) {
        $opt = ['optional' => true];
        $photos = $r('photos', 'Two (2) recent passport-size photographs, following the current China Visa Center photo specifications');
        $psa = [$r('psa_birth', 'PSA Birth Certificate'), $r('psa_marriage', 'PSA Marriage Certificate, if married', $opt)];
        $travel = $r('flight_hotel', 'Round-trip flight reservation, hotel reservation or accommodation details, and proposed travel itinerary');
        $bank = [
            $r('bank_statements', 'Personal bank statements covering the latest six (6) months'),
            $r('bank_cert', 'Original Bank Certificate showing the current account balance, if available', $opt),
        ];
        $employment = $r('employment_cert', 'If employed: Certificate of Employment (position, monthly salary, start date), recent payslips, company ID and approved leave', $opt);
        $business = $r('business_reg', 'If business owner / self-employed: DTI or SEC registration, Mayor\'s / business permit, BIR registration, business bank statements and proof of business income', $opt);
        $phPassport = [$r('orig_passport', 'Original Philippine passport with sufficient validity and blank visa pages'), $photos];
        $foreignPassport = [
            $r('orig_passport', 'Original foreign passport with sufficient validity and blank visa pages'),
            $r('passport_copy', 'Copy of the passport information page', ['doc' => 'passport_scan']),
            $photos,
        ];
        $previous = [
            $r('old_passport', 'Original old passport, if the previous China visa is stamped in it', $opt),
            $r('prev_visa', 'Copy of the previous China visa and of the China entry and exit stamps'),
        ];
        $phResidence = [
            $r('acr_card', 'Valid ACR I-Card, if applicable', $opt),
            $r('ph_visa', 'Valid Philippine visa or residence permit, latest Philippine entry stamp and proof of lawful stay in the Philippines'),
        ];
        $foreignIncome = $r('income_proof', 'Proof of income: COE (position, salary, employment date) and payslips if employed; business registration and income if self-employed; pension documents if retired', $opt);
        $inviter = [
            $r('sp_id', 'Copy of the inviter\'s Chinese passport or Chinese National ID; if a foreign national, passport and valid Chinese residence permit'),
            $r('sp_address', 'Inviter\'s complete address and contact details in China'),
            $r('sp_invitation', 'Invitation letter: applicant\'s name and passport details, purpose, arrival and departure dates, places to visit, relationship, who pays, and the inviter\'s name, address, contact number and signature'),
            $r('sp_relationship', 'Proof of relationship: PSA Birth Certificate, PSA Marriage Certificate or other documents', $opt),
            $r('sp_support', 'If the inviter sponsors: sponsorship letter stating the expenses covered (airfare, accommodation, daily expenses or all), with the inviter\'s COE, payslips, 6 months bank statements, bank certificate or business income', $opt),
        ];
        $company = [
            $r('sp_invitation', 'Official invitation letter from the Chinese company: applicant\'s name and passport details, purpose and dates, business activities, company name and address, inviting representative, company stamp and authorised signature'),
            $r('sp_company_reg', 'Chinese company\'s business registration or company ID, if requested', $opt),
            $r('sp_business_docs', 'Meeting schedule, Philippines-China company correspondence, purchase orders, contracts or transaction records, if applicable', $opt),
        ];
        $note = 'All documents must be clear and readable. Requirements may differ by nationality, circumstances and visa category, and the Chinese Embassy or Visa Application Center may ask for more. Visa approval is not guaranteed.';

        return [
            // Keys kept from the earlier China sheet: open files keep their checklist.
            'china_tourist' => $variant('Tourist, Philippine passport, first-time', 'tourist', [
                ...$phPassport, ...$psa, $r('other_civil', 'Other supporting civil documents, if applicable', $opt),
                ...$bank, $r('itr', 'BIR-stamped Income Tax Return (ITR), if applicable', $opt), $employment, $business, $travel,
            ], $inviter, $minor, $note),
            'china_tourist_reapply' => $variant('Tourist, Philippine passport, re-application', 'tourist', [
                $r('orig_passport', 'Original current Philippine passport'), ...$previous, $photos,
                ...$bank, $r('other_financial', 'Other proof of financial capacity, if applicable', $opt), $travel,
                ...$psa, $r('employment_cert', 'Updated Certificate of Employment, if employed', $opt), $r('business_reg', 'Business documents, if self-employed / business owner', $opt),
            ], $inviter, $minor, $note),
            'china_foreign_tourist' => $variant('Tourist, foreign passport, first-time', 'tourist', [
                ...$foreignPassport, ...$phResidence, ...$bank, $foreignIncome, $travel,
            ], $inviter, $minor, $note),
            'china_foreign_tourist_reapply' => $variant('Tourist, foreign passport, re-application', 'tourist', [
                $r('orig_passport', 'Original current foreign passport'), ...$previous, $photos, ...$phResidence, ...$bank, $foreignIncome, $travel,
            ], $inviter, $minor, $note),
            'china_business' => $variant('Business, Philippine passport', 'business', [
                ...$phPassport, ...$psa, ...$previous,
                $r('employment_cert', 'If employed: Certificate of Employment (position, salary, employment date), recent payslips and company ID', $opt),
                $r('business_reg', 'If business owner: DTI or SEC registration, Mayor\'s / business permit, BIR registration, business bank statements and proof of operations / income', $opt),
                ...$bank, $r('flight_hotel', 'Round-trip flight reservation, hotel / accommodation details and proposed business travel itinerary'),
            ], $company, null, $note),
            'china_foreign_business' => $variant('Business, foreign passport', 'business', [
                ...$foreignPassport, ...$previous, ...$phResidence,
                $r('income_proof', 'If employed: COE, payslips and company ID; if business owner: business registration, permit and proof of operations / income', $opt),
                ...$bank, $r('flight_hotel', 'Round-trip flight reservation, hotel / accommodation details and proposed business travel itinerary'),
            ], $company, null, $note),
        ];
    })(),

    // New Zealand Visa Document Checklist (December 2026): by visa type and who pays. Its own flow is in config/visa_flows.php.
    'New Zealand' => (function () use ($r, $variant): array {
        $applicant = fn (bool $employed) => [
            $r('passport_copy', 'Passport copy', ['doc' => 'passport_scan']),
            $r('photos', 'Passport-size photo'),
            $r('bank_statements', 'Bank statements for the past 6 months'),
            $r('bank_cert', 'Bank certificate addressed to the New Zealand Embassy'),
            $r('psa_birth', 'Birth certificate'),
            $r('psa_marriage', 'Marriage certificate, if married', ['optional' => true]),
            $r('gov_id', 'National ID or any government-issued ID'),
            ...($employed
                ? [$r('employment_cert', 'COE'), $r('company_id', 'Company ID')]
                : [$r('employment_cert', 'Certificate of Employment (COE), if employed', ['optional' => true])]),
            $r('itr', 'Latest ITR'),
            ...($employed ? [] : [$r('business_reg', 'Business registration and proof of business, if business owner', ['optional' => true])]),
            $r('ties', 'Proof of ties to the Philippines / proof of property ownership'),
            // Additional requirements for all applicants.
            $r('student_docs', 'Student: Certificate of Enrollment and copy of School ID', ['optional' => true]),
            $r('senior_id', 'Senior Citizen: copy of Senior Citizen ID', ['optional' => true]),
        ];
        $inviter = fn (bool $sponsoring) => [
            $r('sp_invitation', $sponsoring ? 'Invitation and sponsorship letter' : 'Invitation letter'),
            $r('sp_passport', 'Passport copy'),
            $r('sp_nz_status', 'New Zealand residence status / visa proof'),
            $r('sp_address', 'Proof of residential address'),
            $r('sp_relationship', 'Proof of relationship, if applicable', ['optional' => true]),
            ...($sponsoring ? [
                $r('sp_income', 'Proof of income / financial capacity'),
                $r('sp_bank_statements', 'Bank statements, if applicable', ['optional' => true]),
            ] : []),
        ];
        $sponsor = [
            $r('sp_passport', 'Passport copy'),
            $r('sp_residence_id', 'Residence ID copy, if foreign national', ['optional' => true]),
            $r('sp_employment_cert', 'COE, if employed', ['optional' => true]),
            $r('sp_itr', 'Latest ITR'),
            $r('sp_business_reg', 'Business registration and proof of business, if business owner', ['optional' => true]),
            $r('sp_bank_statements', 'Bank statements for the past 6 months'),
            $r('sp_bank_cert', 'Bank certificate addressed to the New Zealand Embassy'),
            $r('sp_relationship', 'Proof of relationship to the applicant'),
        ];
        $company = [
            $r('sp_business_reg', 'Business registration'),
            $r('sp_rep_id', 'Passport or ID copy of company representative'),
            $r('sp_bank_statements', 'Bank statements for the past 6 months'),
        ];
        $note = 'All documents must be submitted as clear and readable scanned copies. Additional documents may be required depending on the applicant\'s circumstances or upon request. Verify requirements against the latest official Immigration New Zealand guidelines.';

        return [
            // The key of the earlier single New Zealand list, so a file opened on it keeps its checklist.
            'nz_tourist' => $variant('Tourist Visa – Self-Funded', 'tourist', $applicant(false), [], null, $note),
            'nz_tourist_sponsored' => $variant('Tourist Visa – Sponsored', 'tourist', $applicant(false), $sponsor, null, $note),
            'nz_visit_relatives' => $variant('Visiting Relatives – Self-Funded', 'family', $applicant(false), $inviter(false), null, $note),
            'nz_visit_relatives_sponsored' => $variant('Visiting Relatives – Sponsored by Inviter', 'family', $applicant(false), $inviter(true), null, $note),
            'nz_business' => $variant('Business Visa – Company Sponsored', 'business', $applicant(true), $company, null, $note),
        ];
    })(),
];

// Each Schengen country is its own destination, "Netherlands (Schengen)" (App\Support\Schengen): its lists, written
// above as "Netherlands: Tourist – Self-Funded", go under it with the country taken off the visa type.
foreach ($checklists['Schengen (Europe)'] ?? [] as $key => $list) {
    [$schengenCountry, $type] = explode(': ', $list['label'], 2);
    $checklists["$schengenCountry (Schengen)"][$key] = ['label' => $type] + $list;
}
unset($checklists['Schengen (Europe)']);

return $checklists;
