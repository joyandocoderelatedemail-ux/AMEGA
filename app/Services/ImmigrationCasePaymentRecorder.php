<?php

namespace App\Services;

use App\Models\ImmigrationCasePayment;
use App\Models\ImmigrationClient;
use App\Models\ImmigrationPetition;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use App\Support\ImmigrationCases;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Records money received on an immigration case (13A, dual citizenship, downgrading, ECC, re-stamping, overstay): the
 * cashier's job once the admin has approved it (admins can record it too). Until a payment is on file the case is not
 * marked Submitted to the BI. Same rules and form as the Visa Extension payments (ImmigrationExtensionPaymentRecorder).
 */
class ImmigrationCasePaymentRecorder
{
    /** Why a payment cannot be taken on this case now, or null. */
    public static function blockedReason(Model $case): ?string
    {
        return match (true) {
            $case->isAwaitingApproval() => 'This file is waiting for the admin. Payment is taken once it is approved.',
            $case->isReturned() => 'This file was returned to the agent. Payment is taken once it is corrected and approved.',
            $case->approval_status !== ImmigrationPetition::APPROVAL_APPROVED => 'This file has not been approved by the admin, so payment cannot be taken.',
            (float) $case->fee <= 0 => 'This file has no fee yet, so payment cannot be recorded against it.',
            $case->paymentBalance() <= 0 => 'This file is paid in full.',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $validated  from ImmigrationExtensionPaymentRecorder::rules()
     *
     * @throws DomainException when the amount is more than the balance
     */
    public function record(Model $case, array $validated, User $receivedBy): ImmigrationCasePayment
    {
        $amount = round((float) $validated['amount'], 2);
        $balance = (float) $case->paymentBalance();

        if ($amount > $balance) {
            throw new DomainException('The amount is more than the balance of ₱'.number_format($balance, 2).'.');
        }

        $payment = ImmigrationCasePayment::create([
            'payable_type' => $case->getMorphClass(),
            'payable_id' => $case->getKey(),
            'amount' => $amount,
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'note' => $validated['note'] ?? null,
            'received_by' => $receivedBy->id,
            'received_at' => now(),
        ]);

        // Money taken does not send the file back to the admin: forceFill + save, not the agent's form save.
        $paid = round((float) $case->amount_paid + $amount, 2);
        $case->forceFill(['amount_paid' => $paid])->save();

        $client = ImmigrationClient::withoutGlobalScopes()->find($case->immigration_client_id);
        $label = ImmigrationCases::kinds()[ImmigrationCases::kindOf($case)]['label'];

        ActivityLogger::log('Cashier', 'IMMIGRATION_PAYMENT', 'Received ₱'.number_format($amount, 2)." by {$payment->methodLabel()}".($payment->reference ? " ({$payment->reference})" : '')
            ." on {$case->reference()} ({$label}) of '".($client?->full_name ?? 'a client')."'; total paid ₱".number_format($paid, 2));

        ClientNotifier::send($client?->email, $client?->full_name, new PaymentReceivedNotification(
            $label, $case->reference(), (string) $client?->full_name, 'PHP', $amount, $paid, (float) $case->paymentBalance(),
        ));

        return $payment;
    }
}
