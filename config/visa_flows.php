<?php

/*
 * Visa Assistance: a destination's own Non-Immigrant flow (App\Support\VisaFlow), from the office's per-country
 * workflow. A country listed here walks its own stages and step titles and follows the rules switched on below;
 * every other destination keeps the standard six stages (VisaApplication::SERVICE_STAGES['visit_visa']).
 *
 *  - stages:            the file's stages, in order (keys from VisaApplication::STATUSES)
 *  - steps:             Step 0 (the inquiry, in the wizard) then one title per stage
 *  - durations:         days => label; the file records one, and its price is the fee-schedule row labelled the same
 *  - document_statuses: Document Collection tracks Pending / Complete Documents / On Hold / For Verification, and
 *                       the file moves on only at Complete Documents
 *  - pays_visa_fee:     AMEGA pays the visa fee out (after its own admin approval) before submission
 *  - visa_payer:        Step 1 asks who pays the visa fee (VisaApplication::VISA_PAYERS) and this is the usual answer; the
 *                       file's answer then decides, in place of pays_visa_fee
 *  - appearance:        whether the embassy asks for an appointment and biometrics
 *  - asks_inviter:      the file records whether the client has an inviter (Step 0 lists the inviter's documents)
 *  - stage_tasks:       the destination's tick-list in config/visa_playbooks.php is shown on each stage, and the stage
 *                       moves on only once every item is ticked
 */
return [

    // UAE Visa Application Process, Standard Operational Workflow (November 2026).
    'United Arab Emirates' => [
        'stages' => ['pending', 'agreement', 'requirements', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Visa Type, Duration & Admin Approval',
            2 => 'Payment & Agreement',
            3 => 'Document Collection',
            4 => 'Document Review, Visa Payment & Submission',
            5 => 'Results',
        ],
        'durations' => [30 => '30 days', 60 => '60 days'],
        'document_statuses' => true,
        'pays_visa_fee' => true,
        'appearance' => false,
        'asks_inviter' => true,
        'visa_payer' => 'amega',
    ],

    // New Zealand Visa Application Process, Operational Workflow (December 2026). Its 13 steps fit the stages
    // here: assessment and visa type (1-3), payment and agreement (4), documents (5), the online application
    // prepared with the client (6-11, ticked off in config/visa_playbooks.php), submission with the visa fee (12),
    // the result (13). AMEGA pays the visa fee online, as for the UAE; there is no embassy appearance.
    'New Zealand' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Visa Type Selection & Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Document Collection & Status Monitoring',
            4 => 'Application Preparation',
            5 => 'Final Submission & Visa Fee Payment',
            6 => 'Results',
        ],
        'document_statuses' => true,
        'pays_visa_fee' => true,
        'appearance' => false,
        'asks_inviter' => true,
        'stage_tasks' => true,
    ],

    // Canada Visa Application Process (November 2026). Its 13 stages fit the steps here: assessment, category and
    // checklist (1-3), payment and agreement (4), documents (5), the IRCC account and online application prepared
    // with the client (6-9, ticked off in config/visa_playbooks.php), the government fee, submission and biometrics
    // (10-11), then monitoring and the result (12-13). Biometrics are only sometimes asked for, so they are ticked
    // off at submission rather than required as an embassy appearance.
    'Canada' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Visa Category Selection & Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Document Collection & Submission Monitoring',
            4 => 'Account Creation & Application Preparation',
            5 => 'Government Fee Payment, Submission & Biometrics',
            6 => 'Application Monitoring & Final Result',
        ],
        'document_statuses' => true,
        'pays_visa_fee' => true,
        'appearance' => false,
        // Biometrics at the visa centre (VFS), without an embassy interview.
        'biometrics' => true,
        'asks_inviter' => true,
        'stage_tasks' => true,
    ],

    // Japan Visa Application Step-by-Step Process Flow (December 2026). Its 12 steps fit the stages here: assessment,
    // sub-category and checklist (1-3), payment and agreement, documents received and reviewed (4), the MOFA forms,
    // letters and final quality check (5-9, ticked off in config/visa_playbooks.php), submission and follow-ups
    // (10-11), then passport release (12). Japan asks for no appearance, and the client pays at the visa centre.
    'Japan' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Sub-Category Selection & Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Receiving & Review of Documents',
            4 => 'Form Preparation & Final Quality Check',
            5 => 'Submission & Monitoring',
            6 => 'Passport Release & Client Notification',
        ],
        'appearance' => false,
        'asks_inviter' => true,
        'stage_tasks' => true,
        'visa_payer' => 'third_party',
    ],

    // South Korea Visa Application Step-by-Step Guide and Flow & Checklist (office, November 2026): the sub-category
    // and sponsor first (Self-Funded, Korean Boyfriend-Sponsored, Self-Employed / Business Owner, Visiting Family,
    // Senior Citizen), the KVAC application and data privacy consent forms, the documents and their verification
    // status, then the packet, passport and fees handed to the liaison agency (config/visa_liaison.php), and the
    // status tracked on the Korea Visa Portal until the passport is released.
    'Korea' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Sub-Category & Sponsorship, Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Application Forms & Documents',
            4 => 'Requirement Verification',
            5 => 'Hand-over to Liaison Agency',
            6 => 'Awaiting Results',
        ],
        'document_statuses' => true,
        'stage_tasks' => true,
        // Filed by the liaison agency: no embassy appearance; biometrics only if KVAC asks (the agent answers per file).
        'appearance' => false,
        'biometrics' => false,
        'asks_inviter' => true,
        'visa_payer' => 'third_party',
    ],

    // China Visa Application Process Flow and China Visa Document Checklist (office, November 2026). Its 12 steps fit
    // the stages here: visa type and entry, passport nationality and first-time / re-application (1-3, the checklist
    // picked at Step 1 holds the last two), payment and agreement (4), documents and their status (5), the draft
    // application, the client's confirmation, the online upload and the portal certification (6-9, ticked off in
    // config/visa_playbooks.php), the visa centre submission by passport nationality (10), then the result and the
    // passport collection (11-12). Appearance and biometrics: only when the centre asks (the agent answers per file).
    'China' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Initial Assessment',
            1 => 'Visa Type, Passport & Application Type, Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Document Submission & Monitoring',
            4 => 'Draft Application, Client Review & Online Submission',
            5 => 'Visa Center Submission',
            6 => 'Visa Result & Passport Collection',
        ],
        'entries' => ['single' => 'Single entry', 'double' => 'Double entry', 'multiple' => 'Multiple entry'],
        'document_statuses' => ['pending', 'requested', 'incomplete', 'complete', 'for_verification', 'on_hold'],
        'stage_tasks' => true,
        'appearance' => false,
        'biometrics' => false,
        'asks_inviter' => true,
        'visa_payer' => 'third_party',
    ],

    // Australia Visa Step-by-Step Guide (December 2026). Here the documents come in and are reviewed before the payment
    // and agreement (steps 1-3); then the ImmiAccount application, saved, checked with the client and uploaded (4-7,
    // ticked off in config/visa_playbooks.php); submission with the AUD 250 visa fee AMEGA pays (8); biometrics only
    // when the embassy asks (9); and the result (10).
    'Australia' => [
        'stages' => ['pending', 'requirements', 'agreement', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Sub-Category Selection',
            1 => 'Initial Assessment & Admin Approval',
            2 => 'Document Collection & Review',
            3 => 'Payment & Service Agreement',
            4 => 'ImmiAccount & Application',
            5 => 'Submission, Visa Fee & Biometrics',
            6 => 'Visa Result',
        ],
        'document_statuses' => true,
        'pays_visa_fee' => true,
        'appearance' => false,
        'asks_inviter' => true,
        'stage_tasks' => true,
    ],

    // Schengen Visa General Application Process Flow (December 2026), for every Schengen country (its checklists are
    // per country). Its 12 steps fit the stages here: visa type and main destination (type selection, 2), the
    // assessment (1), the checklist and document tracking (3) before registration and payment (4), the form and the
    // client's review (5-6), the appointment, final preparation, release and briefing and the submission at the visa
    // center (7-10), then monitoring and the decision (11-12). The applicant appears for biometrics.
    'Schengen (Europe)' => [
        'stages' => ['pending', 'requirements', 'agreement', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Visa Type & Main Destination',
            1 => 'Initial Assessment & Admin Approval',
            2 => 'Document Checklist & Tracking',
            3 => 'Registration & Payment',
            4 => 'Form Preparation & Client Review',
            5 => 'Appointment, Final Preparation & Submission',
            6 => 'Monitoring & Visa Decision',
        ],
        'document_statuses' => true,
        'appearance' => true,
        'asks_inviter' => true,
        'stage_tasks' => true,
    ],

    // A long-term (over 90 days) Schengen country visa, the Type D / MVV / residence permit of each Schengen country
    // checklist: the Schengen process says it follows the destination's national process, not the short-stay one.
    // A visa type takes it with 'flow' => 'Schengen National Visa' (config/visa_checklists.php).
    'Schengen National Visa' => [
        'stages' => ['pending', 'requirements', 'agreement', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Visa Type & National Process',
            1 => 'Eligibility Assessment & Admin Approval',
            2 => 'Document Checklist & Tracking',
            3 => 'Registration & Payment',
            4 => 'National Application & Prior Authorization',
            5 => 'Embassy Appointment & Submission',
            6 => 'Monitoring & Decision',
        ],
        'document_statuses' => true,
        'appearance' => true,
        'asks_inviter' => true,
        'stage_tasks' => true,
    ],

    // USA: the office's US B1/B2 and B1 Domestic Employee checklists (December 2026), run the UAE way (the user's
    // model flow): admin approval, payment and agreement, documents, the DS-160 and appointment account, then the
    // visa fee AMEGA pays (agent asks, admin approves, agent pays) before the biometrics and interview.
    'USA' => [
        'stages' => ['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'],
        'steps' => [
            0 => 'Visa Type Selection',
            1 => 'Initial Assessment & Admin Approval',
            2 => 'Payment & Service Agreement',
            3 => 'Document Collection',
            4 => 'DS-160 & Appointment Account',
            5 => 'Visa Fee, Appointment & Interview',
            6 => 'Result & Passport Release',
        ],
        'pays_visa_fee' => true,
        'appearance' => true,
        'stage_tasks' => true,
    ],
];
