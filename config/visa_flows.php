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
 *  - appearance:        whether the embassy asks for an appointment and biometrics
 *  - asks_inviter:      the file records whether the client has an inviter (Step 0 lists the inviter's documents)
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
    ],

];
