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

return [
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
        'schengen_tourist' => $variant('Tourist', 'tourist', [
            $origPassport, $passportCopy, $photos, $form, $psaBirth, $psaMarriage, $r('travel_insurance', 'Travel insurance'),
            $income('income', 'Proof of financial support', 'Bank certification with bank statements for the past 3 months'),
            $prcId, $prevVisa, $govId, $itinerary, $flightHotel, $r('cover_letter', 'Cover letter: ties in the Philippines'),
        ], [
            $spPassport, $spInvitation, $spObligation, $spIncome(), $spRelationshipDocs, $spRelationship,
            $r('sp_residence', 'Proof of residence in the Schengen country (if any)', ['optional' => true]),
        ], $minor),
        'germany_visit_relative' => $variant('Germany: Visit Relative', 'family', [
            $origPassport, $passportCopy, $photos, $form, $psaBirth, $psaMarriage, $r('travel_insurance', 'Travel insurance'),
            $income('income', 'Proof of financial support', 'Bank certification with bank statements for the past 3 months'),
            $prcId, $prevVisa, $govId, $itinerary, $flightHotel, $coverLetter,
        ], [
            $spPassport, $spInvitation, $r('sp_obligation', 'Formal obligations'), $spIncome(), $spRelationshipDocs, $spRelationship,
            $r('sp_residence', 'Proof of residence in the Schengen country (if any)', ['optional' => true]),
        ], $minor),
    ],

    'Korea' => [
        'korea_tourist' => $variant('Tourist', 'tourist', [
            $origPassport, $passportCopy, $photos, $form, $psaBirth, $psaMarriage,
            $g('income', 'Proof of income', [
                $r('bank_cert', 'Bank certification with ADB, 3 months'),
                $r('bank_statements', 'Bank statements for the past 3 months'),
                $r('itr', 'Income tax return'),
                $r('employment_cert', 'Employment certification (declared: with compensation, address of company, telephone number, email address)'),
                $r('pay_slip', 'Pay slip, 3 months'),
                $r('leave_of_absence', 'Leave of absence'),
                $r('company_id', 'Company ID'),
                $r('company_profile', 'Company profile (business)'),
                $r('business_reg', 'Business registration (Mayors permit, DTI, Brgy. clearance, SEC)'),
            ]),
            $r('prc_ibp_id', 'PRC or IBP ID copy', ['optional' => true]), $prevVisa, $govId, $coverLetter,
        ], [
            $spPassport, $spInvitation,
            $g('sp_income', 'Proof of income', [
                $r('sp_bank_cert', 'Bank certification with ADB'),
                $r('sp_bank_statements', 'Bank statements for the past 3 months'),
                $r('sp_employment_cert', 'Employment certification (declared: with compensation, address of company, telephone number, email address)'),
                $r('sp_company_profile', 'Company profile (business)'),
                $r('sp_business_reg', 'Business registration (Mayors permit, DTI, Brgy. clearance)'),
                $r('sp_itr', 'Income tax return'),
            ]),
            $spRelationshipDocs, $spRelationship,
        ], $minor, 'Fees PHP 3,500 (visa fee and service fee of Amega; other fees excluded).'),
    ],

    'China' => [
        'china_tourist' => $variant('Tourist', 'tourist', [
            $origPassport, $passportCopy, $photos, $formAmega, $psaBirth, $psaMarriage,
            $income('income', 'Proof of financial support', 'Bank certification with bank statements for the past 3 months, issued one month before the planned travel'),
            $prevVisa, $govId, $flightHotel, $coverLetter,
        ], [
            $spPassport, $r('sp_invitation', 'Invitation letter with stamps and the name of the applicant, passport number and date of birth'),
            $spIncome('Bank certification with bank statements for the past 6 months, issued 1 month before the planned travel'),
            $spRelationshipDocs, $spRelationship,
        ], $minor),
        'china_business' => $variant('Business', 'business', [
            $origPassport, $passportCopy, $photos, $formAmega, $psaBirth, $psaMarriage,
            $income('income', 'Proof of financial support', 'Bank certification with bank statements for the past 3 months, issued one month before the planned travel'),
            $prevVisa, $govId, $flightHotel, $coverLetter,
        ], [
            $spPassport, $r('sp_invitation', 'Invitation letter with stamps and the name of the applicant, passport number and date of birth'),
            $spIncome('Bank certification with bank statements for the past 6 months, issued 1 month before the planned travel'),
            $spRelationshipDocs, $spRelationship,
        ], $minor),
    ],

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
