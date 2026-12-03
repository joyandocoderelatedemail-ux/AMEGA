<?php

use App\Models\ImmigrationClient;
use App\Models\ImmigrationPetition;
use App\Models\User;
use App\Support\ImmigrationCases;
use Illuminate\Support\Facades\Notification;

/** An ECC an agent saved with a fee, approved by the admin: ready for the cashier. */
function eccAtCashier(object $test, float $fee = 2500): array
{
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456']);

    $test->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'service' => 'ecc', 'last_name' => 'Kim', 'given_name' => 'Minjun', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'petition' => ['details' => ['ecc_kind' => 'ecc'], 'fee' => $fee],
    ])->assertSessionHasNoErrors();
    $case = $sheet->fresh()->openPetition('ecc');
    $test->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['ecc', $case->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));

    return [$admin, $agent, User::factory()->create(['role' => 'cashier']), $case->fresh()];
}

test('an approved case goes to the cashier, and nobody files it with the BI until a payment is recorded', function () {
    [$admin, $agent, $cashier, $case] = eccAtCashier($this);
    $status = fn (User $user, string $to) => $this->actingAs($user)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Filed', 'status' => $to, 'released_on' => now()->toDateString()]);

    // The desk's own statuses still move; the BI ones and Released wait for the cashier, the admin's included.
    $status($agent, 'for_validation')->assertSessionHas('success');
    $status($agent, 'submitted')->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));
    $status($admin, 'submitted')->assertSessionHas('error');
    $status($admin, 'released')->assertSessionHas('error');
    expect($case->fresh()->workflow_status)->toBe('for_validation')->and($case->fresh()->released_on)->toBeNull();

    // The cashier lists it and takes a down payment.
    $this->actingAs($cashier)->get(route('cashier.immigration'))->assertOk()->assertSee($case->reference())->assertSee('Goes to the BI after a payment');
    $this->actingAs($cashier)->get(route('cashier.immigration.cases.show', ['ecc', $case->id]))->assertOk()->assertSee('Not filed with the BI yet');
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 1000, 'method' => 'cash', 'reference' => 'OR-7', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'can now file it with the BI') && str_contains($m, 'Balance: ₱1,500.00'));
    expect((float) $case->fresh()->amount_paid)->toBe(1000.0)->and($case->fresh()->payments)->toHaveCount(1)
        ->and($case->fresh()->approval_status)->toBe('approved');

    $status($agent, 'submitted')->assertSessionHas('success');
    expect($case->fresh()->workflow_status)->toBe('submitted');

    // The balance moves it to the Paid tab.
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 1500, 'method' => 'gcash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Paid in full.'));
    // (The list itself, not the page: the payment's flash message still names the case.)
    $listed = fn (bool $paid) => $this->actingAs($cashier)->get(route('cashier.immigration', $paid ? ['paid' => 1] : []))
        ->viewData('rows')->pluck('reference')->contains($case->reference());
    expect($listed(false))->toBeFalse()->and($listed(true))->toBeTrue();
});

test('the cashier takes nothing on a case the admin has not approved, or past its balance', function () {
    [, , $cashier, $case] = eccAtCashier($this);

    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 9000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHasErrors('amount');
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 100, 'method' => 'cash'])
        ->assertSessionHasErrors('cashier_acknowledged');

    $case->forceFill(['approval_status' => ImmigrationPetition::APPROVAL_PENDING])->save();
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 100, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'waiting for the admin'));
    expect($case->fresh()->payments)->toHaveCount(0);

    // A case of another kind under this id is not found.
    $this->actingAs($cashier)->get(route('cashier.immigration.cases.show', ['spouse', $case->id]))->assertNotFound();
});

test('a case with no fee cannot go to the BI: the agent is told to enter the fee', function () {
    [, $agent, , $case] = eccAtCashier($this, 0);

    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Filed', 'status' => 'submitted'])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'no fee yet'));
});

test('an ACR I-Card renewal on file goes through the cashier too: no BI filing before a payment', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456']);
    // The service is retired, so the renewal is one already on file.
    ImmigrationPetition::create(['immigration_client_id' => $sheet->id, 'type' => 'renewal', 'details' => []]);

    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'service' => 'permanent_13a_series', 'last_name' => 'Kim', 'given_name' => 'Minjun', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'petition' => ['details' => [], 'fee' => 3500, 'payment_type' => 'full', 'amount_paid' => 3500],
    ])->assertSessionHasNoErrors();
    $case = $sheet->fresh()->openPetition('renewal');
    expect($case->reference())->toStartWith('ACR-')->and($case->amount_paid)->toBeNull();

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['renewal', $case->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));

    $submit = fn () => $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['renewal', $case->id]), ['remark' => 'Filed at BI', 'status' => 'submitted']);
    $submit()->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));

    expect($this->actingAs($cashier)->get(route('cashier.immigration'))->viewData('rows')->pluck('reference'))->toContain($case->reference());
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['renewal', $case->id]), ['amount' => 3500, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Paid in full.'));

    $submit()->assertSessionHas('success');
    expect($case->fresh()->workflow_status)->toBe('submitted');
});

test('a Re-stamping goes through the cashier too: no BI filing or release before a payment', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456']);

    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'service' => 're_stamping_amendment', 'last_name' => 'Kim', 'given_name' => 'Minjun', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'restamping' => ['applications' => ['transfer'], 'fee' => 4200, 'payment_type' => 'full', 'amount_paid' => 4200],
    ])->assertSessionHasNoErrors();
    $case = $sheet->fresh()->openRestamping();
    expect($case->reference())->toStartWith('RS-')->and($case->amount_paid)->toBeNull();

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['restamping', $case->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));

    $status = fn (string $to) => $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['restamping', $case->id]), ['remark' => 'At the BI', 'status' => $to, 'released_on' => now()->toDateString()]);
    $status('submitted')->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));
    $status('released')->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));

    expect($this->actingAs($cashier)->get(route('cashier.immigration'))->viewData('rows')->pluck('reference'))->toContain($case->reference());
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['restamping', $case->id]), ['amount' => 2000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Balance: ₱2,200.00'));

    $status('submitted')->assertSessionHas('success');
    expect($case->fresh()->workflow_status)->toBe('submitted');
});

test('every other service goes through the cashier too: no BI filing or release before a payment', function (string $service, string $kind, string $prefix, array $form) {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456', 'visa_expiry_date' => '2026-09-01']);

    // A payment typed into the form is ignored: only the fee is kept.
    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'service' => $service, 'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-09-01',
        'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        $prefix => $form + ['fee' => 5000, 'payment_type' => 'full', 'amount_paid' => 5000],
    ])->assertSessionHasNoErrors();
    $case = ImmigrationCases::caseFor($sheet->fresh(), $service, null);
    expect($case)->not->toBeNull()->and((float) $case->fee)->toBe(5000.0)->and($case->amount_paid)->toBeNull();

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', [$kind, $case->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));

    $status = fn (User $user, string $to) => $this->actingAs($user)->post(route('admin.immigration.cases.status', [$kind, $case->id]), ['remark' => 'At the BI', 'status' => $to, 'released_on' => now()->toDateString()]);
    foreach (['submitted', 'awaiting_decision', 'approved', 'released'] as $to) {
        $status($agent, $to)->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));
    }
    $status($admin, 'submitted')->assertSessionHas('error');
    expect($case->fresh()->workflow_status)->toBeNull()->and($case->fresh()->released_on)->toBeNull();

    expect($this->actingAs($cashier)->get(route('cashier.immigration'))->viewData('rows')->pluck('reference'))->toContain($case->reference());
    $this->actingAs($cashier)->get(route('cashier.immigration.cases.show', [$kind, $case->id]))->assertOk();
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', [$kind, $case->id]), ['amount' => 1000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Balance: ₱4,000.00'));

    $status($agent, 'submitted')->assertSessionHas('success');
    expect($case->fresh()->workflow_status)->toBe('submitted');
})->with([
    'Visa Overstaying' => ['visa_overstaying', 'overstay', 'overstay', ['expired_on' => '2026-09-01']],
    '13A Spouse' => ['13a_spouse', 'spouse', 'petition', ['details' => ['spouse_name' => 'Maria']]],
    '13A Permanent' => ['13a_permanent', 'permanent', 'petition', ['details' => ['spouse_name' => 'Maria']]],
    'Dual Citizenship' => ['dual_citizenship', 'dual', 'petition', ['details' => []]],
    'Visa Downgrading' => ['visa_downgrading', 'downgrade', 'petition', ['details' => []]],
]);

test('the cashier searches every immigration file by client, passport, case reference or SOA number', function () {
    [, , $cashier, $case] = eccAtCashier($this);
    $other = ImmigrationClient::create(['last_name' => 'Santos', 'given_name' => 'Ana', 'passport_number' => 'P999']);
    $otherCase = ImmigrationPetition::create(['immigration_client_id' => $other->id, 'type' => 'dual', 'details' => [], 'fee' => 900, 'approval_status' => 'approved', 'reviewed_at' => now()]);
    $row = $other->extensions()->create(['sequence' => 1, 'extension_date' => now()->toDateString(), 'estimated_cost' => 2930, 'soa_or_number' => 'SOA-2026-0042', 'approval_status' => 'approved', 'reviewed_at' => now()]);
    $found = fn (string $search) => $this->actingAs($cashier)->get(route('cashier.immigration', ['search' => $search]))->assertOk()->viewData('rows')->pluck('reference')->all();

    expect($found('Kim'))->toBe([$case->reference()])
        ->and($found('M123456'))->toBe([$case->reference()])
        ->and($found($case->reference()))->toBe([$case->reference()])
        ->and($found('SOA-2026-0042'))->toBe(['SOA-2026-0042'])
        ->and($found('Santos'))->toEqualCanonicalizing([$otherCase->reference(), $row->soa_or_number])
        ->and($found('Nobody'))->toBe([]);
});

test('approving a Visa Extension row that is already paid does not send it back to the cashier', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21']);
    // Paid and renewed, then an agent's edit sent it back for approval.
    $sheet->extensions()->create(['sequence' => 1, 'extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'amount_paid' => 2930,
        'duration' => '29 days', 'visa_extended_at' => now(), 'approval_status' => 'pending', 'approval_requested_at' => now()]);

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_ends_with($m, 'is approved.') && ! str_contains($m, 'cashier'));
});

test('nobody can clear a Visa Extension row the cashier took money on, the admin included', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $sheet = ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21']);
    $sheet->extensions()->create(['sequence' => 1, 'extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'amount_paid' => 1000, 'approval_status' => 'approved']);

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '', 'details' => '', 'estimated_cost' => '', 'refund' => '']],
    ])->assertSessionHas('error', fn (string $m) => str_contains($m, 'has a payment recorded at the cashier'));

    expect($sheet->fresh()->extensionAt(1)->exists)->toBeTrue()->and((float) $sheet->fresh()->extensionAt(1)->estimated_cost)->toBe(2930.0);
});

test('the cashier prints a Statement of Account for a case, with its terms schedule', function () {
    [, , $cashier, $case] = eccAtCashier($this);
    $this->actingAs($cashier)->post(route('cashier.payment-plan', ['case', $case->id, 'ecc']), ['payment_type' => 'terms', 'terms_payments' => 2, 'terms_days' => 30]);
    $this->actingAs($cashier)->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 1250, 'method' => 'cash', 'reference' => 'OR-9', 'cashier_acknowledged' => 1]);

    $this->actingAs($cashier)->get(route('cashier.immigration.cases.show', ['ecc', $case->id]))->assertOk()
        ->assertSee(route('cashier.immigration.cases.soa', ['ecc', $case->id]), false);

    $this->actingAs($cashier)->get(route('cashier.immigration.cases.soa', ['ecc', $case->id]))->assertOk()
        ->assertSee('SOA-'.$case->reference())->assertSee('ECC service fee')->assertSee('Terms')
        ->assertSee('Payment schedule')->assertSee('Final payment')->assertSee('₱2,500.00')->assertSee('₱1,250.00')->assertSee('OR-9');

    $this->actingAs($cashier)->get(route('cashier.immigration.cases.soa', ['nope', $case->id]))->assertNotFound();
});
