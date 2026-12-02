<?php

use App\Models\ImmigrationClient;
use App\Models\User;
use App\Support\TicketNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/** An agent adds an unpaid Visa Extension row (29 days, ₱2,930) to a folder whose visa runs to Oct 21. */
function unpaidExtension(object $test): array
{
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456', 'visa_expiry_date' => '2026-10-21']);

    $test->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'duration' => '29 days']],
        'extension_payment' => ['payment_type' => 'none'],
    ])->assertSessionHasNoErrors();

    return [$admin, $cashier, $sheet, $sheet->fresh()->extensionAt(1)];
}

test('a Visa Extension is renewed only after the admin approves it and the cashier records a payment', function () {
    [$admin, $cashier, $sheet, $row] = unpaidExtension($this);

    // Not at the cashier while it waits for the admin.
    $this->actingAs($cashier)->get(route('cashier.immigration'))->assertOk()->assertDontSee($row->soa_or_number);
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'waiting for the admin'));

    // Approved: still not renewed, and it goes to the cashier.
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));
    expect($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');

    $this->actingAs($cashier)->get(route('cashier.immigration'))->assertOk()->assertSee($row->soa_or_number)->assertSee('Minjun Kim');
    $this->actingAs($cashier)->get(route('cashier.immigration.show', $row->id))->assertOk()->assertSee('not renewed yet');

    // A down payment renews it.
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1000, 'method' => 'cash', 'reference' => 'OR-1', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'renewed until November 19, 2026') && str_contains($m, 'Balance: ₱1,930.00'));
    expect($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-11-19')
        ->and((float) $row->fresh()->amount_paid)->toBe(1000.0)
        ->and($row->fresh()->approval_status)->toBe('approved');

    // The balance does not renew it a second time.
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1930, 'method' => 'gcash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Paid in full.'));
    expect($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-11-19')
        ->and($row->fresh()->payments)->toHaveCount(2);

    $this->actingAs($cashier)->get(route('cashier.immigration', ['paid' => 1]))->assertOk()->assertSee($row->soa_or_number);
});

test('the cashier cannot take more than the balance, and needs the acknowledgement', function () {
    [$admin, $cashier, $sheet, $row] = unpaidExtension($this);
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1]);

    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 5000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHasErrors('amount');
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 100, 'method' => 'cash'])
        ->assertSessionHasErrors('cashier_acknowledged');

    expect($row->fresh()->payments)->toHaveCount(0)->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');
});

test('an admin adding an unpaid extension approves it but waits for the cashier to renew the visa', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21']);

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'duration' => '29 days']],
    ])->assertSessionHas('success', fn (string $m) => str_contains($m, 'once the cashier records a payment'));

    expect($sheet->fresh()->extensionAt(1)->approval_status)->toBe('approved')
        ->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');
});

test('the cashier sets a Visa Extension\'s payment type: downpayment, or terms with a schedule', function () {
    [$admin, $cashier, $sheet, $row] = unpaidExtension($this);
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1]);

    // The same Payment type dropdown as every other cashier screen.
    $this->actingAs($cashier)->get(route('cashier.immigration.show', $row->id))->assertOk()
        ->assertSee('Payment type')->assertSee('<option value="downpayment"', false)->assertSee('Save payment type');

    $this->actingAs($cashier)->post(route('cashier.payment-plan', ['extension', $row->id]), ['payment_type' => 'downpayment'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $m) => str_contains($m, 'Downpayment'));
    expect($row->fresh()->paymentPlan())->toBe('downpayment')->and($row->fresh()->hasTerms())->toBeFalse();

    $this->actingAs($cashier)->post(route('cashier.payment-plan', ['extension', $row->id]), ['payment_type' => 'terms', 'terms_payments' => 2, 'terms_days' => 15])
        ->assertSessionHasNoErrors();
    $row = $row->fresh();
    expect($row->paymentPlan())->toBe('terms')
        ->and(array_column($row->paymentSchedule(), 'amount'))->toBe([1465.0, 1465.0])
        ->and($row->suggestedPayment())->toBe(1465.0);

    $this->actingAs($cashier)->get(route('cashier.immigration.show', $row->id))->assertOk()->assertSee('1st payment')->assertSee('Final payment');

    // Terms need a number of payments; a desk that does not exist is a 404.
    $this->actingAs($cashier)->post(route('cashier.payment-plan', ['extension', $row->id]), ['payment_type' => 'terms', 'terms_days' => 15])
        ->assertSessionHasErrors('terms_payments');
    $this->actingAs($cashier)->post(route('cashier.payment-plan', ['nope', $row->id]), ['payment_type' => 'full'])->assertNotFound();
});

test('the cashier\'s Immigration tab shows a red count of approved files still owing', function () {
    [$admin, $cashier, $sheet, $row] = unpaidExtension($this);

    // Waiting for the admin: not counted yet.
    expect(TicketNotifications::waitingForCashier()['immigration'])->toBe(0);

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1]);
    expect(TicketNotifications::waitingForCashier()['immigration'])->toBe(1);
    $this->actingAs($cashier)->get(route('cashier.immigration'))->assertOk()->assertSee('title="1 waiting for payment"', false);

    // A down payment still owes; paid in full drops it off.
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1000, 'method' => 'cash', 'cashier_acknowledged' => 1]);
    expect(TicketNotifications::waitingForCashier()['immigration'])->toBe(1);
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1930, 'method' => 'cash', 'cashier_acknowledged' => 1]);
    expect(TicketNotifications::waitingForCashier()['immigration'])->toBe(0);
});

test('the cashier prints a Statement of Account for a Visa Extension, with its payments', function () {
    [$admin, $cashier, $sheet, $row] = unpaidExtension($this);
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1]);
    $this->actingAs($cashier)->post(route('cashier.immigration.store', $row->id), ['amount' => 1000, 'method' => 'cash', 'reference' => 'OR-77', 'cashier_acknowledged' => 1]);

    $this->actingAs($cashier)->get(route('cashier.immigration.show', $row->id))->assertOk()
        ->assertSee('Statement of Account')->assertSee(route('cashier.immigration.soa', $row->id), false);

    $this->actingAs($cashier)->get(route('cashier.immigration.soa', $row->id))->assertOk()
        ->assertSee('Statement of Account')->assertSee($row->fresh()->soa_or_number)->assertDontSee('SOA-SOA-')->assertSee('1st Visa Extension (29 days)')->assertSee('Minjun Kim')->assertSee('M123456')
        ->assertSee('₱2,930.00')->assertSee('₱1,000.00')->assertSee('₱1,930.00')->assertSee('OR-77');
});
