<?php

/*
 * The Immigrant service (Visa Assistance), one entry per visa type, from the office's guides in Drive > IMMIGRANT VISA
 * (November 2026): each type's "Simplified Process" and its "Checklist and Fees".
 *
 * Every type walks the same stages (VisaApplication::SERVICE_STAGES['immigrant']); its own steps fit them:
 *  - agreement:    the assessment, the signed service agreement and the service fee
 *  - requirements: the document checklist and the Acknowledgment of Documents
 *  - drafting, lodged, appointment: the type's own phases, named by 'steps', ticked off from 'tasks'
 *  - result:       the decision, the briefing and closing the file
 * The service fee is fully paid before the 'appointment' stage.
 *
 * Keys: form (its application form, App\Support\ImmigrantForms; the widow(er) visa has none) and form_each (every person
 * on the file applies on their own form, not only the main applicant), country (as the file's destination), label, petitioner (what the other party is called), check (Step 0, what to
 * confirm first), price (the fee on the Fees page: a part of its name), dependent_price (the same for each dependent,
 * null where the office has none), excluded (government and medical fees the client pays, not on our bill), steps (the
 * titles of Steps 4 to 7), tasks, links (official websites, per stage), records (what the file keeps at a stage:
 * column => [label, type, required]), reminders, documents (section => [id => label, or [label, optional]]).
 */

$ifAny = fn (string $label): array => ['label' => $label, 'optional' => true];

$usPassport = 'Copy of passport: bio page and all used pages with amendments, visas and entry/exit stamps (current and old)';
$petitionerPassport = 'Copy of passport: bio page and all used pages with amendments, visas and entry/exit stamps';
$photos = '2 pcs 2x2 photo (colored, white background)';
$bank6 = 'Proof of income: bank certification with bank statements for the past 6 months';

/** The applicant's proof of income and civil papers, shared by the US, UK and Australia partner checklists. */
$income = [
    'bank' => $bank6,
    'employment_cert' => 'Proof of income: employment certification',
    'pay_slip' => 'Proof of income: pay slip',
    'itr' => 'Proof of income: income tax return',
    'leave' => 'Leave of absence',
    'company_profile' => $ifAny('Company profile (if in business)'),
    'business_reg' => $ifAny('Business registration: mayor\'s permit, DTI, barangay clearance (if in business)'),
];
$petitionerIncome = [
    'bank' => $bank6,
    'employment_cert' => 'Proof of income: employment certification',
    'company_profile' => $ifAny('Company profile (if in business)'),
    'business_reg' => $ifAny('Business registration: mayor\'s permit, DTI, barangay clearance (if in business)'),
    'itr_3y' => 'Income tax return for the last 3 years',
];
$relationship = [
    'pictures' => 'Proof of relationship: pictures',
    'conversation' => 'Proof of relationship: conversation',
    'remittances' => 'Proof of relationship: remittances',
];
$loveStory = ['love_story' => 'Love story (how your relationship started)'];
$usPetitioner = fn (bool $couple): array => [
    'passport' => $petitionerPassport,
    ...($couple ? $loveStory : []),
    'photos' => $photos,
    ...$petitionerIncome,
    'drivers_license' => 'Driver\'s license',
    'civil' => $ifAny($couple ? 'PSA birth certificate / marriage certificate, to prove the relationship (if any)' : 'Birth certificate / naturalization / marriage certificate, to prove the relationship (if any)'),
    'divorce' => $ifAny('Divorce paper (if any)'),
];
$usApplicant = fn (bool $couple, bool $nbi): array => [
    'passport' => $usPassport,
    'photos' => $photos,
    ...$income,
    ...($couple ? $loveStory : []),
    'birth' => 'PSA birth certificate',
    'cenomar' => 'PSA CENOMAR / marriage certificate',
    'children' => $ifAny('PSA birth certificate of children (if any)'),
    ...($nbi ? ['nbi' => 'NBI clearance'] : []),
    'assets' => 'Other proof of assets',
    'previous_visa' => $ifAny('Copy of previous visa (if any)'),
    'gov_id' => 'Government ID',
];

$usUscis = ['label' => 'USCIS', 'url' => 'https://www.uscis.gov/'];
$usCeac = ['label' => 'CEAC immigrant visa portal', 'url' => 'https://ceac.state.gov/iv/'];
$usTravelDocs = ['label' => 'US Travel Docs, immigrant visa', 'url' => 'https://www.ustraveldocs.com/ph/en/immigrant-visa'];
$medicalUnder15 = ['SLEC medical examination (15 and older / under 15)', 'PHP 29,995 / PHP 13,910'];
$i130Fees = [
    ['Form I-130, online filing', '$625 (about PHP 39,838)'],
    ['Form I-130, paper filing', '$675 (about PHP 43,025)'],
    ['NVC Affidavit of Support fee (Form I-864)', '$120 (about PHP 7,649)'],
    ['DS-260 immigrant visa application fee, per applicant', '$325 (about PHP 20,716)'],
    ['USCIS Immigrant Fee, per applicant', '$235 (about PHP 14,979)'],
];
$assessed = fn (string $eligibility): array => [
    'eligible' => $eligibility,
    'fees_explained' => 'Fees and timelines explained, and the document checklist given to the client',
    'group_chat' => 'Client group chat opened',
];
$cfo = 'Client reminded to complete the CFO registration before departure (by us or by the client, as the client decides)';

/** The I-130 route, the same for a spouse and for family: petition, CEAC / NVC, then the Embassy interview. */
$i130 = fn (bool $spouse): array => [
    'steps' => ['USCIS Petition (I-130)', 'CEAC & National Visa Center', 'Interview, Medical & Biometrics', 'Visa Issuance & Case Closure'],
    'tasks' => [
        'agreement' => $assessed($spouse ? 'CR-1 / IR-1 eligibility assessed' : 'Petitioner\'s status, the qualifying relationship and the visa category verified'),
        'drafting' => [
            'accounts' => 'Dedicated email and USCIS online account set up',
            'i130' => 'Forms I-130 and I-130A drafted, with the '.($spouse ? 'proofs of a bona fide marriage' : 'relationship evidence').' organized',
            'reviewed' => 'Draft checked and confirmed by the '.($spouse ? 'client' : 'petitioner'),
            'filing_fee' => 'USCIS filing fee paid with the petitioner\'s own credit card',
            'submitted' => 'Petition submitted and the receipt number logged',
            'uscis' => 'USCIS status monitored; any Request for Evidence (RFE) answered',
            'approved' => 'I-130 approved; NVC case number and Welcome Letter received',
        ],
        'lodged' => [
            ...($spouse ? [] : ['priority_date' => 'Visa availability / priority date checked, and the need for a joint sponsor assessed']),
            'ds260' => 'DS-260 and Form I-864 drafted; financial and civil documents complete',
            'reviewed' => 'Client reviewed and signed off the DS-260 and I-864',
            'nvc_fees' => 'NVC fees paid and shown as PAID in CEAC',
            'uploaded' => 'DS-260 submitted; I-864, financial evidence and civil records uploaded to CEAC',
            'dq' => 'Any rejected file uploaded again; Documentarily Qualified (DQ) status received',
        ],
        'appointment' => [
            'notice' => 'Interview appointment letter received and the US Travel Docs account registered',
            'medical' => 'SLEC medical exam scheduled and done',
            'biometrics' => 'Biometrics scheduled and attended',
            'practice' => 'Practice interview held, and the client\'s documents released to them',
            'interview' => 'U.S. Embassy interview attended with the originals; any 221(g) request answered',
        ],
        'result' => [
            'visa_checked' => 'Issued visa checked for accuracy, and the latest entry date explained',
            'immigrant_fee' => 'Client told to pay the USCIS Immigrant Fee',
            'briefing' => $spouse ? 'Arrival briefing given; a CR-1 holder told about Form I-751' : 'Arrival briefing given, with how the Green Card is delivered',
            'cfo' => $cfo,
        ],
    ],
    'links' => ['drafting' => [$usUscis], 'lodged' => [$usCeac], 'appointment' => [$usTravelDocs]],
    'records' => [
        'drafting' => [
            'lodged_at' => ['Petition submitted on', 'date', true],
            'portal_reference' => ['USCIS receipt number', 'text', true],
            'embassy_reference' => ['NVC case number', 'text', true],
        ],
        'appointment' => [
            'biometrics_at' => ['Biometrics date', 'date', false],
            'appointment_at' => ['U.S. Embassy interview date', 'date', true],
        ],
    ],
];

return [
    'us_spouse' => [
        'form' => 'us_petition',
        'country' => 'USA',
        'label' => 'Spouse Visa (CR-1 / IR-1)',
        'petitioner' => 'Petitioner (U.S. spouse)',
        'check' => [
            'The marriage qualifies for a CR-1 or IR-1 visa.',
            'The petitioner has a personal credit card: the USCIS filing fee is paid with it.',
        ],
        'price' => 'Spouse Visa',
        'dependent_price' => 'Dependent',
        'excluded' => [...$i130Fees, ['SLEC medical', 'PHP 29,995']],
        ...$i130(true),
        'reminders' => [
            'NVC fees must clear before anything is submitted in CEAC.',
            'A CR-1 holder files Form I-751 within the 90 days before the 2-year Green Card expires.',
        ],
        'documents' => ['applicant' => $usApplicant(true, true), 'petitioner' => $usPetitioner(true), 'both' => $relationship],
    ],

    'us_fiance' => [
        'form' => 'us_fiance',
        'country' => 'USA',
        'label' => 'Fiancé(e) Visa (K-1)',
        'petitioner' => 'Petitioner (U.S. citizen fiancé(e))',
        'check' => [
            'The petitioner is a U.S. citizen.',
            'The couple met in person within the last 2 years.',
            'They will marry within 90 days of the arrival in the U.S.',
        ],
        'price' => 'Fiancé(e) Visa',
        'dependent_price' => 'Dependent',
        'excluded' => [
            ['USCIS filing fee (Form I-129F)', '$675 (about PHP 43,025)'],
            ['Visa application fee (MRV)', '$265 (about PHP 16,891)'],
            ['SLEC medical', 'PHP 29,995'],
        ],
        'steps' => ['Petition Packet (I-129F)', 'USCIS Processing & Embassy Transfer', 'DS-160, Interview & Medical', 'Visa Issuance & Case Closure'],
        'tasks' => [
            'agreement' => $assessed('Petitioner\'s U.S. citizenship and K-1 eligibility confirmed'),
            'drafting' => [
                'i129f' => 'Form I-129F, both Letters of Intent to Marry and proof of meeting in person within 2 years prepared',
                'reviewed' => 'Draft packet reviewed by the petitioner, revisions made, and Form G-1450 printed',
                'mailed_petitioner' => 'Final packet mailed to the petitioner to sign and to fill in Form G-1450',
                'returned' => 'Signed packet back; the signed Form G-1450 verified',
                'mailed_uscis' => 'Complete I-129F packet mailed to USCIS, with the date and tracking logged',
            ],
            'lodged' => [
                'uscis' => 'Petition monitored by email; any Request for Evidence (RFE) answered',
                'approved' => 'I-129F petition approved',
                'transfer' => 'NVC case number received and the transfer to the U.S. Embassy Manila monitored',
                'prepared' => 'Applicant prepared for the Embassy stage',
            ],
            'appointment' => [
                'ds160' => 'DS-160 prepared and the MRV visa fee paid',
                'scheduled' => 'US Travel Docs account registered and the Embassy interview booked',
                'medical' => 'SLEC medical exam done, and biometrics if required',
                'practice' => 'Practice briefing held, and the client\'s documents released to them',
                'interview' => 'U.S. Embassy interview attended and its result monitored',
            ],
            'result' => [
                'visa_checked' => 'Issued K-1 visa verified',
                'briefing' => 'Client advised to marry the same petitioner within 90 days of entry, and Adjustment of Status explained',
                'cfo' => $cfo,
            ],
        ],
        'links' => [
            'drafting' => [$usUscis],
            'lodged' => [['label' => 'CEAC, DS-160', 'url' => 'https://ceac.state.gov/GenNIV/Default.aspx']],
            'appointment' => [['label' => 'CEAC, DS-160', 'url' => 'https://ceac.state.gov/GenNIV/Default.aspx'], $usTravelDocs],
        ],
        'records' => [
            'drafting' => [
                'lodged_at' => ['Packet mailed to USCIS on', 'date', true],
                'portal_reference' => ['Mailing tracking number', 'text', true],
            ],
            'lodged' => ['embassy_reference' => ['NVC case number', 'text', true]],
            'appointment' => [
                'biometrics_at' => ['Biometrics date (if required)', 'date', false],
                'appointment_at' => ['U.S. Embassy interview date', 'date', true],
            ],
        ],
        'reminders' => [
            'Form I-129F is filed by mail with the Form G-1450 the petitioner signed. No USCIS online account is needed.',
            'The applicant must marry the same petitioner within 90 days of arriving in the U.S.',
        ],
        'documents' => ['applicant' => $usApplicant(true, false), 'petitioner' => $usPetitioner(true), 'both' => $relationship],
    ],

    'us_family' => [
        'form' => 'us_petition',
        'country' => 'USA',
        'label' => 'Family-Based Visa',
        'petitioner' => 'Petitioner (relative in the U.S.)',
        'check' => [
            'The petitioner\'s status and the qualifying relationship are verified.',
            'The visa category is known. A Family Preference category waits for its priority date before an interview is scheduled.',
            'The petitioner has a personal credit card: the USCIS filing fee is paid with it.',
        ],
        'price' => 'Family-Based Visa',
        'dependent_price' => 'Dependent',
        'excluded' => [...$i130Fees, $medicalUnder15],
        ...$i130(false),
        'reminders' => ['Family Preference categories depend on the priority date: the interview is scheduled only once a visa is available.'],
        'documents' => ['applicant' => $usApplicant(false, true), 'petitioner' => $usPetitioner(false), 'both' => $relationship],
    ],

    'us_widow' => [
        'country' => 'USA',
        'label' => 'Widow(er) Visa (IW-1)',
        'petitioner' => 'Deceased U.S. citizen spouse',
        'check' => [
            'The marriage certificate, the U.S. citizen spouse\'s death certificate and proof of U.S. citizenship are reviewed.',
            'Form I-360 is filed within 2 years of the spouse\'s death.',
            'The email used for the Embassy inquiry is active.',
        ],
        'price' => 'Widow(er) Visa',
        'dependent_price' => 'Dependent',
        'excluded' => [
            ['Form I-360, petition for the widow(er) of a U.S. citizen', '$515 (about PHP 32,826)'],
            ['DS-260 immigrant visa application fee, per applicant', '$325 (about PHP 20,716)'],
            ['USCIS Immigrant Fee, per applicant', '$235 (about PHP 14,979)'],
            $medicalUnder15,
        ],
        'steps' => ['Embassy Inquiry & Submission', 'Petition Review & NVC', 'Medical & Interview', 'Visa Issuance & Case Closure'],
        'tasks' => [
            'agreement' => [
                'eligible' => 'Marriage certificate, death certificate and proof of U.S. citizenship reviewed: the client is eligible',
                'fees_explained' => 'Fees and timelines explained, and the document checklist given to the client',
            ],
            'drafting' => [
                'inquiry' => 'Inquiry and required forms submitted as the U.S. Embassy instructs, with an active email',
                'schedule' => 'Document submission schedule received and the client informed',
                'packet' => 'Complete packet organized and filed at the Embassy appointment',
            ],
            'lodged' => [
                'review' => 'Petition review by the Embassy or USCIS monitored; any additional document submitted',
                'approved' => 'Petition approval notice received',
                'nvc' => 'NVC case details received and the immigrant visa fee paid',
                'ds260' => 'DS-260 and the civil and sponsorship files submitted in CEAC until Documentarily Qualified (DQ)',
            ],
            'appointment' => [
                'notice' => 'Interview notice received; the client informed and given the final interview checklist',
                'medical' => 'SLEC medical exam scheduled and done',
                'registered' => 'VAC and visa delivery registration completed, and every original checked',
                'interview' => 'U.S. Embassy Manila interview attended with the originals; result or 221(g) instructions monitored',
            ],
            'result' => [
                'released' => 'Client informed that the passport and visa are released',
                'immigrant_fee' => 'Client told to pay the USCIS Immigrant Fee before departing',
                'briefing' => 'Travel and entry deadlines explained',
                'cfo' => $cfo,
            ],
        ],
        'links' => [
            'drafting' => [['label' => 'U.S. Embassy immigrant visa inquiry form', 'url' => 'https://ph.usembassy.gov/visas/immigrant-visa-inquiry-form/']],
            'lodged' => [$usCeac],
            'appointment' => [$usTravelDocs],
        ],
        'records' => [
            'drafting' => ['lodged_at' => ['Documents submitted to the Embassy on', 'date', true]],
            'lodged' => ['embassy_reference' => ['NVC case number', 'text', true]],
            'appointment' => ['appointment_at' => ['U.S. Embassy interview date', 'date', true]],
        ],
        'reminders' => ['The client pays the USCIS Immigrant Fee before departing, and enters the U.S. before the visa expires.'],
        'documents' => [
            'applicant' => [
                'passport' => 'Valid passport and copy of the bio page and all used pages with amendments, visas and entry/exit stamps (current and old)',
                'photos' => $photos,
                'birth' => 'PSA birth certificate',
                'marriage' => 'PSA marriage certificate to the deceased U.S. citizen spouse',
                'advisory' => 'PSA Advisory on Marriages (CRS Form 5) / CENOMAR',
                'prior_marriages' => $ifAny('Termination of any prior marriage: annulment decree, divorce paper or death certificate (if any)'),
                'children' => $ifAny('PSA birth certificate of eligible unmarried children under 21 (if any)'),
                'nbi' => 'NBI clearance (valid for travel abroad), and foreign police certificates if applicable',
                'gov_id' => 'Government-issued ID',
            ],
            'petitioner' => [
                'death' => 'Certified copy of the U.S. citizen spouse\'s death certificate (within 2 years of filing Form I-360)',
                'citizenship' => 'Proof of the spouse\'s U.S. citizenship: U.S. passport, U.S. birth certificate or certificate of naturalization',
                'prior_marriages' => $ifAny('Proof that the spouse\'s prior marriages ended: divorce decree or death certificate (if any)'),
                'i130' => $ifAny('Copy of an earlier Form I-130 receipt or approval notice (if one was filed)'),
            ],
            'both' => [
                'pictures' => 'Proof of the marriage and shared life: photos together (wedding, family gatherings, travels)',
                'records' => 'Proof of the marriage and shared life: communication records, letters, remittances, or joint financial / property documents',
            ],
        ],
    ],

    'uk_settlement' => [
        'form' => 'uk_settlement',
        'form_each' => true,
        'country' => 'United Kingdom',
        'label' => 'Settlement Visa (Spouse / Partner)',
        'petitioner' => 'Sponsor in the UK',
        'check' => [
            'The sponsor\'s UK status and the qualifying marriage, civil partnership or relationship are verified.',
            'The sponsor\'s income or savings meet the financial requirement, and there is a home in the UK.',
            'The applicant has an approved English test, or is exempt.',
        ],
        'price' => 'Settlement Visa',
        'dependent_price' => null,
        'excluded' => [
            ['Family / spouse visa, from outside the UK', '£2,064'],
            ['Adult dependent relative, from outside the UK', '£3,635'],
            ['Indefinite Leave to Remain, per person including dependents', '£3,226'],
            ['Immigration Health Surcharge (IHS)', 'As charged by UKVI'],
        ],
        'steps' => ['Application Preparation & Approval', 'Visa Fee, IHS & Online Submission', 'Biometrics & Monitoring', 'Decision, Travel & Case Closure'],
        'tasks' => [
            'agreement' => $assessed('Sponsor\'s UK status, the relationship, finances, accommodation and the applicant\'s English verified'),
            'drafting' => [
                'financial' => 'Sponsor\'s income and bank statements checked against the financial requirement',
                'english' => 'Approved English language test, or the exemption, confirmed',
                'account' => 'UKVI online account created or opened, email verified, and the client\'s access confirmed',
                'form' => 'Online UK Family Visa form completed and the evidence organized',
                'reviewed' => 'Client checked the application and the corrections were made',
                'uploaded' => 'Labelled, readable documents uploaded to the UKVI portal, if required',
                'approved' => 'Client\'s final approval of the application and documents received, before any payment',
            ],
            'lodged' => [
                'fees' => 'UK visa fee and Immigration Health Surcharge (IHS) paid',
                'submitted' => 'Online application submitted and the receipts saved',
            ],
            'appointment' => [
                'booked' => 'Visa Application Centre (VAC) appointment booked; the client reminded to bring the passport and confirmation',
                'biometrics' => 'Biometrics submitted',
                'monitored' => 'UKVI email updates monitored; any requested document sent before its deadline',
            ],
            'result' => [
                'notified' => 'Client told of the decision, with the eVisa guide',
                'travel' => 'Visa validity and conditions explained, with the travel window, the UK arrival and the eVisa access',
                'extension' => 'Visa expiry noted, and the client told what the FLR(M) extension needs',
                'cfo' => $cfo,
            ],
        ],
        'links' => [
            'drafting' => [
                ['label' => 'GOV.UK, proof of income for a partner', 'url' => 'https://www.gov.uk/uk-family-visa/proof-income-partner'],
                ['label' => 'UKVI online application', 'url' => 'https://visas-immigration.service.gov.uk/product/set-o'],
            ],
            'lodged' => [['label' => 'UKVI online application', 'url' => 'https://visas-immigration.service.gov.uk/product/set-o']],
        ],
        'records' => [
            'lodged' => [
                'lodged_at' => ['Application submitted on', 'date', true],
                'portal_reference' => ['UKVI application reference', 'text', true],
            ],
            'appointment' => ['appointment_at' => ['Biometrics appointment (VAC)', 'date', true]],
        ],
        'reminders' => [
            'The visa fee and the Immigration Health Surcharge are both paid before the online submission.',
            'The client enters the UK while the entry clearance is valid, and keeps the relationship and financial evidence up to date for FLR(M) and ILR.',
        ],
        'documents' => [
            'applicant' => [
                'passport' => $usPassport,
                'photos' => $photos,
                ...$income,
                ...$loveStory,
                'birth' => 'PSA birth certificate',
                'cenomar' => 'PSA CENOMAR / marriage certificate',
                'children' => $ifAny('PSA birth certificate of children (if any)'),
                'nbi' => 'NBI clearance',
                'assets' => 'Other proof of assets',
                'gov_id' => 'Government ID',
                'education' => 'Education evidence: elementary, high school and college diplomas',
                'tb_test' => 'TB test result',
                'english_test' => 'English test result',
            ],
            'petitioner' => [
                'passport' => $petitionerPassport,
                ...$loveStory,
                'bank' => $bank6,
                'employment_cert' => 'Proof of income: employment certification (employer\'s address and contact details, date started, position, compensation)',
                'pay_slip' => 'Proof of income: pay slips for the last 6 months',
                'company_profile' => $ifAny('Company profile (if in business)'),
                'business_reg' => $ifAny('Business registration (if in business)'),
                'itr_3y' => 'Income tax return for the last 3 years',
                'drivers_license' => 'Driver\'s license',
                'residence' => 'Proof of residence in the UK: lease contract or title',
                'civil' => $ifAny('Birth certificate / marriage certificate, to prove the relationship (if any)'),
                'divorce' => $ifAny('Divorce paper (if any)'),
            ],
            'both' => $relationship,
        ],
    ],

    'au_partner' => [
        'form' => 'au_partner',
        'country' => 'Australia',
        'label' => 'Partner Visa (Subclass 820/801)',
        'petitioner' => 'Sponsor in Australia',
        'check' => [
            'The applicant is in Australia: this is the onshore partner visa.',
            'The applicant\'s current visa status and conditions are checked.',
            'The relationship qualifies.',
        ],
        'price' => 'Partner Visa',
        'dependent_price' => null,
        'excluded' => [['Government visa fee', 'AUD 13,210']],
        'steps' => ['ImmiAccount & Application', 'Visa Fee, Submission & Sponsorship', 'Monitoring, Medical & Biometrics', 'Subclass 820 & Permanent 801'],
        'tasks' => [
            'agreement' => $assessed('Applicant confirmed onshore in Australia; visa status, conditions and the relationship verified'),
            'drafting' => [
                'pillars' => 'Evidence gathered for the financial, household, social and commitment pillars',
                'account' => 'ImmiAccount created or opened, email code verified, authentication set, and the client\'s access confirmed',
                'form' => 'Online Subclass 820/801 form, sponsorship details and the relationship statement drafted',
                'reviewed' => 'Client checked the draft and statements, and the revisions were made',
                'approved' => 'Client\'s final approval of the application received',
                'uploaded' => 'Clear, labelled documents uploaded to the ImmiAccount and checked complete',
            ],
            'lodged' => [
                'fee' => 'Partner visa fee paid',
                'submitted' => 'Combined Subclass 820/801 application lodged; the TRN and receipt saved',
                'sponsorship' => 'Sponsor\'s separate sponsorship application and identity records submitted through ImmiAccount',
            ],
            'appointment' => [
                'monitored' => 'ImmiAccount monitored; any requested document sent before its deadline',
                'medical' => 'Health examination and biometrics scheduled and done',
                'evidence' => 'Updated relationship evidence submitted, or not requested',
            ],
            'result' => [
                'granted_820' => 'Subclass 820 granted; the grant notice given to the client and the conditions explained',
                'stage_2' => 'Updated relationship evidence submitted for Stage 2, once eligible',
                'granted_801' => 'Permanent Subclass 801 granted',
            ],
        ],
        'links' => [
            'drafting' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
            'lodged' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
            'appointment' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
        ],
        'records' => [
            'lodged' => [
                'lodged_at' => ['Application lodged on', 'date', true],
                'portal_reference' => ['Transaction Reference Number (TRN)', 'text', true],
            ],
            'appointment' => ['appointment_at' => ['Medical / biometrics date', 'date', false]],
        ],
        'reminders' => ['Evidence on all four relationship pillars is kept up to date until the permanent Subclass 801 is granted.'],
        'documents' => [
            'applicant' => [
                'passport' => $usPassport,
                'photos' => '2 pcs passport-sized photo (colored, white background)',
                ...$loveStory,
                ...$income,
                'company_id' => 'Company ID',
                'civil' => 'PSA birth certificate / marriage certificate',
                'children' => $ifAny('PSA birth certificate of children (if any)'),
                'police' => 'NBI clearance, and a police clearance from any country stayed in for more than 6 months',
                'assets' => 'Other proof of assets',
                'previous_visa' => $ifAny('Copy of previous visa (if any)'),
                'gov_id' => 'Government ID',
            ],
            'petitioner' => [
                'passport' => $petitionerPassport,
                ...$loveStory,
                'itinerary' => 'Travel itinerary',
                'police' => 'Police clearance',
                'bank' => $bank6,
                'itr' => 'Proof of income: income tax return',
                'company_profile' => $ifAny('Company profile (if in business)'),
                'business_reg' => $ifAny('Business registration (if in business)'),
                'drivers_license' => 'Driver\'s license',
                'civil' => $ifAny('Birth certificate / marriage certificate, to prove the relationship (if any)'),
                'form_888' => 'Form 888 (statutory declaration by a supporting witness)',
            ],
            'both' => $relationship,
        ],
    ],

    'au_citizenship' => [
        'form' => 'au_citizenship',
        'form_each' => true,
        'country' => 'Australia',
        'label' => 'Citizenship by Descent (Form 118)',
        'petitioner' => 'Australian parent',
        'check' => [
            'A parent was an Australian citizen: the applicant qualifies by descent.',
            'The applicant may be in or outside Australia. Note which.',
            'Documents not in English need an English translation.',
        ],
        'price' => 'Citizenship by Descent',
        'dependent_price' => null,
        'excluded' => [
            ['Form 118, first applicant', 'AUD 380 (about PHP 16,146)'],
            ['Each sibling applying at the same time', 'AUD 160 (about PHP 6,798)'],
            ['Payment surcharge', 'Depends on the payment method'],
        ],
        'steps' => ['ImmiAccount & Application', 'Application Fee & Submission', 'Biometrics, Monitoring & Requests', 'Decision & Citizenship Certificate'],
        'tasks' => [
            'agreement' => $assessed('Eligibility by descent verified, and whether the applicant is onshore or offshore noted'),
            'drafting' => [
                'translations' => 'Identity, birth and parent citizenship records checked; English translations ready where needed',
                'account' => 'ImmiAccount created or opened with the applicant\'s email, code verified and two-factor set',
                'form' => 'Personal, parentage and background details entered in the online form',
                'reviewed' => 'Applicant checked the form and declarations, revisions made, and signed off',
                'uploaded' => 'Documents and translations uploaded under the right categories, and a final check done',
            ],
            'lodged' => [
                'fee' => 'Australian citizenship application fee paid',
                'submitted' => 'Application lodged through ImmiAccount and the payment receipt saved',
            ],
            'appointment' => [
                'biometrics' => 'Biometrics, medical or character assessment done, or not requested',
                'monitored' => 'ImmiAccount and email monitored; any requested document sent before its deadline',
                'dna' => 'DNA testing done on the Department\'s official instructions, or not requested',
            ],
            'result' => [
                'informed' => 'Applicant informed of the decision and the next steps',
                'certificate' => 'Citizenship certificate issued and its delivery monitored',
            ],
        ],
        'links' => [
            'drafting' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
            'lodged' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
            'appointment' => [['label' => 'ImmiAccount', 'url' => 'https://online.immi.gov.au/lusc/login']],
        ],
        'records' => [
            'lodged' => [
                'lodged_at' => ['Application lodged on', 'date', true],
                'portal_reference' => ['ImmiAccount reference (TRN)', 'text', true],
            ],
            'appointment' => ['appointment_at' => ['Biometrics or assessment date (if requested)', 'date', false]],
        ],
        'reminders' => ['DNA testing is arranged only after official instructions from the Department.'],
        'documents' => [
            'applicant' => [
                'orig_passport' => 'Original passport',
                'passport' => 'Copy of passport, all pages',
                'photos' => '2 pcs passport-sized photo (colored, white background)',
                'app_form' => 'Application form (prepared by AMEGA)',
                'birth' => 'PSA birth certificate, issued within a year',
                'baptismal' => 'Baptismal certificate',
                'medical' => 'Medical and hospital records, prescriptions and receipts',
                'immunization' => 'Immunization / vaccination records',
                'baby_book' => 'Baby book',
                'form_1195' => 'Completed Form 1195, signed',
                'gov_id' => 'Government ID',
            ],
            'petitioner' => [
                'au_passport' => 'Current or old passport copy of the Australian citizen parent, all pages',
                'ph_passport' => 'Current or old passport copy of the Filipino parent, all pages',
                'birth' => 'Birth certificate / PSA birth certificate',
                'marriage' => $ifAny('PSA marriage certificate of the parents (if any)'),
                'gov_id' => 'Government ID',
                'au_address' => 'Proof of the parent\'s residential address in Australia',
                'ph_address' => 'Proof of the parent\'s residential address in the Philippines',
                'barangay' => 'Barangay certificate or barangay ID',
                'ties' => 'Proof of ties',
                'consent' => 'Consent letter (prepared by AMEGA)',
            ],
            'both' => [
                'parent_pictures' => 'Proof of relationship: pictures with the Australian parent',
                'pictures' => 'Parents\' relationship: pictures, from the start or the pregnancy until now',
                'conversation' => 'Parents\' relationship: conversation',
                'remittances' => 'Parents\' relationship: remittances',
            ],
        ],
    ],
];
