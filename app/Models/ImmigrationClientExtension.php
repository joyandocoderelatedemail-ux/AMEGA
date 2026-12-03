<?php

namespace App\Models;

use App\Models\Concerns\HasEditRequests;
use App\Models\Concerns\HasPaymentPlan;
use App\Models\Concerns\NeedsAdminApproval;
use App\Models\Scopes\InVisibleFolderScope;
use App\Support\CaseProgress;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[ScopedBy([InVisibleFolderScope::class])]
class ImmigrationClientExtension extends Model
{
    use HasEditRequests;
    use HasFactory;
    use HasPaymentPlan;
    use NeedsAdminApproval;

    /** The cashier's total for the schedule: the row's estimated cost. */
    public function paymentPlanTotal(): float
    {
        return (float) $this->estimated_cost;
    }

    public function paymentPlanBalance(): float
    {
        return $this->balance();
    }

    protected $fillable = [
        'immigration_client_id',
        'sequence',
        'soa_or_number',
        'extension_date',
        'details',
        'estimated_cost',
        'duration',
        'amount_paid',
        'annual_report',
        'refund',
        'immigration_pricing_tier_id',
        'payment_type',
        'amount_received',
        'visa_extended_at',
        'terms_count',
        'approval_status',
        'approval_requested_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'acknowledged_by',
        'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'immigration_client_id' => 'integer',
            'immigration_pricing_tier_id' => 'integer',
            'sequence' => 'integer',
            'extension_date' => 'date',
            'estimated_cost' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'refund' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'visa_extended_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'workflow_status_at' => 'datetime',
            'filed_on' => 'date',
            'released_on' => 'date',
        ];
    }

    /**
     * "VE-2026-0014": each ledger row is its own Visa Extension file, with the same status dropdown,
     * status history, Released lock and edit requests as the other Immigration files.
     */
    public function reference(): string
    {
        if (! $this->exists) {
            return 'New';
        }

        return 'VE-'.($this->created_at ?? now())->format('Y').'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Where the extension stands in the desk's workflow (see CaseProgress); in preparation until updated. */
    public function progressKey(): string
    {
        return array_key_exists((string) $this->workflow_status, CaseProgress::OPTIONS) ? $this->workflow_status : CaseProgress::DEFAULT;
    }

    /** A Visa Extension has no requirements checklist: nothing is ever listed as missing. */
    public function missingItems(): array
    {
        return [];
    }

    /** Why the extension cannot go to the BI yet for want of a payment, or null. $doing reads as "marked Submitted". */
    public function cashierBlocker(string $doing): ?string
    {
        if ((float) $this->amount_paid > 0) {
            return null;
        }

        return (float) $this->estimated_cost <= 0
            ? "It has no cost yet, so it cannot be {$doing}. Enter the cost and save; once the admin approves it, the client pays at the cashier."
            : "It has no payment recorded at the cashier yet, so it cannot be {$doing}. The client pays at the cashier first.";
    }

    /**
     * The date an extension of this length, starting on $from, runs to.
     * Null when the length is not one the counter sells.
     */
    public static function runsUntil(Carbon $from, ?string $duration): ?Carbon
    {
        if (! preg_match('/^(\d+)\s*(day|days|month|months)$/i', trim((string) $duration), $match)) {
            return null;
        }

        return str_starts_with(strtolower($match[2]), 'day')
            ? $from->copy()->addDays((int) $match[1])
            : $from->copy()->addMonthsNoOverflow((int) $match[1]);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ImmigrationClient::class, 'immigration_client_id');
    }

    /** The cashier's payments on this row, oldest first. */
    public function payments(): HasMany
    {
        return $this->hasMany(ImmigrationExtensionPayment::class, 'immigration_client_extension_id')->oldest('received_at');
    }

    public function pricingTier(): BelongsTo
    {
        return $this->belongsTo(ImmigrationPricingTier::class, 'immigration_pricing_tier_id');
    }

    /**
     * Ordinal suffix for a ledger position, as printed on the sheet: st, nd, rd, th.
     */
    public static function ordinalSuffix(int $sequence): string
    {
        return match (true) {
            in_array($sequence % 100, [11, 12, 13], true) => 'th',
            $sequence % 10 === 1 => 'st',
            $sequence % 10 === 2 => 'nd',
            $sequence % 10 === 3 => 'rd',
            default => 'th',
        };
    }

    /**
     * Ordinal as printed on the sheet: 1st, 2nd, 3rd, 4th...
     */
    public function getOrdinalAttribute(): string
    {
        return $this->sequence.self::ordinalSuffix((int) $this->sequence);
    }

    /**
     * The next SOA / OR # for the extension ledger: "SOA-2026-0001", numbered afresh each year
     * across every client's ledger.
     */
    public static function nextSoaNumber(): string
    {
        $prefix = 'SOA-'.now()->format('Y').'-';

        $last = static::withoutGlobalScopes()
            ->where('soa_or_number', 'like', $prefix.'%')
            ->pluck('soa_or_number')
            ->map(fn (string $number): int => (int) substr($number, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * What the client still owes on this extension: its estimated cost less what was paid.
     */
    public function balance(): float
    {
        return max(0.0, (float) $this->estimated_cost - (float) $this->amount_paid);
    }

    /**
     * What was paid on this extension, less any refund.
     */
    public function netAmount(): float
    {
        return (float) $this->amount_paid - (float) $this->refund;
    }

    /**
     * True when the agent has entered nothing on this ledger row.
     */
    public function isBlank(): bool
    {
        return blank($this->soa_or_number)
            && blank($this->extension_date)
            && blank($this->details)
            && blank($this->estimated_cost)
            && blank($this->amount_paid)
            && blank($this->annual_report)
            && blank($this->refund);
    }
}
