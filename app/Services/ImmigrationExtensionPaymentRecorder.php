<?php

namespace App\Services;

use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationExtensionPayment;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Carbon\Carbon;
use DomainException;
use Illuminate\Validation\Rule;

/**
 * Records money received on a Visa Extension ledger row: the cashier's job once the admin has approved it
 * (admins can record it too). The first payment renews the visa. One place for the rules, the payment row,
 * the row's totals, the visa, the client's email and the audit trail.
 */
class ImmigrationExtensionPaymentRecorder
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'method' => ['required', Rule::in(array_keys(ImmigrationExtensionPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount received.',
            'amount.min' => 'Enter an amount greater than zero.',
            'method.required' => 'Choose how the payment was made.',
        ];
    }

    /** Why a payment cannot be taken on this row now, or null. */
    public static function blockedReason(ImmigrationClientExtension $row): ?string
    {
        return match (true) {
            $row->isAwaitingApproval() => 'This extension is waiting for the admin. Payment is taken once it is approved.',
            $row->isReturned() => 'This extension was returned to the agent. Payment is taken once it is corrected and approved.',
            $row->approval_status !== ImmigrationClientExtension::APPROVAL_APPROVED => 'This extension has not been approved by the admin, so payment cannot be taken.',
            (float) $row->estimated_cost <= 0 => 'This extension has no cost yet, so payment cannot be recorded against it.',
            $row->balance() <= 0 => 'This extension is paid in full.',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return Carbon|null the visa's new expiry when this payment renewed it
     *
     * @throws DomainException when the amount is more than the balance
     */
    public function record(ImmigrationClientExtension $row, array $validated, User $receivedBy): ?Carbon
    {
        $amount = round((float) $validated['amount'], 2);
        $balance = $row->balance();

        if ($amount > $balance) {
            throw new DomainException('The amount is more than the balance of ₱'.number_format($balance, 2).'.');
        }

        $payment = ImmigrationExtensionPayment::create([
            'immigration_client_extension_id' => $row->id,
            'amount' => $amount,
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'note' => $validated['note'] ?? null,
            'received_by' => $receivedBy->id,
            'received_at' => now(),
        ]);

        // Money taken does not send the row back to the admin: forceFill + save, not the agent's ledger save.
        $paid = round((float) $row->amount_paid + $amount, 2);
        $row->forceFill(['amount_paid' => $paid, 'amount_received' => $paid])->save();

        $client = ImmigrationClient::withoutGlobalScopes()->findOrFail($row->immigration_client_id);
        $until = VisaExtensionService::extend($client, [$row]);

        ActivityLogger::log('Cashier', 'IMMIGRATION_PAYMENT', 'Received ₱'.number_format($amount, 2)." by {$payment->methodLabel()}".($payment->reference ? " ({$payment->reference})" : '')
            ." on the Visa Extension {$row->soa_or_number} of '{$client->full_name}'; total paid ₱".number_format($paid, 2).($until ? '; visa renewed to '.$until->format('M d, Y') : ''));

        ClientNotifier::send($client->email, $client->full_name, new PaymentReceivedNotification(
            'Visa Extension', (string) $row->soa_or_number, (string) $client->full_name, 'PHP', $amount, $paid, $row->balance(),
        ));

        return $until;
    }
}
