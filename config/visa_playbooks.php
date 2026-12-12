<?php

/**
 * Country playbooks for the Non-Immigrant flow, from the counter's own
 * step-by-step sheets. Keys are the destination names on the fee schedule.
 *
 * `tasks` are what staff tick off inside each stage (id => label); a stage
 * cannot advance until its tasks are ticked. `notes` are reminders shown on the
 * stage. `fees` are what the embassy or portal charges, for the client, and are
 * separate from the counter's own fee schedule.
 */
$assessment = [
    'return_intent' => 'Applicant can prove they intend to return to the Philippines after the visit',
    'funds' => 'Applicant has sufficient funds to cover the stay',
    'no_work_intent' => 'Applicant has no intention to work or immigrate',
];

return [
    // New Zealand Visa Application Process (December 2026), steps 6 to 11: the online application, prepared with the client.
    'New Zealand' => [
        'portal' => 'Immigration New Zealand online services (with a RealMe account)',
        'fees' => ['Visa fee: paid online on submission (AMEGA pays it, after the admin approves it)'],
        'tasks' => [
            'drafting' => [
                'details_complete' => 'Application details complete: everything needed for the New Zealand application gathered',
                'portal_account' => 'New Zealand visa portal account created or accessed (RealMe and Immigration New Zealand online services)',
                'group_chat' => 'Client group chat created for updates, document follow-ups and coordination',
                'form_drafted' => "Online application drafted from the applicant's information and documents",
                'docs_uploaded' => 'Supporting documents uploaded to the New Zealand visa portal',
                'client_review' => 'Application sent to the client for review, and the client confirmed it',
            ],
        ],
        'notes' => [
            'drafting' => [
                'Immigration New Zealand online application portal: https://www.immigration.govt.nz/formshelp/skilled-migrant/online-services-login',
                'RealMe account registration: https://www.realme.govt.nz/',
            ],
            'lodged' => ['Submit the application online only once the client has approved it, then pay the New Zealand visa fee.'],
            'result' => ['Immigration New Zealand decides: Approved (visa granted) or Declined (visa not granted).'],
        ],
    ],

    // Japan Visa Application Process Flow (December 2026), steps 4 to 12.
    'Japan' => [
        'portal' => 'Japan Visa Application Centre (authorized submission channel)',
        'fees' => ['Visa centre service fee: as charged by the Japan Visa Application Centre'],
        'tasks' => [
            'requirements' => [
                'docs_reviewed' => 'Documents checked for consistency: names, dates, addresses, passport details, travel dates, occupation and funding; anything missing, unclear, expired or conflicting asked about',
            ],
            'drafting' => [
                'form_drafted' => 'MOFA Visa Application Form drafted exactly as the passport shows, and reviewed with the client before signature',
                'guarantee' => 'Letter of Guarantee drafted and signed by the guarantor, or not applicable',
                'itinerary' => 'MOFA Travel Itinerary prepared: one row per day with activity plan, contact and accommodation',
                'purpose_letters' => 'Invitation letter and other purpose letters prepared, or not applicable',
                'quality_check' => 'Final quality check: form, guarantee, itinerary, invitation and documents agree; signatures and photos in place',
            ],
            'lodged' => [
                'receipt_kept' => 'Application submitted through the authorized channel; receipt or tracking reference kept',
                'monitored' => 'Application monitored; any request for documents or clarification answered',
            ],
            'result' => [
                'visa_checked' => 'Visa checked: name, passport number, validity, number of entries and permitted stay (or the refusal explained)',
                'client_notified' => 'Client notified and the passport released',
            ],
        ],
        'notes' => [
            'drafting' => [
                'Use the official MOFA forms (Visa Application Form, Letter of Guarantee, Travel Itinerary); do not alter their wording or omit fields.',
                'MOFA visa forms: https://www.mofa.go.jp/j_info/visit/visa/visaforms/index.html',
            ],
            'lodged' => [
                'Embassy of Japan in the Philippines, visa information: https://www.ph.emb-japan.go.jp/itpr_en/visa.html',
                'Do not promise the client a specific approval date.',
            ],
        ],
    ],

    // South Korea Visa Application Step-by-Step Guide (office, November 2026).
    'Korea' => [
        'portal' => 'Korea Visa Application Center (KVAC), through the liaison agency',
        'fees' => [
            'KVAC visa fee: paid through the liaison agency',
        ],
        'tasks' => [
            'requirements' => [
                'forms_signed' => 'KVAC Visa Application Form and Data Privacy Consent Form filled in (personal, passport, travel and inviter details) and signed',
                'sponsor_docs' => 'Documents gathered for the sub-category, with the inviter / sponsor documents where there is one in Korea',
            ],
            'drafting' => [
                'cross_checked' => 'Names, passport numbers, travel dates and sponsor details cross-checked across the form and every document',
                'fees_settled' => 'Assistance and processing fees settled',
            ],
            'result' => [
                'status_tracked' => 'Status tracked on the Korea Visa Portal until the passport is released',
                'client_notified' => 'Client notified and the passport released',
            ],
        ],
        'notes' => [
            'requirements' => [
                'KVAC Application Form and Data Privacy Consent Form: https://visaforkorea-mn.com/upload/Application%20Form_DPCF_KVAC2024_3.pdf',
            ],
            'result' => [
                'Korea Visa Portal, application status: https://www.visa.go.kr/openPage.do?MENU_ID=10301',
            ],
        ],
    ],

    // China Visa Application Process Flow (office, November 2026), steps 6 to 12.
    'China' => [
        'portal' => 'Chinese Visa Application Service Center, Manila (online portal, then the visa centre)',
        'fees' => ['China visa fee: paid at the Chinese Visa Application Service Center on submission'],
        'tasks' => [
            'drafting' => [
                'draft_prepared' => 'China visa application prepared from the information and supporting documents the applicant gave',
                'client_confirmed' => 'Draft application details sent to the client for checking, and the client confirmed them',
                'uploaded_submitted' => 'Required documents uploaded to the China Visa Application Service Center online portal and the application submitted for initial review',
                'portal_certified' => 'Portal certification / confirmation received, allowing the application to proceed',
            ],
            'lodged' => [
                'center_submission' => 'Submitted at the visa centre by passport nationality: Philippine passport by the AMEGA Liaison Officer; foreign passport by the applicant in person (original passport, appearance or biometrics as instructed)',
                'client_informed' => 'Client told whether personal appearance or biometrics are required',
            ],
            'result' => [
                'result_monitored' => 'Application monitored until the Chinese Embassy / Consulate released the decision',
                'passport_collected' => 'Passport collected from the visa centre; client told it is ready and its return coordinated',
            ],
        ],
        'notes' => [
            'requirements' => [
                'Chinese Embassy in the Philippines, visa requirements: https://ph.china-embassy.gov.cn/eng/lsfw/visas/',
                'Official tourism checklist: https://services.vfsglobal.com/one-pager/philippines/china/english/pdf/Tourism-Checklist.pdf',
                'Official business checklist: https://services.vfsglobal.com/one-pager/philippines/china/english/pdf/Business-Checklist.pdf',
            ],
            'drafting' => [
                'Chinese Visa Application Service Center, Manila: https://www.visaforchina.cn/MNL4_EN/',
            ],
            'result' => [
                'Visa approval is not guaranteed: the Chinese Embassy or Consulate makes the final decision.',
            ],
        ],
    ],

    // Australia Visa Step-by-Step Guide (December 2026), steps 4 to 10.
    'Australia' => [
        'portal' => 'ImmiAccount',
        'fees' => ['Visa fee: AUD 250.00, paid online on submission (AMEGA pays it, after the admin approves it)'],
        'tasks' => [
            'drafting' => [
                'immi_account' => 'ImmiAccount created',
                'application_started' => 'Visa application started in the ImmiAccount for the selected sub-category',
                'saved_verified' => 'Application form saved and checked with the applicant; corrections and added details made',
                'docs_uploaded' => 'Verified supporting documents uploaded to the ImmiAccount application',
            ],
            'lodged' => [
                'biometrics' => 'Biometrics booked and done (first-time applicants, or when the Australian Embassy asks), or not required',
            ],
            'result' => [
                'monitored' => 'ImmiAccount and application status monitored until the visa result',
            ],
        ],
        'notes' => [
            'drafting' => ['Create the ImmiAccount here: https://online.immi.gov.au/lusc/login'],
            'lodged' => ['Submit the application and pay the visa fee of AUD 250.00.'],
        ],
    ],

    'Canada' => [
        'portal' => 'IRCC online account (IRCC portal; Permanent Residence portal for PR)',
        'fees' => ['Government visa fee and, where asked, the biometric fee: paid online on submission (AMEGA pays them, after the admin approves it)'],
        'tasks' => [
            'drafting' => [
                'ircc_account' => 'Official IRCC online account created or accessed for the applicant',
                'form_prepared' => "Online application completed with the applicant's personal, employment, financial, travel and sponsor information",
                'docs_uploaded' => 'Verified supporting documents uploaded to the IRCC portal, clear, complete and in the correct sections',
                'client_review' => 'Application sent to the client for checking, corrections made, and the client confirmed it',
            ],
            'lodged' => [
                'biometrics_checked' => 'Biometrics checked: appointment scheduled and attended, or not required',
                'additional_requirements' => 'Additional requirements (medical examination, further documents) monitored, or none asked for',
            ],
            'result' => [
                'monitored' => 'Application monitored on the IRCC account and the applicant told of any required action',
            ],
        ],
        'notes' => [
            'drafting' => [
                'IRCC account information: https://www.canada.ca/en/immigration-refugees-citizenship/services/application/ircc-accounts.html',
                'IRCC portal: https://portal-portail.apps.cic.gc.ca/',
                'Permanent Residence portal: https://prson-srpel.apps.cic.gc.ca/en/login',
            ],
            'lodged' => ['Confirm the government visa fee, pay it, and submit the application through the correct IRCC portal only once the client has confirmed it.'],
            'result' => [
                'APPROVED: inform the applicant and assist with the next steps according to IRCC instructions.',
                'REFUSED: inform the applicant, review the official refusal letter, and explain the decision.',
            ],
        ],
    ],

    'USA' => [
        'portal' => 'DS-160 (CEAC) and U.S. Travel Docs',
        'fees' => ['Visa fee: USD 185, paid at the designated bank (RCBC); AMEGA pays it after the admin approves the payment'],
        'tasks' => [
            'pending' => $assessment,
            'requirements' => [
                'passport_checked' => 'Original passport checked and in good condition',
                'photos' => '2 pcs 2x2 pictures received',
                'cover_page' => 'Cover page prepared',
            ],
            'drafting' => [
                'ds160_drafted' => 'DS-160 drafted through CEAC (Application ID and security question saved)',
                'ds160_confirmed' => 'DS-160 confirmation page (barcode) saved',
                'travel_docs_account' => 'U.S. Travel Docs account created (Non-Immigrant Visa)',
                'draft_sent' => 'Draft sent to the applicant to check and confirm the details',
            ],
            'lodged' => [
                'appointment_booked' => 'Biometric and interview appointment scheduled; confirmation page printed',
                'docs_prepared' => 'Appointment documents prepared: DS-160 confirmation, fee receipt, appointment page, passport, 2 pcs 2x2 pictures',
                'briefing_booked' => 'Briefing / practice interview with the visa consultant booked (2 weeks before the interview)',
                'attended' => 'Applicant attended the biometrics and interview',
            ],
            'result' => [
                'visa_checked' => 'Visa details checked on the returned passport',
            ],
        ],
        'notes' => [
            'lodged' => ['The applicant learns at the interview whether they were approved. Processing after that takes several days to a few weeks; the status can be tracked on the U.S. Visa Information and Appointment Services site.'],
        ],
    ],

    // Schengen Visa General Application Process Flow (December 2026).
    'Schengen (Europe)' => [
        'portal' => 'VFS Global, BLS International, TLScontact or direct embassy submission',
        'fees' => ['Visa fee and the visa center service charges: coordinated at the appointment'],
        'tasks' => [
            'pending' => [
                'country_identified' => 'Main destination confirmed: the only country, the country of the main purpose or longest stay, or the first entry if the stays are equal',
                'background_assessed' => "Applicant's personal, employment and financial background assessed; self-funded or sponsored decided",
                'history_checked' => 'Previous Schengen visas and any refusals checked',
                'insurance_arranged' => 'Travel insurance arranged by AMEGA, or the client\'s own checked against the requirements',
            ],
            'agreement' => [
                'registered' => 'Client registered and a group chat created',
            ],
            'drafting' => [
                'form_prepared' => 'Application form prepared, details encoded, and supporting documents organized for the visa type',
                'client_confirmed' => 'Details sent to the client for review, corrections made, and the client confirmed before booking',
            ],
            'lodged' => [
                'platform_registered' => 'Registered on the submission channel (VFS Global, BLS International, TLScontact or the embassy) and the appointment confirmed',
                'final_check' => 'Final document check: organized per embassy requirements and complete and ready for submission',
                'released_briefed' => 'Documents released to the client and briefed on the appointment, biometrics and interview',
                'submitted' => 'Documents submitted at the appointment and the confirmation / tracking number recorded',
            ],
            'result' => [
                'monitored' => 'Application monitored; additional document requests handled and passport tracking recorded',
                'visa_checked' => 'Visa checked (validity, entries, permitted stay) or the refusal reasons recorded, and the client notified',
                'cfo_pdos' => 'CFO or PDOS appointment set, if applicable',
            ],
        ],
        'notes' => [
            'pending' => ['A long-term visa (over 90 days) follows the destination country\'s national process, not the short-stay Schengen procedure.'],
            'lodged' => ['After the documents are submitted, processing usually takes 10 to 45 calendar days or more, depending on volume.'],
            'result' => ['If refused, explain possible next steps such as reapplication or appeal where applicable.'],
        ],
    ],

    // A long-term Schengen country visa (Type D / MVV / residence permit): the destination's national process.
    'Schengen National Visa' => [
        'portal' => "The destination's national authority and its embassy or visa center",
        'fees' => ['National visa fee: as set by the destination, paid at the embassy or visa center'],
        'tasks' => [
            'pending' => [
                'authority_confirmed' => "National process confirmed with the destination's authority (IND, Swedish Migration Agency, cantonal migration office, Italian immigration office, France-Visas Type D or the German Embassy)",
                'eligibility_checked' => "Family reunification eligibility checked: the sponsor's nationality or residence status and the relationship qualify",
            ],
            'agreement' => [
                'registered' => 'Client registered and a group chat created',
            ],
            'drafting' => [
                'national_form' => "National visa or residence permit application prepared on the authority's form or portal",
                'prior_authorization' => 'Prior authorization (Nulla Osta, IND decision, residence permit approval) obtained, or not required',
                'client_confirmed' => 'Details sent to the client for review, corrections made, and the client confirmed',
            ],
            'lodged' => [
                'appointment_confirmed' => 'Embassy or visa center appointment confirmed',
                'final_check' => 'Final document check: complete and organized per the national visa checklist',
                'submitted' => 'Documents submitted at the appointment and the confirmation / tracking number recorded',
            ],
            'result' => [
                'monitored' => 'Application monitored with the embassy and the national authority; additional requests handled',
                'decision_recorded' => 'Decision recorded and the client notified',
            ],
        ],
        'notes' => [
            'pending' => ['This is the national (Type D) process of the destination, not the short-stay Schengen procedure: the Schengen main-destination rule does not apply, and its own authority decides.'],
        ],
    ],
];
