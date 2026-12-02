<?php

namespace App\Models\Concerns;

use App\Models\ImmigrationCasePayment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * How the client pays for a counter case: in full, a downpayment, in terms, or nothing yet.
 * The fee is typed in by the agent; what has come in is recorded by the cashier, so the balance can be shown.
 */
trait HasPaymentOption
{
    use HasPaymentPlan;

    public const PAYMENT_TYPES = [
        'full' => 'Full payment',
        'downpayment' => 'Downpayment',
        'terms' => 'Terms',
        'none' => 'No payment',
    ];

    public function paymentLabel(): ?string
    {
        return self::PAYMENT_TYPES[$this->payment_type] ?? null;
    }

    /** The cashier's total for the schedule: the case fee. */
    public function paymentPlanTotal(): float
    {
        return (float) $this->fee;
    }

    public function paymentPlanBalance(): float
    {
        return (float) $this->paymentBalance();
    }

    /** What is still owed, or null when no fee was entered. */
    public function paymentBalance(): ?float
    {
        return $this->fee === null ? null : max(0.0, (float) $this->fee - (float) $this->amount_paid);
    }

    /** The cashier's payments on this case, oldest first. */
    public function payments(): MorphMany
    {
        return $this->morphMany(ImmigrationCasePayment::class, 'payable')->oldest('received_at');
    }

    /**
     * Whether nothing has been paid on the case yet: it goes to the BI (Submitted onwards, or released)
     * only once the cashier has recorded a payment, and the cashier takes one only against a fee.
     */
    public function awaitsCashier(): bool
    {
        return (float) $this->amount_paid <= 0;
    }

    /** Why the case cannot go to the BI yet for want of a payment, or null. $doing reads as "marked Submitted". */
    public function cashierBlocker(string $doing): ?string
    {
        if (! $this->awaitsCashier()) {
            return null;
        }

        return (float) $this->fee <= 0
            ? "It has no fee yet, so it cannot be {$doing}. Enter the fee and save; once the admin approves it, the client pays at the cashier."
            : "It has no payment recorded at the cashier yet, so it cannot be {$doing}. The client pays at the cashier first.";
    }
}
