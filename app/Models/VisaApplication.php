<?php

namespace App\Models;

use App\Models\Concerns\HasEditRequests;
use App\Models\Concerns\HasPaymentPlan;
use App\Models\Concerns\NeedsAdminApproval;
use App\Models\Scopes\OwnFilesScope;
use App\Support\Costing;
use App\Support\VisaChecklist;
use App\Support\VisaFlow;
use App\Support\VisaPlaybook;
use App\Support\VisaWorksheets;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A visa assistance counter file. Covers any of the services the counter
 * runs: visit visa, e-Visa, passporting, and US citizenship claims.
 */
#[ScopedBy([OwnFilesScope::class])]
class VisaApplication extends Model
{
    /** The desk whose "view_all" permission lifts OwnFilesScope. */
    public static function ownFilesDesk(): string
    {
        return 'visa_assistance';
    }

    use HasEditRequests, HasFactory, NeedsAdminApproval;
    use HasPaymentPlan;

    /** The services at one counter. */
    public const SERVICE_TYPES = ['visit_visa', 'immigrant', 'e_visa', 'passporting', 'citizenship'];

    /** The services that run the Step 0 to Step 6 process (the same wizard, stepper and stage panels). */
    public const STEP_SERVICES = ['visit_visa', 'immigrant', 'e_visa', 'passporting', 'citizenship'];

    /** The services whose agreement and fee come first: the file opens on them, then goes to the admin and the cashier. */
    public const FEE_FIRST_SERVICES = ['immigrant', 'e_visa', 'passporting', 'citizenship'];

    /** What the counter calls each service. */
    public const SERVICE_LABELS = [
        'visit_visa' => 'Non-Immigrant',
        'immigrant' => 'Immigrant',
        'e_visa' => 'E-Visa',
        'passporting' => 'Passporting',
        'citizenship' => 'Citizenship',
    ];

    /** Visit visa only: the purpose decides the requirement list. */
    public const PURPOSES = ['tourist', 'business', 'family'];

    /** Visit visa only: rush adds a fee and shortens the embassy turnaround. */
    public const PROCESSING_SPEEDS = ['regular', 'rush'];

    /** Citizenship only: a CRBA for an applicant under 18, a first-time US passport for 18 and over (stored in "purpose"). */
    public const CLAIM_TYPES = [
        'crba' => 'CRBA (under 18)',
        'first_passport' => 'First-time US passport (18 and over)',
    ];

    /** Passporting only: two different jobs from here on. */
    public const PASSPORT_TYPES = ['foreign', 'local'];

    /** e-Visa only: the steps are identical, only the file size differs. */
    public const APPLICANT_TYPES = ['individual', 'group'];

    public const PAYMENT_TYPES = ['deposit', 'full'];

    /** How an embassy or processing office answered. */
    public const RESULTS = ['approved', 'denied', 'withdrawn'];

    /** Destinations where no embassy appearance is needed. */
    public const NO_APPEARANCE_COUNTRIES = ['Australia', 'New Zealand'];

    /** Countries the foreign passporting route covers. */
    public const FOREIGN_PASSPORT_COUNTRIES = ['USA', 'Canada', 'Australia', 'United Kingdom'];

    /** Once here the file is done: its status is locked. */
    public const FINISHED_STATUSES = ['released', 'cancelled'];

    /** Where the documents stand at Document Collection, on flows that track it (VisaFlow 'document_statuses'). */
    public const DOCUMENT_STATUSES = [
        'pending' => 'Pending',
        'requested' => 'Requested',
        'incomplete' => 'Incomplete',
        'complete' => 'Complete Documents',
        'on_hold' => 'On Hold',
        'for_verification' => 'For Verification',
    ];

    /** Whether a Non-Immigrant visa is applied for new or renewed (asked at Step 1). */
    public const APPLICATION_KINDS = ['new' => 'New', 'renew' => 'Renew'];

    /** Who pays the visa fee, where Step 1 asks it (a flow with 'visa_payer': Japan, Korea, China and the UAE). */
    public const VISA_PAYERS = ['amega' => 'AMEGA', 'third_party' => 'Third party', 'client' => 'Client'];

    /** Who pays this file's visa fee: the agent's answer, else the country's usual one; null where it is not asked. */
    public function visaPayer(): ?string
    {
        $usual = $this->service_type === 'visit_visa' ? $this->flowRule('visa_payer') : null;

        return $usual === null ? null : ($this->visa_payer ?? $usual);
    }

    /** AMEGA pays the visa fee out, after its own admin approval, before submission. */
    public function paysVisaFee(): bool
    {
        $payer = $this->visaPayer();

        return $payer === null ? (bool) $this->flowRule('pays_visa_fee') : $payer === 'amega';
    }

    /** A third party pays the visa fee where no liaison agency files the application (China, the UAE): recorded on its own. */
    public function recordsThirdPartyPayment(): bool
    {
        return $this->visaPayer() === 'third_party' && $this->liaison() === null;
    }

    /** The visa fee goes to the liaison agency with the documents (Japan and Korea, paid by the third party). */
    public function liaisonTakesFee(): bool
    {
        return $this->liaison() !== null && $this->visaPayer() === 'third_party';
    }

    /**
     * What goes to the liaison agency, for the acknowledgment it signs: each applicant's documents on the file (an
     * upload, or a checklist row ticked as received) with the number of files, then those of the whole file (the
     * inviter's). AMEGA's own papers (agreement, receipts, the client's acknowledgment) are left out.
     *
     * @return list<array{owner: string, documents: array<string, int>}>
     */
    public function liaisonPapers(): array
    {
        $rows = collect($this->checklist()['sections'] ?? [])->flatMap(fn (array $section) => collect($section['rows'])
            ->flatMap(fn (array $row) => isset($row['items']) ? $row['items'] : [$row]))->filter(fn ($row) => isset($row['id'], $row['label']))->pluck('label', 'id');
        $documents = $this->documents->reject(fn ($document) => in_array($document->document_type, ['signed_acknowledgement', 'signed_agreement', 'visa_fee_receipt'], true));
        $name = fn ($document): string => match (true) {
            $document->checklist_item === self::DRAFTED_FORM => 'Visa application form',
            $rows->has((string) $document->checklist_item) => $rows[$document->checklist_item],
            filled($document->remarks) && (str_starts_with((string) $document->checklist_item, 'request:') || $document->document_type === 'other') => $document->remarks,
            default => ucfirst(str_replace('_', ' ', $document->document_type)),
        };
        $papers = function (?int $applicantId, string $owner) use ($documents, $name, $rows): array {
            $filed = $documents->where('visa_applicant_id', $applicantId)->countBy($name)->all();
            // Received on paper, with nothing uploaded for it.
            $ticked = collect(($this->checklist_progress ?? [])[$owner] ?? [])
                ->filter(fn ($tick, $id) => $rows->has((string) $id) && (! empty($tick['orig']) || ! empty($tick['copy'])))
                ->mapWithKeys(fn ($tick, $id) => [$rows[$id] => 0])->all();

            return $filed + $ticked;
        };

        $list = $this->applicants->map(fn ($applicant) => ['owner' => $applicant->full_name, 'documents' => $papers($applicant->id, 'applicant:'.$applicant->id)])->all();
        if (($shared = $papers(null, 'sponsor')) !== []) {
            $list[] = ['owner' => 'Inviter / whole file', 'documents' => $shared];
        }

        return $list;
    }

    /** The visa fee payment is under way or done, so who pays it can no longer change. */
    public function visaPaymentStarted(): bool
    {
        return in_array($this->visa_payout_status, ['requested', 'approved'], true) || $this->visa_paid_out_at !== null || $this->liaison_handed_at !== null;
    }

    /** What the visa fee AMEGA pays still waits on. */
    private function visaPayoutBlocker(): string
    {
        return match ($this->visa_payout_status) {
            'requested' => 'The visa fee payment is waiting for admin approval.',
            'approved' => 'The visa fee payment is approved: pay it, then record it with the receipt.',
            default => 'Request the visa fee payment from the admin, then pay it and record it.',
        };
    }

    /** The statuses most flows track; a flow lists its own with 'document_statuses' => [keys] (China adds Requested and Incomplete). */
    public const STANDARD_DOCUMENT_STATUSES = ['pending', 'complete', 'on_hold', 'for_verification'];

    /**
     * The document statuses this file's flow tracks (key => label), empty when it tracks none.
     *
     * @return array<string, string>
     */
    public function documentStatuses(): array
    {
        $rule = $this->flowRule('document_statuses');
        if (! $rule) {
            return [];
        }
        $keys = is_array($rule) ? $rule : self::STANDARD_DOCUMENT_STATUSES;

        return array_intersect_key(self::DOCUMENT_STATUSES, array_flip($keys));
    }

    /** "Double entry" on a Non-Immigrant file whose destination asks for the entries (China), or null. */
    public function flowEntryLabel(): ?string
    {
        return $this->service_type === 'visit_visa' && $this->entry_type
            ? (VisaFlow::entries($this->destination_country)[$this->entry_type] ?? null)
            : null;
    }

    /** The visa fee AMEGA pays out: asked for by the agent, approved (or returned) by an admin, then paid. */
    public const PAYOUT_STATUSES = ['requested', 'approved', 'returned'];

    public const STATUSES = [
        'pending', 'requirements', 'agreement', 'insurance', 'etravel', 'payment',
        'acknowledged', 'drafting', 'appointment', 'lodged', 'result', 'released', 'cancelled',
    ];

    /**
     * The stages each service walks through, in the counter flowchart's order.
     * Staff record each stage's work on the file before it can advance.
     *
     * @var array<string, list<string>>
     */
    public const SERVICE_STAGES = [
        // Non-Immigrant, six steps: inquiry; agreement and down payment; documents in and
        // acknowledged; forms drafted; submission (fully paid); result and release. The file
        // stays on the last step until it is released, then its status becomes "released".
        // Insurance and e-Travel are add-ons on the file, not stages.
        'visit_visa' => [
            'pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result',
        ],
        // E-Visa: client information, service agreement and fees (sent to the admin, then the cashier), documents, encoding on the site, results.
        'e_visa' => [
            'pending', 'agreement', 'requirements', 'drafting', 'result',
        ],
        // Passporting walks the same steps as E-Visa, with the appointment where E-Visa encodes on the site.
        'passporting' => [
            'pending', 'agreement', 'requirements', 'appointment', 'result',
        ],
        // Citizenship (US citizenship claim) follows the same steps, the appointment being the one at the US Embassy.
        'citizenship' => [
            'pending', 'agreement', 'requirements', 'appointment', 'result',
        ],
        // Immigrant (config/immigrant_visas.php): the agreement and fee, the documents, then the visa type's own phases.
        'immigrant' => [
            'pending', 'agreement', 'requirements', 'drafting', 'lodged', 'appointment', 'result',
        ],
    ];

    /** The Immigrant process, Step 0 to Step 7; a visa type names Steps 4 to 7 its own way (config/immigrant_visas.php). */
    public const IMMIGRANT_STEPS = [
        0 => 'Visa Type & What to Check',
        1 => 'Client Information',
        2 => 'Service Agreement & Fees',
        3 => 'Collect Documents & Acknowledgment',
        4 => 'Petition / Application',
        5 => 'Processing & Submission',
        6 => 'Interview, Medical & Biometrics',
        7 => 'Decision & Case Closure',
    ];

    /** The Immigrant stages worked from the visa type's own tick-list. */
    public const IMMIGRANT_PHASES = ['drafting', 'lodged', 'appointment'];

    /** The Non-Immigrant flow's own names for its stages: Step 0 to Step 5 of the office's processing flow. */
    public const VISIT_VISA_LABELS = [
        'pending' => 'Draft Form & Admin Approval',
        'agreement' => 'Print Booking Agreement',
        'requirements' => 'Receiving of Documents',
        'drafting' => 'Official Website Encoding',
        'lodged' => 'Full Payment, Appointment & Biometrics',
        'result' => 'Results',
        'released' => 'Released',
    ];

    /**
     * The one Non-Immigrant process, Step 0 to Step 6, as the wizard and the file show it: Step 0 (the inquiry, in the
     * wizard) comes before the file exists, then one step per stage. A stage's step number is its place + 1.
     */
    public const VISIT_VISA_STEPS = [
        0 => 'Inquiry & Initial Assessment',
        1 => 'Draft Form & Admin Approval',
        2 => 'Print Booking Agreement',
        3 => 'Receiving of Documents',
        4 => 'Official Website Encoding',
        5 => 'Full Payment, Appointment & Biometrics',
        6 => 'Results',
    ];

    /** Passporting's own names for its stages. */
    public const PASSPORT_LABELS = [
        'pending' => 'Client Information',
        'agreement' => 'Service Agreement & Fees',
        'requirements' => 'Collect Documents & Acknowledgment',
        'appointment' => 'Appointment & Submission',
        'result' => 'Results',
        'released' => 'Released',
    ];

    /** The Passporting process, Step 0 to Step 5: Step 0 (who can apply, the general requirements) comes before the file exists. */
    public const PASSPORT_STEPS = [
        0 => 'Who Can Apply & General Requirements',
        1 => 'Client Information',
        2 => 'Service Agreement & Fees',
        3 => 'Collect Documents & Acknowledgment',
        4 => 'Appointment & Submission',
        5 => 'Results',
    ];

    /** Citizenship's own names for its stages. */
    public const CITIZENSHIP_LABELS = [
        'pending' => 'Client Information',
        'agreement' => 'Service Agreement & Fees',
        'requirements' => 'Collect Documents & Acknowledgment',
        'appointment' => 'Application & Embassy Appointment',
        'result' => 'Results',
        'released' => 'Released',
    ];

    /** The Citizenship process, Step 0 to Step 5. */
    public const CITIZENSHIP_STEPS = [
        0 => 'Who Can Apply & How to Apply',
        1 => 'Client Information',
        2 => 'Service Agreement & Fees',
        3 => 'Collect Documents & Acknowledgment',
        4 => 'Application & Embassy Appointment',
        5 => 'Results',
    ];

    /** E-Visa's own names for its stages. */
    public const E_VISA_LABELS = [
        'pending' => 'Client Information',
        'agreement' => 'Service Agreement & Fees',
        'requirements' => 'Collect Documents & Acknowledgment',
        'drafting' => 'Encoding on the Site',
        'result' => 'Results',
        'released' => 'Released',
    ];

    /** The E-Visa process, Step 0 to Step 5: Step 0 (who can apply, the general requirements) comes before the file exists. */
    public const E_VISA_STEPS = [
        0 => 'Who Can Apply & General Requirements',
        1 => 'Client Information',
        2 => 'Service Agreement & Fees',
        3 => 'Collect Documents & Acknowledgment',
        4 => 'Encoding on the Site',
        5 => 'Results',
    ];

    /** What each stage is called on the counter. */
    public const STAGE_LABELS = [
        'pending' => 'File Opened',
        'requirements' => 'Requirements',
        'agreement' => 'Agreement',
        'insurance' => 'Travel Insurance',
        'etravel' => 'E-Travel',
        'payment' => 'Payment',
        'acknowledged' => 'Acknowledgment',
        'drafting' => 'Drafting of Forms',
        'appointment' => 'DFA Appointment',
        'lodged' => 'Processing',
        'result' => 'Application Result',
        'released' => 'Released',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'reference',
        'created_by',
        'service_type',
        'status',
        'applicant_type',
        'client_name',
        'client_email',
        'client_phone',
        'destination_country',
        'purpose',
        'entry_type',
        'checklist_key',
        'checklist_progress',
        'requires_appearance',
        'requires_biometrics',
        'processing_speed',
        'passport_type',
        'us_citizen_parent',
        'embassy_country',
        'appointment_at',
        'agreement_signed_at',
        'acknowledgement_signed_at',
        'lodged_at',
        'embassy_reference',
        'result',
        'result_at',
        'result_reference',
        'result_validity',
        'insurance_included',
        'insurance_provider',
        'insurance_policy_number',
        'insurance_declined',
        'etravel_reference',
        'biometrics_at',
        'processing_days',
        'drafted_by',
        'drafted_at',
        'encoded_at',
        'encoded_by',
        'portal_reference',
        'assessed_by',
        'assessed_at',
        'playbook_progress',
        'additional_requests',
        'service_fee',
        'visa_fee',
        'rush_fee',
        'insurance_fee',
        'etravel_fee',
        'total_amount',
        'amount_paid',
        'currency',
        'payment_type',
        'remarks',
        'stage_notified_at',
        'approval_status',
        'approval_requested_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'acknowledged_by',
        'acknowledged_at',
        'visa_duration_days',
        'has_inviter',
        'application_kind',
        'visa_payer',
        'documents_status',
    ];

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'requires_appearance' => 'boolean',
            'requires_biometrics' => 'boolean',
            'insurance_included' => 'boolean',
            'insurance_declined' => 'boolean',
            'stage_notified_at' => 'array',
            'appointment_at' => 'datetime',
            'agreement_signed_at' => 'datetime',
            'acknowledgement_signed_at' => 'datetime',
            'drafted_at' => 'datetime',
            'encoded_at' => 'datetime',
            'assessed_at' => 'datetime',
            'biometrics_at' => 'date',
            'playbook_progress' => 'array',
            'checklist_progress' => 'array',
            'additional_requests' => 'array',
            'lodged_at' => 'date',
            'result_at' => 'date',
            'service_fee' => 'decimal:2',
            'visa_fee' => 'decimal:2',
            'rush_fee' => 'decimal:2',
            'insurance_fee' => 'decimal:2',
            'etravel_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'approval_requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'visa_duration_days' => 'integer',
            'has_inviter' => 'boolean',
            'visa_payout_amount' => 'decimal:2',
            'costing_updated_at' => 'datetime',
            'liaison_planned_at' => 'date',
            'liaison_handed_at' => 'date',
            'liaison_returned_at' => 'date',
            'liaison_fee_amount' => 'decimal:2',
            'costing_updated_by' => 'integer',
            'costing_previous_total' => 'decimal:2',
            'costing_amounts_changed' => 'boolean',
            'costing_headcount' => 'integer',
            'agreement_resign_needed' => 'boolean',
            'agreement_reprinted_at' => 'datetime',
            'visa_payout_requested_by' => 'integer',
            'visa_payout_requested_at' => 'datetime',
            'visa_payout_reviewed_by' => 'integer',
            'visa_payout_reviewed_at' => 'datetime',
            'visa_paid_out_at' => 'date',
        ];
    }

    /**
     * The name this file's flow and tick-lists are kept under: the visa type's own (a long-term Schengen visa follows
     * the national process), otherwise the destination's.
     */
    public function flowKey(): ?string
    {
        return $this->isImmigrant() ? null : ($this->checklist()['flow'] ?? $this->destination_country);
    }

    /** The destination's own Non-Immigrant flow (config/visa_flows.php), or null for the standard one. */
    public function flow(): ?array
    {
        return $this->service_type === 'visit_visa' ? VisaFlow::for($this->flowKey()) : null;
    }

    /** One rule of the destination's flow. */
    public function flowRule(string $key): mixed
    {
        return $this->flow()[$key] ?? null;
    }

    /**
     * The destination's tick-list for a stage (a flow with 'stage_tasks', from config/visa_playbooks.php): id => label.
     *
     * @return array<string, string>
     */
    public function stageTasks(?string $stage = null): array
    {
        if ($this->isImmigrant()) {
            return $this->immigrantVisa()['tasks'][$stage ?? $this->status] ?? [];
        }

        // Japan and Korea: the hand-over to the liaison agency replaces the Submission tick-list.
        if (($stage ?? $this->status) === 'lodged' && $this->liaison() !== null) {
            return [];
        }

        if (! $this->flowRule('stage_tasks')) {
            return [];
        }

        return VisaPlaybook::for($this->flowKey())['tasks'][$stage ?? $this->status] ?? [];
    }

    /**
     * The ids ticked on a stage's tick-list.
     *
     * @return list<string>
     */
    public function tickedTasks(?string $stage = null): array
    {
        return array_values((array) (($this->playbook_progress ?? [])[$stage ?? $this->status] ?? []));
    }

    /**
     * What is still unticked on the current stage's tick-list, as labels.
     *
     * @return list<string>
     */
    public function untickedTasks(): array
    {
        return array_values(array_diff_key($this->stageTasks(), array_flip($this->tickedTasks())));
    }

    public function payoutRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visa_payout_requested_by');
    }

    public function payoutReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visa_payout_reviewed_by');
    }

    /** Why the agent cannot ask for the visa fee payout yet, or null when they can. */
    public function payoutRequestBlocker(): ?string
    {
        return match (true) {
            ! $this->paysVisaFee() => 'AMEGA does not pay the visa fee on this file.',
            $this->visa_paid_out_at !== null => 'The visa fee is already paid.',
            $this->visa_payout_status === 'requested' => 'The visa fee payment is already with the admin.',
            $this->visa_payout_status === 'approved' => 'The visa fee payment is already approved: record it once paid.',
            (float) $this->visa_fee <= 0 => 'Enter the visa fee on the file first.',
            ! $this->isFullyPaid() => 'The client must pay in full at the cashier before AMEGA pays the visa fee. Balance: '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.',
            default => null,
        };
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(VisaApplicant::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VisaApplicationDocument::class);
    }

    /** The file's own fees, in the order the costing lists them: column => the line's default description. */
    public const COST_FEES = [
        'service_fee' => 'Service Fee',
        'visa_fee' => 'Visa Fee',
        'rush_fee' => 'Rush Processing Surcharge',
        'insurance_fee' => 'Insurance',
        'etravel_fee' => 'e-Travel',
    ];

    /** The costing lines an admin set when approving the file (see Costing), in their order. */
    public function costLines(): MorphMany
    {
        return $this->morphMany(CostLine::class, 'costable')->orderBy('position')->orderBy('id');
    }

    public function costingUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'costing_updated_by');
    }

    /**
     * The costing as it stands: the saved lines, or the file's own fees before any were saved.
     *
     * @return list<array{id: ?int, fee_key: ?string, description: string, amount: float, remarks: string}>
     */
    public function costingRows(): array
    {
        return Costing::rows($this, self::COST_FEES);
    }

    /**
     * Save the costing an admin sent with the approval. When an amount changed after the client signed the agreement,
     * the signature is cleared: the client signs the new agreement before the file moves on. A change to remarks or
     * descriptions only keeps the signature; the agent is still shown that the agreement can be reprinted.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{changed: bool, amounts_changed: bool, old_total: float, new_total: float, log: list<string>}
     */
    public function applyCosting(array $rows, User $by): array
    {
        if ($refusal = $this->visaFeeCostingRefusal($rows)) {
            throw ValidationException::withMessages(['costing' => $refusal]);
        }

        $result = Costing::apply($this, self::COST_FEES, $rows, $by, (float) $this->amount_paid);

        if ($result['changed']) {
            $resign = $result['amounts_changed'] && $this->agreement_signed_at !== null;
            $this->forceFill([
                'costing_updated_at' => now(),
                'costing_updated_by' => $by->id,
                'costing_previous_total' => $result['old_total'],
                'costing_amounts_changed' => $result['amounts_changed'],
                'costing_headcount' => $this->feeHeadcount(),
                'agreement_reprinted_at' => null,
            ] + ($resign ? ['agreement_signed_at' => null, 'agreement_resign_needed' => true] : []))->save();
        }

        return $result;
    }

    /**
     * A destination where AMEGA pays the visa fee (VisaFlow 'pays_visa_fee') pays the Visa Fee line, so the costing may
     * not empty it, nor change it while a payment of it is with the admin or approved and not yet paid.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function visaFeeCostingRefusal(array $rows): ?string
    {
        if (! $this->paysVisaFee() || $this->visa_paid_out_at !== null) {
            return null;
        }

        $line = collect($rows)->first(fn (array $row): bool => ($row['fee_key'] ?? null) === 'visa_fee');
        $amount = round((float) ($line['amount'] ?? 0), 2);
        $current = round((float) $this->visa_fee, 2);

        return match (true) {
            in_array($this->visa_payout_status, ['requested', 'approved'], true) && $amount !== $current => 'The visa fee payment of '.$this->currency.' '.number_format((float) $this->visa_payout_amount, 2)
                .' is '.($this->visa_payout_status === 'requested' ? 'waiting for approval' : 'approved and not paid yet').'. Leave the Visa Fee line as it is.',
            $current > 0 && $amount <= 0 => 'AMEGA pays the Visa Fee line to the embassy for this destination, so it cannot be 0. Put other costs on their own lines.',
            default => null,
        };
    }

    /**
     * Staff changed the fees on a file the client had already signed for: the signature is cleared, as when the admin
     * changes an amount, and the client signs the new agreement before the file moves on or pays.
     *
     * @param  array<string, mixed>  $before  the fee columns and total_amount as they were
     */
    public function feesChangedAfterSigning(array $before, User $by): bool
    {
        if ($this->agreement_signed_at === null) {
            return false;
        }

        $changed = collect(array_keys(self::COST_FEES))->push('total_amount')
            ->contains(fn (string $column): bool => round((float) ($before[$column] ?? 0), 2) !== round((float) $this->getAttribute($column), 2));
        if (! $changed) {
            return false;
        }

        $this->forceFill([
            'costing_updated_at' => now(),
            'costing_updated_by' => $by->id,
            'costing_previous_total' => (float) ($before['total_amount'] ?? 0),
            'costing_amounts_changed' => true,
            'agreement_reprinted_at' => null,
            'agreement_signed_at' => null,
            'agreement_resign_needed' => true,
        ])->save();

        return true;
    }

    /** Staff changed a fee on a file with costing lines: the lines follow it and the total is their sum again. */
    public function syncCostLines(?int $by = null): void
    {
        Costing::sync($this, self::COST_FEES, $by);
    }

    /** The costing changed and the agreement has not been printed since (or the client must sign again). */
    public function costingNeedsReprint(): bool
    {
        return $this->agreement_resign_needed
            || ($this->costing_updated_at !== null && ($this->agreement_reprinted_at === null || $this->agreement_reprinted_at->lt($this->costing_updated_at)));
    }

    /** A group E-Visa whose costing the admin set for a different number of applicants than it has now. */
    public function costingHeadcountChanged(): bool
    {
        return $this->isEVisaGroup() && $this->costing_headcount !== null && $this->costLines()->exists()
            && $this->feeHeadcount() !== $this->costing_headcount;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The stages this particular file should walk through.
     *
     * @return list<string>
     */
    public function stages(): array
    {
        return $this->flowRule('stages') ?? self::SERVICE_STAGES[$this->service_type] ?? self::STATUSES;
    }

    /**
     * A stage's name on this file: the embassy stages read differently per service.
     */
    public function stageLabel(string $stage): string
    {
        return match (true) {
            // A finished file whose result was a denial is not "released": it says Denied.
            $stage === 'released' && $this->result === 'denied' => 'Denied',
            $this->isImmigrant() && $stage === 'released' => 'Released',
            $this->isImmigrant() && ($at = array_search($stage, $this->stages(), true)) !== false => $this->stepTitles()[$at + 1],
            $this->isEVisa() && isset(self::E_VISA_LABELS[$stage]) => self::E_VISA_LABELS[$stage],
            $this->service_type === 'passporting' && isset(self::PASSPORT_LABELS[$stage]) => self::PASSPORT_LABELS[$stage],
            $this->service_type === 'citizenship' && isset(self::CITIZENSHIP_LABELS[$stage]) => self::CITIZENSHIP_LABELS[$stage],
            $this->liaison() !== null && isset(self::LIAISON_LABELS[$stage]) => self::LIAISON_LABELS[$stage],
            // A destination's own flow names each stage by its step title (Step N is the stage at place N - 1).
            $this->flow() !== null && ($at = array_search($stage, $this->stages(), true)) !== false => $this->flowRule('steps')[$at + 1] ?? ucfirst($stage),
            $this->usesSteps() && isset(self::VISIT_VISA_LABELS[$stage]) => self::VISIT_VISA_LABELS[$stage],
            $stage === 'released' && $this->service_type === 'e_visa' => 'e-Visa Released',
            $stage === 'released' && $this->service_type === 'passporting' => 'Passport Released',
            $stage === 'agreement' && $this->service_type === 'e_visa' => 'Booking Agreement',
            default => self::STAGE_LABELS[$stage] ?? ucfirst(str_replace('_', ' ', $stage)),
        };
    }

    /**
     * Put the file's client on it as the next applicant (the primary one on an
     * empty file), filled from their client profile where there is one, so
     * staff don't retype someone the counter already knows.
     */
    public function addClientAsApplicant(?User $client = null): VisaApplicant
    {
        $number = ((int) $this->applicants()->max('applicant_number')) + 1;

        if ($client && ($client->first_name || $client->last_name)) {
            $name = [
                'first_name' => $client->first_name ?: $client->last_name,
                'middle_name' => $client->middle_name,
                'last_name' => $client->last_name ?: $client->first_name,
                'suffix' => $client->suffix,
            ];
        } else {
            // Only a full name on file: the last word is taken as the surname.
            $parts = preg_split('/\s+/', trim((string) ($client?->name ?: $this->client_name))) ?: [];
            $lastName = count($parts) > 1 ? array_pop($parts) : ($parts[0] ?? 'Applicant');
            $name = ['first_name' => implode(' ', $parts) ?: $lastName, 'last_name' => $lastName];
        }

        return $this->applicants()->create($name + [
            'applicant_number' => $number,
            'is_primary' => $number === 1,
            'date_of_birth' => $client?->date_of_birth,
            'gender' => $client?->gender,
            'nationality' => $client?->nationality,
            'passport_number' => $client?->passport_number,
            'passport_expiry_date' => $client?->passport_expiry,
            'passport_country' => $client?->passport_country,
        ]);
    }

    /**
     * The stages this file has finished: every one before its current stage,
     * and the last one once the file reaches it. A cancelled file has none.
     *
     * @return list<string>
     */
    public function completedStages(): array
    {
        $stages = $this->stages();

        if ($this->isReleasedVisit()) {
            return $stages;
        }

        $current = array_search($this->status, $stages, true);

        if ($current === false) {
            return [];
        }

        // Elsewhere the last stage is done on arrival; a Non-Immigrant file's waits for its release.
        $lastIsDone = $current === count($stages) - 1 && ! $this->usesSteps();

        return array_slice($stages, 0, $lastIsDone ? $current + 1 : $current);
    }

    /**
     * When staff last emailed the client that this stage was done.
     */
    public function stageNotifiedAt(string $stage): ?Carbon
    {
        $sentAt = $this->stage_notified_at[$stage] ?? null;

        // Stored with its offset (older entries are UTC), so show it in local time.
        return $sentAt ? Carbon::parse($sentAt)->setTimezone(config('app.timezone')) : null;
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->stageLabel((string) $this->status);
    }

    /**
     * The documents the Requirements stage waits for. There are none: what a client hands in differs per client
     * and country, so the agent files whatever applies in the Document Checklist (nothing holds the file).
     *
     * @return list<array{type: string, label: string, per_applicant: bool}>
     */
    public function requiredDocuments(): array
    {
        return match (true) {
            // E-Visa, Passporting and Non-Immigrant have no fixed list: the agent files what applies.
            $this->isFeeFirst(), $this->usesSteps() => [],
            default => [
                ['type' => 'passport_scan', 'label' => 'Passport copy', 'per_applicant' => true],
            ],
        };
    }

    /**
     * Required documents not filed yet, as "Passport copy — Juan Dela Cruz".
     *
     * @return list<string>
     */
    public function missingDocuments(): array
    {
        if ($this->isImmigrant()) {
            return array_values(array_map(fn (array $row) => $row['label'].' — '.$row['section'],
                array_filter(array_merge(...array_values($this->immigrantChecklist())), fn (array $row) => ! $row['done'] && ! $row['optional'])));
        }

        // An E-Visa destination with a guide (config/evisa_countries.php) has its own checklist.
        if ($this->eVisaGuide()) {
            return array_values(array_map(fn (array $row) => $row['label'], array_filter($this->eVisaChecklist(), fn (array $row) => ! $row['done'])));
        }

        $documents = $this->documents;
        $missing = [];

        foreach ($this->requiredDocuments() as $required) {
            if (! $required['per_applicant']) {
                if (! $documents->contains('document_type', $required['type'])) {
                    $missing[] = $required['label'];
                }

                continue;
            }

            foreach ($this->applicants as $applicant) {
                $filed = $documents->contains(fn ($document) => $document->document_type === $required['type']
                    && $document->visa_applicant_id === $applicant->id);

                if (! $filed) {
                    $missing[] = "{$required['label']} — {$applicant->full_name}";
                }
            }
        }

        return $missing;
    }

    /**
     * Why the file cannot leave its current stage yet, or null when that
     * stage's work is recorded and it may advance.
     */
    public function stageBlocker(): ?string
    {
        // Nothing moves on until the admin has approved the file.
        if ($held = $this->approvalBlocker('advanced')) {
            return $held;
        }

        // An amount changed after the client signed: the client signs the new agreement first.
        if ($this->agreement_resign_needed) {
            return 'The amounts changed after the client signed. Print the new agreement and record that the client signed it.';
        }

        if ($this->isImmigrant()) {
            return $this->immigrantBlocker();
        }

        if ($this->isFeeFirst()) {
            return $this->eVisaBlocker();
        }

        if ($this->usesSteps()) {
            return $this->visitVisaBlocker();
        }

        return match ($this->status) {
            'pending' => $this->applicants->isEmpty()
                ? 'Add at least one applicant to the file.'
                : null,
            'requirements' => ($missing = $this->missingDocuments()) !== []
                ? 'Still missing: '.implode('; ', $missing).'.'
                : null,
            'agreement' => $this->agreement_signed_at ? null : 'Record that the client signed the agreement.',
            'insurance' => ($this->insurance_declined || filled($this->insurance_policy_number))
                ? null
                : 'Record the insurance policy, or that the client declined insurance.',
            'etravel' => filled($this->etravel_reference) ? null : 'Enter the e-Travel reference.',
            'payment' => $this->isFullyPaid()
                ? null
                : 'The file must be fully paid. Balance: '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.',
            'acknowledged' => $this->acknowledgement_signed_at ? null : 'Record that the client signed the Acknowledgment of Documents.',
            'appointment' => $this->appointment_at ? null : 'Enter the DFA appointment date.',
            'lodged' => filled($this->result) ? null : 'Record the application result.',
            default => null,
        };
    }

    /**
     * The Non-Immigrant flow's gates: the country playbook's ticked tasks first,
     * then what the stage records. Submission needs the file fully paid, which
     * is checked when drafting is done.
     */
    /**
     * E-Visa: the agreement signed; every document in and the Acknowledgment signed; the fee entered, the admin's
     * approval and the cashier's full payment; then the result.
     */
    private function eVisaBlocker(): ?string
    {
        return match ($this->status) {
            'pending' => $this->applicants->isEmpty() ? 'Add at least one applicant to the file.' : null,
            // Step 2: the agreement signed, the fee entered, the admin's approval, and the cashier's payment (partial or full).
            'agreement' => match (true) {
                $this->agreementNeedsFee() => 'Save the fee first, then print the agreement for the client to sign.',
                $this->agreement_signed_at === null => 'Record that the client signed the service agreement.',
                $this->approval_status === null => 'Send the file to the admin for approval.',
                (float) $this->amount_paid <= 0 || ! $this->payments()->exists() => 'Waiting for the cashier to record the payment (a down payment or the full amount). Nothing has been paid yet.',
                default => null,
            },
            // Step 3: every document in, the Acknowledgment signed, and the balance settled at the cashier.
            'requirements' => match (true) {
                ($missing = $this->missingDocuments()) !== [] => 'Still missing: '.implode('; ', $missing).'.',
                $this->acknowledgement_signed_at === null => 'Record that the client signed the Acknowledgment of Documents.',
                ! $this->isFullyPaid() => 'The file must be fully paid: the cashier collects '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.',
                default => null,
            },
            // Passporting Step 4: the appointment date, for a Philippine passport (the DFA); a foreign passport has none to record.
            'appointment' => match (true) {
                $this->service_type === 'citizenship' => $this->appointment_at ? null : 'Enter the US Embassy appointment date.',
                $this->passport_type === 'foreign' || $this->appointment_at !== null => null,
                default => 'Enter the DFA appointment date.',
            },
            // Step 4: the details are on the e-visa site, with the reference it gave or a copy of what was submitted.
            'drafting' => match (true) {
                $this->encoded_at === null => 'Tick "Details encoded on official website" once the details are entered on the site.',
                blank($this->portal_reference) && $this->draftedForms()->isEmpty() => 'Enter the reference number the site gave, or upload a copy of what was submitted.',
                // E-Visa: the visa fee paid on the website is recorded, with its receipt.
                $this->isEVisa() && (float) $this->visa_fee > 0 && $this->visa_paid_out_at === null => 'Record the visa fee paid online (amount, reference and receipt).',
                default => null,
            },
            'result' => match (true) {
                blank($this->result) => 'Record the application result.',
                // E-Visa: an approved e-visa is kept on the file before it is released.
                $this->isEVisa() && $this->result === 'approved' && ! $this->documents->contains('document_type', 'visa_scan') => 'Upload the approved e-visa.',
                default => null,
            },
            default => null,
        };
    }

    /**
     * Immigrant: the assessment, agreement, fee and payment; the documents and their Acknowledgment; then each phase's
     * tick-list and what it records. The service fee is settled before the interview stage.
     */
    private function immigrantBlocker(): ?string
    {
        $ticks = ($unticked = $this->untickedTasks()) !== [] ? 'Still to tick off: '.implode('; ', $unticked).'.' : null;
        $records = ($missing = $this->missingRecords()) !== [] ? 'Enter: '.implode(', ', $missing).'.' : null;

        return match ($this->status) {
            'pending', 'agreement' => $this->eVisaBlocker() ?? $ticks,
            'requirements' => match (true) {
                ($missing = $this->missingDocuments()) !== [] => 'Still missing: '.implode('; ', $missing).'.',
                $this->acknowledgement_signed_at === null => 'Record that the client signed the Acknowledgment of Documents.',
                default => null,
            },
            'lodged' => $ticks ?? $records ?? ($this->isFullyPaid() ? null
                : 'The service fee must be fully paid before '.$this->stageLabel('appointment').': the cashier collects the balance of '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.'),
            'result' => match (true) {
                blank($this->result) => 'Record the application result.',
                // A refused or withdrawn application has no visa to check or trip to brief on.
                $this->result === 'approved' => $ticks,
                default => null,
            },
            // The petition or application is prepared from the form, so it is filled in by the end of this phase.
            'drafting' => ($forms = $this->draftFormsMissing()) !== [] ? 'Fill in the application form of: '.implode(', ', $forms).'.' : ($ticks ?? $records),
            default => $ticks ?? $records,
        };
    }

    private function visitVisaBlocker(): ?string
    {
        // At Documents the missing documents come before the country's own ticks.
        if ($this->status === 'requirements' && ($missing = $this->missingDocuments()) !== []) {
            return 'Still missing: '.implode('; ', $missing).'.';
        }

        // Japan and Korea: handing the documents and visa fee to the liaison agency is the submission; once it is
        // recorded the file moves on to Awaiting Results (no submission date, appointment or Submission ticks of its own).
        if ($this->status === 'lodged' && $this->liaison() !== null) {
            return match (true) {
                ! $this->isFullyPaid() => 'The file must be fully paid before the hand-over: the cashier collects the balance of '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.',
                $this->paysVisaFee() && $this->visa_paid_out_at === null => $this->visaPayoutBlocker(),
                $this->liaison_handed_at === null => $this->liaisonTakesFee()
                    ? 'Record the hand-over to the liaison agency: the agency, the date, the visa fee paid to it and its receipt.'
                    : 'Record the hand-over to the liaison agency: the agency and the date.',
                default => null,
            };
        }

        // The destination's own tick-list for the stage (a flow with 'stage_tasks'): every item ticked.
        if (($unticked = $this->untickedTasks()) !== []) {
            return 'Still to tick off: '.implode('; ', $unticked).'.';
        }

        return match ($this->status) {
            // Step 1: every applicant's draft form (the country's application form, when it has one) is filled in.
            'pending' => match (true) {
                $this->applicants->isEmpty() => 'Add at least one applicant to the file.',
                ($missing = $this->draftFormsMissing()) !== [] => 'Fill in the draft form of: '.implode(', ', $missing).'.',
                default => null,
            },
            // Agreement & Payment: signed, and a down payment (or the full amount) taken.
            'agreement' => match (true) {
                $this->agreement_signed_at === null => 'Record that the client signed the agreement.',
                (float) $this->amount_paid <= 0 => 'Waiting for the cashier to record the down payment (or the full amount). Nothing has been paid yet.',
                default => null,
            },
            // Documents: everything on the checklist in, and the Acknowledgment signed.
            'requirements' => match (true) {
                ($missing = $this->missingDocuments()) !== [] => 'Still missing: '.implode('; ', $missing).'.',
                // A flow that tracks the documents' status moves on only once they are complete.
                $this->flowRule('document_statuses') && $this->documents_status !== 'complete' => 'The documents are '.strtolower(self::DOCUMENT_STATUSES[$this->documents_status ?? 'pending'] ?? 'pending').': set them to Complete Documents once everything is in and checked.',
                $this->acknowledgement_signed_at === null => 'Record that the client signed the Acknowledgment of Documents.',
                default => null,
            },
            // Official Website Encoding: the client's details entered on the embassy's website (older files: drafted).
            'drafting' => match (true) {
                // A destination with its own tick-list for this step (New Zealand) records the online application there.
                $this->liaison() === null && $this->encoded_at === null && $this->drafted_at === null && $this->stageTasks() === [] => 'Tick "Details encoded on official website" once the client\'s details are entered.',
                $this->openRequests() !== [] => 'Additional documents are still requested: '.implode('; ', array_column($this->openRequests(), 'label')).'.',
                // Japan and Korea: who gets the papers, and when, so the acknowledgment the agency signs can be printed.
                $this->liaison() !== null && $this->liaison_handed_at === null && (blank($this->liaison_agency) || $this->liaison_planned_at === null) => 'Enter the liaison agency and the date the documents are given to it.',
                default => null,
            },
            // Submission is where the balance is settled: the file must be fully paid.
            'lodged' => match (true) {
                ! $this->isFullyPaid() => 'The file must be fully paid before submission: the cashier collects the balance of '.$this->currency.' '.number_format($this->outstandingBalance(), 2).'.',
                // AMEGA pays the visa fee out (after its own admin approval) before submitting.
                $this->paysVisaFee() && $this->visa_paid_out_at === null => $this->visaPayoutBlocker(),
                $this->recordsThirdPartyPayment() && $this->liaison_handed_at === null => 'Record the visa fee paid to the third party: its name, the date, the amount and the receipt.',
                $this->lodged_at === null => 'Enter the date the application was submitted.',
                // An embassy appearance has its appointment and biometrics; Australia and New Zealand have none.
                $this->needsAppearance() && $this->appointment_at === null => 'Enter the appointment schedule.',
                $this->needsBiometrics() && $this->biometrics_at === null => 'Enter the biometrics date.',
                default => null,
            },
            'result' => match (true) {
                blank($this->result) => 'Record the application result.',
                $this->liaison() !== null && $this->liaison_returned_at === null => 'Enter the date the liaison agency returned the passport.',
                default => null,
            },
            default => null,
        };
    }

    /**
     * The document checklist this Non-Immigrant file follows, if its destination has one.
     *
     * @return array<string, mixed>|null
     */
    public function checklist(): ?array
    {
        return VisaChecklist::find($this->destination_country, $this->checklist_key);
    }

    /**
     * Has a row been received? Original or copy ticked, or its upload filed. $owner is
     * "applicant:{id}" or "sponsor".
     *
     * @param  array<string, mixed>  $row
     */
    public function checklistReceived(string $owner, array $row): bool
    {
        $ticked = ($this->checklist_progress ?? [])[$owner][$row['id']] ?? [];

        if (! empty($ticked['orig']) || ! empty($ticked['copy'])) {
            return true;
        }

        // A scan attached to this row at Receiving Documents (sponsor scans have no applicant).
        $ownerApplicant = str_starts_with($owner, 'applicant:') ? (int) substr($owner, strlen('applicant:')) : null;

        if ($this->documents->contains(fn ($document) => $document->checklist_item === $row['id'] && $document->visa_applicant_id === $ownerApplicant)) {
            return true;
        }

        if (isset($row['doc']) && str_starts_with($owner, 'applicant:')) {
            $applicantId = (int) substr($owner, strlen('applicant:'));

            return $this->documents->contains(fn ($document) => $document->document_type === $row['doc'] && $document->visa_applicant_id === $applicantId);
        }

        return false;
    }

    /**
     * What the checklist still waits on, as "Row — Applicant": the gating sections' required
     * rows, and one item of every required group. A minor's section gates only for a minor.
     *
     * @return list<string>
     */
    public function checklistMissing(): array
    {
        $variant = $this->checklist();
        $missing = [];

        foreach ($variant['sections'] ?? [] as $section) {
            if ($section['owner'] !== 'applicant' || ! $section['gating']) {
                continue;
            }

            foreach ($this->applicants as $applicant) {
                if ($section['gating'] === 'minor' && ! $applicant->isMinor()) {
                    continue;
                }

                $owner = 'applicant:'.$applicant->id;

                foreach ($section['rows'] as $row) {
                    if (! empty($row['optional'])) {
                        continue;
                    }

                    if (isset($row['items'])) {
                        $any = collect($row['items'])->contains(fn ($item) => $this->checklistReceived($owner, $item));

                        if (! $any) {
                            $missing[] = $row['label'].' (any one) — '.$applicant->full_name;
                        }

                        continue;
                    }

                    if (! $this->checklistReceived($owner, $row)) {
                        $missing[] = $row['label'].' — '.$applicant->full_name;
                    }
                }
            }
        }

        return $missing;
    }

    /**
     * Why this person cannot print the file's filled forms yet, or null when they can: only an admin prints a
     * file the admin has not approved (as at the Immigration counter); everyone else waits for the approval.
     */
    public function printBlockerFor(?User $user): ?string
    {
        return $user?->isAdmin() ? null : $this->approvalBlocker('printed');
    }

    /**
     * The applicants whose draft form (the country application form, see VisaWorksheets) is not filled in yet, by name;
     * none when the destination has no form.
     *
     * @return list<string>
     */
    public function draftFormsMissing(): array
    {
        if (! $this->usesSteps() || VisaWorksheets::forFile($this) === null) {
            return [];
        }

        return $this->formApplicants()->filter(fn (VisaApplicant $applicant) => blank($applicant->form_details))
            ->map(fn (VisaApplicant $applicant) => $applicant->full_name)->values()->all();
    }

    /**
     * Who fills in an application form: everyone on the file, or, on an Immigrant visa type whose one form covers the
     * family (a US petition, Australia's partner visa), the main applicant only.
     *
     * @return Collection<int, VisaApplicant>
     */
    public function formApplicants(): Collection
    {
        return $this->isImmigrant() && empty($this->immigrantVisa()['form_each'])
            ? $this->applicants->sortByDesc('is_primary')->take(1)->values()
            : $this->applicants;
    }

    /** The payments the cashier (or an admin) recorded on the file, oldest first. */
    public function payments(): HasMany
    {
        return $this->hasMany(VisaPayment::class)->oldest('received_at')->oldest('id');
    }

    /** Approved (or from before approvals) and not cancelled, with money still to collect: the cashier's list. */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where(fn ($cleared) => $cleared->whereNull('approval_status')->orWhere('approval_status', self::APPROVAL_APPROVED))
            // An E-Visa is paid only after the agent sent it to the admin and it was approved.
            ->where(fn ($feeFirst) => $feeFirst->whereNotIn('service_type', self::FEE_FIRST_SERVICES)->orWhere('approval_status', self::APPROVAL_APPROVED))
            ->where('status', '!=', 'cancelled')
            ->where('total_amount', '>', 0)
            ->whereColumn('amount_paid', '<', 'total_amount');
    }

    /**
     * Released: the file is done and locked for everyone, as a released Immigration case is. An agent asks the admin
     * to unlock it (Request edit); an approver reopens it. Payments and client notices still go through.
     */
    public function isReleasedLocked(): bool
    {
        return $this->status === 'released';
    }

    public function isEVisa(): bool
    {
        return $this->service_type === 'e_visa';
    }

    public function isImmigrant(): bool
    {
        return $this->service_type === 'immigrant';
    }

    /**
     * The Immigrant file's visa type (config/immigrant_visas.php, kept in "purpose"), or null for any other service.
     *
     * @return array<string, mixed>|null
     */
    public function immigrantVisa(): ?array
    {
        return $this->isImmigrant() ? (config('immigrant_visas') ?? [])[$this->purpose] ?? null : null;
    }

    /** What an email calls the Immigrant file: Australia's citizenship by descent is not a visa. */
    public function immigrantServiceName(): string
    {
        return $this->purpose === 'au_citizenship' ? 'citizenship application' : 'immigrant visa application';
    }

    /** The Immigrant file's dependents: everyone on it but the main applicant. */
    public function dependents(): int
    {
        return $this->isImmigrant() ? max(0, $this->applicants()->count() - 1) : 0;
    }

    /**
     * What the current phase of an Immigrant file records (column => [label, type, required]).
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public function stageRecords(): array
    {
        return $this->immigrantVisa()['records'][$this->status] ?? [];
    }

    /** @return list<string> the required ones not entered yet, by name */
    public function missingRecords(): array
    {
        return collect($this->stageRecords())->filter(fn (array $record, string $column) => $record[2] && blank($this->getAttribute($column)))
            ->map(fn (array $record) => $record[0])->values()->all();
    }

    /**
     * The Immigrant checklist by section: each document with its uploaded files, how it was marked (received on paper,
     * or not applicable to this client) and whether it is settled. An "if any" document never holds the file.
     *
     * @return array<string, list<array{key: string, label: string, section: string, optional: bool, files: Collection<int, VisaApplicationDocument>, mark: ?string, done: bool}>>
     */
    public function immigrantChecklist(): array
    {
        $visa = $this->immigrantVisa();
        $marks = (array) (($this->checklist_progress ?? [])['immigrant'] ?? []);

        return collect($visa['documents'] ?? [])->map(fn (array $rows, string $section) => collect($rows)->map(function (string|array $row, string $id) use ($section, $marks, $visa): array {
            $key = $section.'.'.$id;
            $files = $this->documents->where('checklist_item', 'immigrant:'.$key)->values();
            $mark = $marks[$key] ?? null;

            return [
                'key' => $key,
                'label' => is_array($row) ? $row['label'] : $row,
                'section' => self::immigrantSection($visa, $section),
                'optional' => is_array($row) && ! empty($row['optional']),
                'files' => $files,
                'mark' => $mark,
                'done' => $mark !== null || $files->isNotEmpty(),
            ];
        })->values()->all())->all();
    }

    /** A checklist section's name: the applicant, the visa type's other party, or both. */
    public static function immigrantSection(array $visa, string $section): string
    {
        return match ($section) {
            'applicant' => 'Applicant',
            'petitioner' => $visa['petitioner'],
            default => 'Both',
        };
    }

    /** Immigrant, E-Visa, Passporting and Citizenship: the agreement and fee come first (sent to the admin, then the cashier), then the documents. */
    public function isFeeFirst(): bool
    {
        return in_array($this->service_type, self::FEE_FIRST_SERVICES, true);
    }

    /**
     * The agreement's Payment Details: each payment the cashier recorded, oldest first, with its OR or reference and the
     * balance it left. Money on the file from before payments were kept one by one comes first, without a date.
     *
     * @return list<array{date: string, reference: string, particulars: string, amount: float, balance: float}>
     */
    public function paymentDetails(): array
    {
        $payments = $this->payments()->reorder()->orderBy('received_at')->orderBy('id')->get();
        $balance = (float) $this->total_amount;
        $rows = [];
        $add = function (float $amount, string $date = '', string $reference = '', string $method = '') use (&$rows, &$balance): void {
            $balance = round(max(0, $balance - $amount), 2);
            $rows[] = ['date' => $date, 'reference' => $reference, 'particulars' => ($balance > 0 ? 'Deposit' : 'Full Payment').($method !== '' ? " ({$method})" : ''), 'amount' => $amount, 'balance' => $balance];
        };

        $earlier = round((float) $this->amount_paid - (float) $payments->sum('amount'), 2);
        if ($earlier > 0) {
            $add($earlier);
        }
        foreach ($payments as $payment) {
            $add((float) $payment->amount, $payment->received_at?->format('M j, Y') ?? '', (string) $payment->reference, $payment->methodLabel());
        }

        return $rows;
    }

    /** E-Visa, Passporting and Citizenship: the agreement states the fee, so it is printed and signed only once one is saved. */
    public function agreementNeedsFee(): bool
    {
        return $this->isFeeFirst() && (float) $this->total_amount <= 0;
    }

    /** Japan and Korea (config/visa_liaison.php): the hand-over to the agency is the submission; then the results are awaited. */
    public const LIAISON_LABELS = [
        'lodged' => 'Hand-over to Liaison Agency',
        'result' => 'Awaiting Results',
    ];

    /** The step titles of this file's process, by step number. */
    public function stepTitles(): array
    {
        $titles = $this->flowRule('steps') ?? match ($this->service_type) {
            'e_visa' => self::E_VISA_STEPS,
            'passporting' => self::PASSPORT_STEPS,
            'citizenship' => self::CITIZENSHIP_STEPS,
            'immigrant' => array_slice(self::IMMIGRANT_STEPS, 0, 4) + array_combine([4, 5, 6, 7], $this->immigrantVisa()['steps'] ?? array_slice(self::IMMIGRANT_STEPS, 4)),
            default => self::VISIT_VISA_STEPS,
        };

        if ($this->liaison() !== null) {
            foreach (self::LIAISON_LABELS as $stage => $title) {
                if (($at = array_search($stage, $this->stages(), true)) !== false && isset($titles[$at + 1])) {
                    $titles[$at + 1] = $title;
                }
            }
        }

        return $titles;
    }

    /** Whether the file runs the Step 0 to Step 6 process (Non-Immigrant and E-Visa). */
    public function usesSteps(): bool
    {
        return in_array($this->service_type, self::STEP_SERVICES, true);
    }

    /** The stage a reopened file goes back to: the one before Released (a Non-Immigrant file's Result & Release). */
    public function reopenStage(): string
    {
        $stages = array_values(array_filter($this->stages(), fn (string $stage) => $stage !== 'released'));

        return end($stages) ?: 'pending';
    }

    /** Open the released file again (at the stage before Released) and clear its edit request. */
    public function reopen(): void
    {
        $this->forceFill(['status' => $this->reopenStage()] + self::clearedEditRequest())->save();
    }

    /** Already sent and waiting for the admin: only an admin saves it again, until it is approved or returned. */
    public function sentAndWaitingFor(?User $user): bool
    {
        return $this->isAwaitingApproval() && ! $user?->isAdmin();
    }

    /**
     * A Non-Immigrant file past its last step: the result is in and it has been released.
     */
    public function isReleasedVisit(): bool
    {
        return $this->usesSteps() && $this->status === 'released';
    }

    /** Marks an upload as a copy of the drafted application forms (Drafting of Forms). */
    public const DRAFTED_FORM = '_drafted_form';

    /**
     * The copies of the drafted forms uploaded at Drafting of Forms.
     *
     * @return Collection<int, VisaApplicationDocument>
     */
    public function draftedForms(): Collection
    {
        return $this->documents->where('checklist_item', self::DRAFTED_FORM)->values();
    }

    /**
     * Extra documents the embassy or portal asked for that have not come in.
     *
     * @return list<array{label: string, requested_at: string, received_at: ?string}>
     */
    public function openRequests(): array
    {
        return array_values(array_filter($this->additional_requests ?? [], fn (array $request) => empty($request['received_at'])));
    }

    /**
     * What the counter does next on this file, for the banner at the top of its
     * page. A stage waiting on work is "todo" (with the reason and where to do
     * it), a finished one is "ready" to advance, and the last stage is "done".
     *
     * @return array{state: string, title: string, detail: ?string, anchor: ?string, action: ?string, step: int, steps: int, next: ?string}
     */
    public function nextStep(): array
    {
        $stages = $this->stages();
        $found = array_search($this->status, $stages, true);
        $index = $this->isReleasedVisit() ? count($stages) - 1 : ($found === false ? 0 : $found);
        $next = $stages[$index + 1] ?? null;

        // A Non-Immigrant file's last step moves on to its release.
        if ($this->usesSteps() && $this->status === 'result') {
            $next = 'released';
        }

        // 'shown': how the banner numbers it; a Non-Immigrant file counts Step 0 to Step 5, like its tracker.
        $shown = $this->usesSteps() ? 'Step '.($index + 1).' of '.array_key_last($this->stepTitles()) : 'Step '.($index + 1).' of '.count($stages);
        $position = ['step' => $index + 1, 'steps' => count($stages), 'shown' => $shown, 'next' => $next ? $this->stageLabel($next) : null];
        $none = ['anchor' => null, 'action' => null];

        if ($this->status === 'cancelled') {
            return ['state' => 'cancelled', 'title' => 'This file was cancelled', 'detail' => 'It is off the pipeline. There is nothing more to do.'] + $none + $position;
        }

        if ($this->isReleasedVisit()) {
            return ['state' => 'done', 'title' => 'File complete', 'detail' => 'The result is in and the file has been released.'] + $none + $position;
        }

        if ($next === null) {
            return ['state' => 'done', 'title' => 'File complete', 'detail' => 'Every step is done: '.$this->status_label.'.'] + $none + $position;
        }

        $blocker = $this->stageBlocker();

        if ($blocker === null) {
            return ['state' => 'ready', 'title' => $this->status_label.' is done', 'detail' => 'Move the file on to '.$position['next'].'.'] + $none + $position;
        }

        $docsMissing = $this->status === 'requirements' && $this->missingDocuments() !== [];

        [$title, $anchor, $action] = match ($this->status) {
            'pending' => ['Add the applicant', 'applicants', 'Go to applicants'],
            'requirements' => $this->usesSteps() && $this->missingDocuments() === []
                ? ['Get the Acknowledgment of Documents signed', 'current-step', 'Go to this step']
                : ['Collect the documents', 'documents', 'Go to documents'],
            'agreement' => $this->isFeeFirst() ? match (true) {
                $this->agreementNeedsFee() => ['Save the fee', 'current-step', 'Go to this step'],
                $this->agreement_signed_at === null => ['Get the agreement signed', 'current-step', 'Go to this step'],
                default => ['Send the file to the admin', 'current-step', 'Go to this step'],
            } : ($this->usesSteps() && $this->agreement_signed_at
                ? ['Collect the down payment', 'fees', 'Go to payment']
                : ['Get the agreement signed', 'current-step', 'Go to this step']),
            'insurance' => ['Record the insurance', 'current-step', 'Go to this step'],
            'etravel' => ['Enter the e-Travel reference', 'current-step', 'Go to this step'],
            'payment' => [$this->usesSteps() ? 'Collect the down payment' : 'Collect the payment', 'fees', 'Go to payment'],
            'acknowledged' => ['Get the Acknowledgment of Documents signed', 'current-step', 'Go to this step'],
            'appointment' => [$this->isImmigrant() ? 'Finish '.$this->status_label : 'Set the DFA appointment', 'current-step', 'Go to this step'],
            'drafting' => [match (true) {
                $this->isImmigrant() => 'Finish '.$this->status_label,
                $this->liaison() !== null => 'Prepare the papers for the liaison agency',
                $this->usesSteps() => 'Encode the details on the official website',
                default => 'Draft and check the forms',
            }, 'current-step', 'Go to this step'],
            'lodged' => match (true) {
                ! $this->usesSteps() => ['Record the result', 'current-step', 'Go to this step'],
                $this->isImmigrant() && ($this->untickedTasks() !== [] || $this->missingRecords() !== []) => ['Finish '.$this->status_label, 'current-step', 'Go to this step'],
                ! $this->isFullyPaid() => ['Collect the balance', 'fees', 'Go to payment'],
                $this->liaison() !== null => ['Hand the papers to the liaison agency', 'current-step', 'Go to this step'],
                default => ['Record the submission', 'current-step', 'Go to this step'],
            },
            'result' => ['Record the result', 'current-step', 'Go to this step'],
            default => ['Finish '.$this->status_label, 'current-step', 'Go to this step'],
        };

        // A long list of missing documents reads as a count and a list, not one run-on sentence.
        $missing = $this->status === 'requirements' ? $this->missingDocuments() : [];

        if (count($missing) > 2) {
            $people = collect($missing)->map(fn (string $line) => str_contains($line, ' — ') ? substr($line, strrpos($line, ' — ') + strlen(' — ')) : null)->filter()->unique();
            $single = $people->count() === 1;

            return ['state' => 'todo', 'title' => $title, 'anchor' => $anchor, 'action' => $action,
                'detail' => count($missing).' documents still missing'.($single ? ' for '.$people->first() : '').'.',
                'items' => $single ? array_map(fn (string $line) => substr($line, 0, strrpos($line, ' — ')), $missing) : $missing,
            ] + $position;
        }

        // E-Visa Step 4 is self-explanatory: the encoding and the file upload below say what is needed.
        return ['state' => 'todo', 'title' => $title, 'detail' => $this->isEVisa() && $this->status === 'drafting' ? '' : $blocker, 'anchor' => $anchor, 'action' => $action] + $position;
    }

    /**
     * Paid in full: something is billed and nothing is outstanding.
     */
    public function isFullyPaid(): bool
    {
        return (float) $this->total_amount > 0 && $this->outstandingBalance() <= 0;
    }

    public function isRush(): bool
    {
        return $this->processing_speed === 'rush';
    }

    /**
     * e-Visa files covering several pax are group packages.
     */
    public function isGroupPackage(): bool
    {
        return $this->applicant_type === 'group';
    }

    /**
     * A Non-Immigrant destination AMEGA files through a partner accredited agency (config/visa_liaison.php: Japan,
     * Korea): where the agency files and what to tell the client, or null.
     *
     * @return array{filed_at: string, note: string}|null
     */
    public function liaison(): ?array
    {
        if ($this->service_type !== 'visit_visa' || blank($this->destination_country)) {
            return null;
        }
        $country = ['South Korea' => 'Korea', 'Republic of Korea' => 'Korea'][$this->destination_country] ?? $this->destination_country;
        $liaison = (config('visa_liaison') ?? [])[$country] ?? null;

        return is_array($liaison) ? $liaison : null;
    }

    /** Single or multiple entry, for an E-Visa whose destination asks (config/evisa_countries.php 'entries'). */
    public const ENTRY_TYPES = ['single' => 'Single entry', 'multiple' => 'Multiple entry'];

    /**
     * The E-Visa guide of this file's destination (config/evisa_countries.php): visa types, entries, eligibility, the
     * documents of Step 3, and the website, details and processing time of Step 4. Null for any other destination.
     *
     * @return array<string, mixed>|null
     */
    public function eVisaGuide(): ?array
    {
        if (! $this->isEVisa() || blank($this->destination_country)) {
            return null;
        }

        return self::eVisaGuideFor($this->destination_country);
    }

    /** @return array<string, mixed>|null */
    public static function eVisaGuideFor(?string $country): ?array
    {
        $guide = $country ? (config('evisa_countries') ?? [])[$country] ?? null : null;

        return is_array($guide) ? $guide : null;
    }

    /** "Tourist E-Visa (DL), up to 90 days · Single entry", or null when the file has no guided visa type. */
    public function eVisaTypeLabel(): ?string
    {
        if ($this->isImmigrant()) {
            return $this->immigrantVisa()['label'] ?? null;
        }

        $guide = $this->eVisaGuide();
        $type = $guide['visa_types'][$this->purpose] ?? null;
        if ($type === null) {
            return null;
        }

        return $type.(! empty($guide['entries']) && isset(self::ENTRY_TYPES[$this->entry_type]) ? ' · '.self::ENTRY_TYPES[$this->entry_type] : '');
    }

    /**
     * Step 3's checklist for a guided E-Visa: each document with its uploaded files, whether it was ticked as received
     * on paper, and whether it is done (uploaded or ticked).
     *
     * @return list<array{key: string, label: string, files: Collection<int, VisaApplicationDocument>, ticked: bool, done: bool}>
     */
    public function eVisaChecklist(): array
    {
        $guide = $this->eVisaGuide();
        if ($guide === null) {
            return [];
        }

        $ticked = (array) (($this->checklist_progress ?? [])['evisa'] ?? []);

        return collect($guide['documents'] ?? [])->map(function (string $label, string $key) use ($ticked): array {
            $files = $this->documents->where('checklist_item', 'evisa:'.$key)->values();
            $isTicked = in_array($key, $ticked, true);

            return ['key' => $key, 'label' => $label, 'files' => $files, 'ticked' => $isTicked, 'done' => $isTicked || $files->isNotEmpty()];
        })->values()->all();
    }

    /** An E-Visa for a group: its applicants are listed at Step 2, its fees are per person, its documents per applicant. */
    public function isEVisaGroup(): bool
    {
        return $this->isEVisa() && $this->isGroupPackage();
    }

    /** How many people the fees are charged for: every applicant of a group E-Visa, else the file as one. */
    public function feeHeadcount(): int
    {
        return $this->isEVisaGroup() ? max(1, $this->applicants()->count()) : 1;
    }

    /** An E-Visa's applicants set its fee, so they stay as the admin is checking (or approved) them. */
    public function applicantsLocked(): bool
    {
        return $this->isEVisa() && ($this->isAwaitingApproval() || $this->approval_status === self::APPROVAL_APPROVED);
    }

    /**
     * An applicant was added to, or taken off, a group E-Visa: the fee per person stays, the totals follow the count.
     */
    public function repriceFrom(int $oldCount): void
    {
        $count = $this->feeHeadcount();
        if (! $this->isEVisaGroup() || $count === $oldCount || (float) $this->service_fee + (float) $this->visa_fee <= 0 || $this->costLines()->exists()) {
            return;
        }

        $serviceFee = round((float) $this->service_fee / max(1, $oldCount), 2) * $count;
        $visaFee = round((float) $this->visa_fee / max(1, $oldCount), 2) * $count;
        $this->update([
            'service_fee' => $serviceFee,
            'visa_fee' => $visaFee,
            'total_amount' => $serviceFee + $visaFee + (float) $this->rush_fee + (float) $this->insurance_fee + (float) $this->etravel_fee,
        ]);
    }

    /**
     * E-Visa applicants with no passport copy filed yet (a reminder, it does not hold the file): per applicant in a
     * group, any passport copy on the file for one person.
     *
     * @return list<string>
     */
    public function missingPassportCopies(): array
    {
        if (! $this->isEVisa()) {
            return [];
        }

        $copies = $this->documents->where('document_type', 'passport_scan');
        if (! $this->isGroupPackage()) {
            return $copies->isEmpty() ? [(string) $this->client_name] : [];
        }

        return $this->applicants->reject(fn (VisaApplicant $applicant) => $copies->contains('visa_applicant_id', $applicant->id))
            ->map(fn (VisaApplicant $applicant) => $applicant->full_name)->values()->all();
    }

    /**
     * A visit visa to Australia or New Zealand needs no embassy appearance.
     */
    public function needsAppearance(): bool
    {
        // The agent's answer on the file (Step 1 or Edit); the country's usual answer when there is none.
        return $this->requires_appearance ?? self::appearanceDefaultFor($this->destination_country);
    }

    /** Whether the client gives biometrics: the agent's answer, or (older files) the same as the embassy appearance. */
    public function needsBiometrics(): bool
    {
        return $this->requires_biometrics ?? $this->needsAppearance();
    }

    /** A country's usual answer to "biometrics?": its flow's rule (Canada: at the visa centre), else as the appearance. */
    public static function biometricsDefaultFor(?string $country): bool
    {
        return (bool) (VisaFlow::get($country, 'biometrics') ?? self::appearanceDefaultFor($country));
    }

    /** A country's usual answer to "embassy appearance?": its flow's rule, else Yes except Australia and New Zealand. */
    public static function appearanceDefaultFor(?string $country): bool
    {
        return (bool) (VisaFlow::get($country, 'appearance') ?? ! in_array($country, self::NO_APPEARANCE_COUNTRIES, true));
    }

    public function outstandingBalance(): float
    {
        return max(0, (float) $this->total_amount - (float) $this->amount_paid);
    }

    /**
     * Generate a unique visa assistance reference code.
     */
    public static function generateReference(): string
    {
        return 'VSA-'.date('Y').'-'.strtoupper(substr(uniqid(), -5));
    }
}
