<?php

/*
 * Destinations whose Non-Immigrant visa AMEGA files through a partner accredited agency (the liaison): AMEGA assesses
 * the client and collects the documents, hands the documents and the visa fee to the agency, and the agency files at
 * the visa centre and pays the embassy. The agency returns the passport with the result.
 *
 * Japan: since 7 April 2025 applications are filed through the Japan Visa Application Centre (JVAC, run by VFS Global)
 * or by an agency affiliated with a registered travel organisation; the temporary visitor visa for Filipinos is free,
 * visa-centre and handling fees apply (Embassy of Japan in the Philippines).
 * Korea: applications go to the Korea Visa Application Center (KVAC, Taguig) in person or through a travel agency.
 *
 * On a file for one of these destinations: Step 0 explains the process, Submission records the hand-over (agency,
 * date, visa fee paid to it with the receipt, its reference) before the submission, and Results records the date the
 * agency returned the passport.
 */
return [
    'Japan' => [
        'filed_at' => 'Japan Visa Application Centre (JVAC, VFS Global)',
        'note' => 'The temporary visitor visa for Filipinos is free; the visa centre and handling fees are paid through the agency.',
    ],
    'Korea' => [
        'filed_at' => 'Korea Visa Application Center (KVAC, Taguig)',
        'note' => 'The KVAC visa fee is paid through the agency.',
    ],
];
