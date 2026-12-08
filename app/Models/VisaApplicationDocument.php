<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document on a visa file, tracked so the counter can see what has been
 * handed over and what is still outstanding.
 */
class VisaApplicationDocument extends Model
{
    use HasFactory;

    /** Documents the counter commonly handles. */
    public const DOCUMENT_TYPES = [
        'passport_scan',
        'passport_photo',
        'valid_id',
        'birth_certificate',
        'application_form',
        'supporting_documents',
        'photo',
        'visa_scan',
        'signed_acknowledgement',
        // The client's signed service/booking agreement, scanned page by page (Step 2).
        'signed_agreement',
        // The receipt for the visa fee AMEGA paid out (a flow with VisaFlow 'pays_visa_fee').
        'visa_fee_receipt',
        'other',
    ];

    public const STATUSES = ['uploaded', 'pending', 'missing'];

    /**
     * The kind an E-Visa document is kept under, from the name the agent typed: a passport copy counts for the
     * passport reminder (a passport photo is not one), anything else is "other".
     */
    public static function typeForName(string $name): string
    {
        return preg_match('/passport/i', $name) && ! preg_match('/photo(?!cop)|picture/i', $name) ? 'passport_scan' : 'other';
    }

    protected $fillable = [
        'visa_application_id',
        'visa_applicant_id',
        'document_type',
        'remarks',
        'checklist_item',
        'file_path',
        'original_name',
        'file_size',
        'mime_type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'visa_application_id' => 'integer',
            'visa_applicant_id' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(VisaApplication::class, 'visa_application_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(VisaApplicant::class, 'visa_applicant_id');
    }
}
