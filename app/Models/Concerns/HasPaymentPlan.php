<?php

namespace App\Models\Concerns;

use App\Models\TicketPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How the cashier collects a file: in full, a downpayment (any part now, the rest later), or terms
 * (several equal payments a set number of days apart). The same on every desk the cashier serves.
 *
 * A model gives paymentPlanTotal() and paymentPlanBalance() when its own columns differ from
 * total_amount and outstandingBalance().
 */
trait HasPaymentPlan
{
    public const PAYMENT_PLANS = [
        'full' => 'Full payment',
        'downpayment' => 'Downpayment',
        'terms' => 'Terms',
    ];

    public function initializeHasPaymentPlan(): void
    {
        $this->mergeCasts(['terms_start' => 'date']);
    }

    public function termsSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'terms_set_by');
    }

    /** What the whole file costs, as the cashier's page shows it. */
    public function paymentPlanTotal(): float
    {
        return (float) $this->total_amount;
    }

    /** What is still owed on the file. */
    public function paymentPlanBalance(): float
    {
        return $this->outstandingBalance();
    }

    /**
     * The payment type in force: the cashier's choice, else what the agent picked on the file
     * (visa deposit, or an immigration case's downpayment / terms), else full payment.
     */
    public function paymentPlan(): string
    {
        if (isset(self::PAYMENT_PLANS[$this->payment_plan])) {
            return $this->payment_plan;
        }

        if ($this->hasTerms()) {
            return 'terms';
        }

        return match ($this->getAttribute('payment_type')) {
            'deposit', 'downpayment' => 'downpayment',
            'terms' => 'terms',
            default => 'full',
        };
    }

    public function paymentPlanLabel(): string
    {
        return self::PAYMENT_PLANS[$this->paymentPlan()];
    }

    /** How many payments to start the Terms box with: the cashier's, else the agent's, else three. */
    public function suggestedTermsPayments(): int
    {
        $count = (int) ($this->terms_payments ?: $this->getAttribute('terms_count'));

        return $count >= 2 ? min($count, 12) : 3;
    }

    /** The cashier agreed payment terms: several payments, a set number of days apart. */
    public function hasTerms(): bool
    {
        return (int) $this->terms_payments >= 2 && (int) $this->terms_days >= 1 && $this->terms_start !== null;
    }

    /**
     * The payment schedule the terms lay out, worked out from the file's total: equal payments (the
     * last takes the rounding), the first due on the start day and the rest a set number of days apart.
     * What has been received so far fills the payments in order, so each one reads paid, partial,
     * overdue or upcoming. The last is the "Final payment".
     *
     * @return list<array{number: int, label: string, due: Carbon, amount: float, paid: float, status: string}>
     */
    public function paymentSchedule(): array
    {
        if (! $this->hasTerms()) {
            return [];
        }

        $count = (int) $this->terms_payments;
        $total = round($this->paymentPlanTotal(), 2);
        $each = floor($total / $count * 100) / 100;
        $remaining = max(0.0, round($total - $this->paymentPlanBalance(), 2));
        $today = today();
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $amount = $i === $count ? round($total - $each * ($count - 1), 2) : round($each, 2);
            $paid = round(min($remaining, $amount), 2);
            $remaining = round($remaining - $paid, 2);
            $due = $this->terms_start->copy()->addDays((int) $this->terms_days * ($i - 1));

            $status = match (true) {
                $paid + 0.004 >= $amount => 'paid',
                $due->lt($today) => 'overdue',
                $paid > 0 => 'partial',
                default => 'upcoming',
            };

            $rows[] = [
                'number' => $i,
                'label' => $i === $count ? 'Final payment' : TicketPayment::ordinal($i).' payment',
                'due' => $due,
                'amount' => $amount,
                'paid' => $paid,
                'status' => $status,
            ];
        }

        return $rows;
    }

    /** The first scheduled payment not yet covered, or null with no terms or once all are paid. */
    public function nextInstallment(): ?array
    {
        foreach ($this->paymentSchedule() as $row) {
            if ($row['status'] !== 'paid') {
                return $row;
            }
        }

        return null;
    }

    /** The amount the cashier should expect next: what is left of the next scheduled payment, else the balance. */
    public function suggestedPayment(): float
    {
        $next = $this->nextInstallment();

        return $next ? round($next['amount'] - $next['paid'], 2) : round($this->paymentPlanBalance(), 2);
    }

    /** Scheduled payments past their due date and not paid. */
    public function overdueInstallments(): int
    {
        return count(array_filter($this->paymentSchedule(), fn (array $row): bool => $row['status'] === 'overdue'));
    }
}
