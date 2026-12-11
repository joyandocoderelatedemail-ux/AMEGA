<?php

/*
 * The E-Visa flow per destination, from the counter's guides (Drive: E-Visa flow; India e-Visa Application Guide,
 * Vietnam E-Visa Application Process, Thailand E-Visa Application Process). A destination listed here gets, on its
 * E-Visa files:
 *  - visa_types: chosen at Step 1, kept on the file (purpose) and printed on the agreement;
 *  - entries:    true when the visa is Single or Multiple entry (chosen at Step 1, kept as entry_type);
 *  - eligibility: what to check before opening the file (Step 1);
 *  - documents:  the checklist at Step 3 (Collect Documents): each is uploaded or ticked received before moving on;
 *  - portal / details / processing: the official website, what is entered on it, and how long it takes (Step 4).
 * Any other destination keeps the open E-Visa flow (documents named by the agent, no fixed list).
 */
return [
    'India' => [
        'portal' => ['label' => 'India e-Visa (official portal)', 'url' => 'https://indianvisaonline.gov.in/evisa/tvoa.html'],
        'processing' => '5 to 7 business days',
        'visa_types' => [
            'tourist' => 'Tourist',
            'business' => 'Business',
            'student' => 'Student',
            'medical' => 'Medical',
        ],
        'entries' => false,
        'eligibility' => [
            "Check the applicant's nationality and passport to see whether an India visa is required.",
        ],
        'documents' => [
            'passport' => 'Passport',
            'photo' => 'Passport size photo (1 pc)',
            'hotel' => 'Hotel accommodation',
            'flight' => 'Flight ticket',
        ],
        'details' => [
            'Initial registration: nationality, passport type, port of departure and arrival, email address and purpose of visit',
            'Personal and passport details',
            'Address, hotel address and parents\' details',
            'Educational background and occupation (employment details if employed, school details if a student)',
            'Pay the visa fee online',
        ],
    ],

    'Vietnam' => [
        'portal' => ['label' => 'Vietnam E-Visa website', 'url' => 'https://www.vietnam-evisa.org/'],
        'processing' => 'about 3 business days',
        'visa_types' => [
            'tourist' => 'Tourist E-Visa (DL), up to 90 days',
            'business' => 'Business E-Visa (DN1 / DN2), up to 90 days',
        ],
        'entries' => true,
        'eligibility' => [
            "Check whether the applicant's nationality needs a Vietnam visa.",
            'Philippine passport holders enter Vietnam visa-free for up to 21 days: an E-Visa is needed only for a longer stay or multiple entries.',
            'A Tourist E-Visa does not allow paid work in Vietnam.',
        ],
        'documents' => [
            'passport' => 'Copy of passport',
            'photo' => 'Passport size picture',
            'flight' => 'Confirmed ticket',
            'hotel' => 'Confirmed hotel accommodation',
        ],
        'details' => [
            'Personal details and passport information',
            'Upload the passport copy and the passport size picture',
            'Contact information and the address in Vietnam',
            'Emergency contact details',
            'Review everything, then pay the visa and service fees',
        ],
    ],

    'Thailand' => [
        'portal' => ['label' => 'Thai e-Visa (official website)', 'url' => 'https://www.thaievisa.go.th/'],
        'processing' => 'varies by the applicant\'s location; the Thai Embassy or Consulate may ask for more documents',
        'visa_types' => [
            'tourist' => 'Tourist E-Visa (TR), up to 60 days per stay',
            'business' => 'Business E-Visa (Non-Immigrant B), up to 90 days per stay',
        ],
        'entries' => true,
        'eligibility' => [
            "Check the applicant's nationality and passport, and whether a Thailand visa is required: some nationalities are visa-exempt.",
            'The applicant must apply while outside Thailand, and the Thai e-Visa service must be available for their current location.',
            'A Business E-Visa needs an invitation letter from a Thailand-registered company and its registration documents.',
        ],
        'documents' => [
            'passport' => 'Copy of passport',
            'photo' => 'Passport size photo',
            'hotel' => 'Hotel accommodation booking',
            'flight' => 'Flight ticket / itinerary',
        ],
        'details' => [
            'Create an account on the website',
            'Personal details, passport information, travel details and contact information',
            'Upload the passport copy, the passport size photo and the supporting documents (a retiree adds a recent bank statement)',
            'Check everything, then pay the visa fee online (generally non-refundable)',
        ],
    ],
];
