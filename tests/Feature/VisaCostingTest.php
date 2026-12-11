<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\VisaApplication;
use App\Services\VisaPaymentRecorder;
use App\Support\VisaWorksheets;
use Illuminate\Support\Facades\Notification;

/**
 * Costing details on the visa approval: the admin changes the fees or adds lines (description, amount, remarks) when
 * approving; the total becomes their sum; the agreement lists them; a changed amount after signing clears the
 * signature until the client signs the new agreement; remarks only keep it.
 */
function costedEVisa(User $agent, bool $signed = true, array $store = []): VisaApplication
{
    test()->actingAs($agent)->post(route('visa.applications.store'), $store + [
        'service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'client_email' => 'jane@example.com', 'destination_country' => 'Cambodia',
        'applicant_type' => 'individual',
    ])->assertSessionHasNoErrors();
    $file = VisaApplication::latest('id')->firstOrFail();

    test()->post(route('visa.applications.stage', $file), ['service_fee' => 5000, 'visa_fee' => 5000])->assertSessionHas('success');
    if ($signed) {
        test()->post(route('visa.applications.stage', $file))->assertSessionHas('success');
    }
    test()->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('success');

    return $file->fresh();
}

/** @return array<int, array<string, mixed>> */
function costingLines(VisaApplication $file, array $changes = [], array $extra = []): array
{
    $rows = array_map(fn (array $row) => ['id' => $row['id'], 'fee_key' => $row['fee_key'], 'description' => $row['description'], 'amount' => $row['amount'], 'remarks' => $row['remarks']], $file->fresh()->costingRows());
    foreach ($changes as $index => $change) {
        $rows[$index] = $change + $rows[$index];
    }

    return array_merge($rows, $extra);
}

function approveWithCosting(object $test, User $admin, VisaApplication $file, ?array $lines)
{
    return $test->actingAs($admin)->post(route('admin.visa-approvals.approve', ['file', $file->id]), array_filter([
        'admin_acknowledged' => 1,
        'costing_open' => $lines === null ? 0 : 1,
        'costing' => $lines,
    ], fn ($value) => $value !== null));
}

beforeEach(function () {
    Notification::fake();
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    $this->admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'admin']);
});

test('the approve form offers Add Costing Details, starting from the service and visa fee', function () {
    $file = costedEVisa($this->agent);
    expect($file->approval_status)->toBe('pending');

    expect($file->costingRows())->toBe([
        ['id' => null, 'fee_key' => 'service_fee', 'description' => 'Service Fee', 'amount' => 5000.0, 'remarks' => '', 'parts' => []],
        ['id' => null, 'fee_key' => 'visa_fee', 'description' => 'Visa Fee', 'amount' => 5000.0, 'remarks' => '', 'parts' => []],
    ]);

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index'))->assertOk()->assertSee('Add Costing Details')->assertSee('Costing details');
    $this->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()->assertSee('Add Costing Details');
});

test('approving without opening the costing leaves the fees as the agent saved them', function () {
    $file = costedEVisa($this->agent);

    approveWithCosting($this, $this->admin, $file, null)->assertSessionHas('success');

    $file->refresh();
    expect($file->approval_status)->toBe('approved')->and($file->costLines()->count())->toBe(0)
        ->and((float) $file->total_amount)->toBe(10000.0)->and($file->agreement_signed_at)->not->toBeNull()
        ->and($file->costingNeedsReprint())->toBeFalse();
});

test('the admin edits the fees and adds lines; the total is their sum and the signature is cleared', function () {
    $file = costedEVisa($this->agent);

    approveWithCosting($this, $this->admin, $file, costingLines($file, [1 => ['amount' => 5500]], [
        ['description' => 'Courier', 'amount' => 1500, 'remarks' => 'Embassy pick-up and delivery'],
        ['description' => 'Photos', 'amount' => 500],
    ]))->assertSessionHas('success', fn (string $message) => str_contains($message, 'PHP 12,500.00') && str_contains($message, 'sign again'));

    $file->refresh();
    expect($file->approval_status)->toBe('approved')
        ->and((float) $file->total_amount)->toBe(12500.0)
        ->and((float) $file->service_fee)->toBe(5000.0)->and((float) $file->visa_fee)->toBe(5500.0)
        ->and($file->costLines->map(fn ($line) => [$line->description, (float) $line->amount, $line->remarks])->all())->toBe([
            ['Service Fee', 5000.0, null], ['Visa Fee', 5500.0, null], ['Courier', 1500.0, 'Embassy pick-up and delivery'], ['Photos', 500.0, null],
        ])
        ->and($file->agreement_signed_at)->toBeNull()->and($file->agreement_resign_needed)->toBeTrue()
        ->and((float) $file->costing_previous_total)->toBe(10000.0)->and($file->costing_updated_by)->toBe($this->admin->id);

    expect(ActivityLog::where('action', 'COSTING')->latest('id')->value('description'))
        ->toContain('10,000.00 → PHP 12,500.00')->toContain('Visa Fee 5,000.00 → 5,500.00')->toContain('added Courier 1,500.00')->toContain('signature was cleared');

    // The cashier collects the new total.
    expect($file->outstandingBalance())->toBe(12500.0);
});

test('the agent reprints, the client signs the new agreement, and the file can move on', function () {
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => 'Courier', 'amount' => 1500, 'remarks' => 'Embassy pick-up']]));
    $file->refresh();

    // Held: the file does not move on, and the notice says why.
    expect($file->stageBlocker())->toContain('amounts changed after the client signed');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Costing changed by '.$this->admin->name)->assertSee('PHP 10,000.00 → PHP 11,500.00')
        ->assertSee('signature was cleared')->assertSee('Reprint agreement')->assertDontSee('Client signed the new agreement')
        ->assertSee('Courier')->assertSee('Embassy pick-up');

    // Recording the signature before printing the new agreement is refused.
    $this->from(route('visa.applications.show', $file))->post(route('visa.applications.agreement-resigned', $file))->assertSessionHas('error');

    $this->get(route('visa.applications.agreement', $file))->assertOk()
        ->assertSee('Service Fee')->assertSee('Visa Fee')->assertSee('Courier')->assertSee('Embassy pick-up')
        ->assertSee('PhP 1,500.00')->assertSee('PhP 11,500.00');
    expect($file->fresh()->agreement_reprinted_at)->not->toBeNull();

    $this->get(route('visa.applications.show', $file))->assertSee('Client signed the new agreement');
    $this->post(route('visa.applications.agreement-resigned', $file))->assertSessionHas('success');

    $file->refresh();
    expect($file->agreement_signed_at)->not->toBeNull()->and($file->agreement_resign_needed)->toBeFalse()
        ->and($file->costingNeedsReprint())->toBeFalse()
        ->and((string) $file->stageBlocker())->not->toContain('amounts changed');
    $this->get(route('visa.applications.show', $file))->assertDontSee('Reprint agreement');
});

test('remarks or descriptions only keep the signature; the agent is told a reprint is optional', function () {
    $file = costedEVisa($this->agent);

    approveWithCosting($this, $this->admin, $file, costingLines($file, [
        0 => ['remarks' => 'Covers the e-Visa encoding'],
        1 => ['description' => 'Embassy Visa Fee'],
    ], [['description' => 'Free folder', 'amount' => 0]]))->assertSessionHas('success', fn (string $message) => str_contains($message, 'reprint'));

    $file->refresh();
    expect($file->agreement_signed_at)->not->toBeNull()->and($file->agreement_resign_needed)->toBeFalse()
        ->and($file->costing_amounts_changed)->toBeFalse()->and((float) $file->total_amount)->toBe(10000.0)
        ->and($file->costingNeedsReprint())->toBeTrue()->and((string) $file->stageBlocker())->not->toContain('amounts changed');

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Costing details updated by')->assertSee('Reprint the agreement if the client needs a copy')
        ->assertSee('Covers the e-Visa encoding')->assertSee('Embassy Visa Fee');

    $this->get(route('visa.applications.agreement', $file))->assertOk()->assertSee('Covers the e-Visa encoding');
    expect($file->fresh()->costingNeedsReprint())->toBeFalse();
});

test('a file not yet signed keeps nothing to clear: the agent just prints the new agreement', function () {
    $file = costedEVisa($this->agent, signed: false);

    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 6000]]))->assertSessionHas('success');

    $file->refresh();
    expect((float) $file->total_amount)->toBe(11000.0)->and($file->agreement_resign_needed)->toBeFalse()
        ->and($file->costingNeedsReprint())->toBeTrue();
});

test('the costing is refused below what the client paid, and nothing is approved', function () {
    $file = costedEVisa($this->agent);
    $file->forceFill(['amount_paid' => 8000])->save();

    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 1000], 1 => ['amount' => 1000]]))
        ->assertSessionHasErrors('costing');

    $file->refresh();
    expect($file->approval_status)->toBe('pending')->and((float) $file->total_amount)->toBe(10000.0)->and($file->costLines()->count())->toBe(0);
});

test('every line needs a description and an amount that is not negative', function () {
    $file = costedEVisa($this->agent);

    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => '', 'amount' => 100]]))->assertSessionHasErrors('costing.2.description');
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => -5]]))->assertSessionHasErrors('costing.0.amount');
    expect($file->fresh()->approval_status)->toBe('pending');
});

test('the service and visa fee lines cannot be dropped: a missing one is kept at 0', function () {
    $file = costedEVisa($this->agent);
    $lines = costingLines($file);
    unset($lines[1]);

    approveWithCosting($this, $this->admin, $file, array_values($lines))->assertSessionHas('success');

    $file->refresh();
    expect($file->costLines->pluck('fee_key')->all())->toBe(['service_fee', 'visa_fee'])
        ->and((float) $file->visa_fee)->toBe(0.0)->and((float) $file->total_amount)->toBe(5000.0);
});

test('an agent edit later moves the fee line and keeps the lines the admin added', function () {
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => 'Courier', 'amount' => 1500]]));

    $file->refresh();
    $file->forceFill(['visa_fee' => 6000])->save();
    $file->syncCostLines();

    $file->refresh();
    expect($file->costLines->firstWhere('fee_key', 'visa_fee')->amount)->toEqual('6000.00')
        ->and($file->costLines->firstWhere('description', 'Courier'))->not->toBeNull()
        ->and((float) $file->total_amount)->toBe(12500.0);
});

test('the approvals list shows the costing only on files waiting for approval', function () {
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => 'Courier', 'amount' => 1500]]));

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index', ['tab' => 'approved']))->assertOk()
        ->assertSee($file->reference)->assertDontSee('Add Costing Details');
    $this->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()->assertSee('Courier');
});

test('a group E-Visa keeps the admin\'s costing when its applicants change, and the agent is warned', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), [
        'service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'client_email' => 'jane@example.com', 'destination_country' => 'Cambodia',
        'applicant_type' => 'group', 'members' => [['first_name' => 'Ana', 'last_name' => 'Reyes']],
    ])->assertSessionHasNoErrors();
    $file = VisaApplication::latest('id')->firstOrFail();
    $this->post(route('visa.applications.stage', $file), ['service_fee' => 2500, 'visa_fee' => 2500])->assertSessionHas('success');
    $this->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('success');

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index'))->assertSee('Amounts are for the whole group of 2.');
    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => 'Group discount', 'amount' => 0, 'remarks' => 'Waived courier']]))->assertSessionHas('success');
    expect($file->fresh()->costing_headcount)->toBe(2);

    // Returned later (the list opens again): a third person does not reprice the admin's lines.
    $file->forceFill(['approval_status' => 'returned'])->save();
    $this->actingAs($this->agent)->post(route('visa.applicants.store', $file), ['first_name' => 'Carl', 'last_name' => 'Diaz'])->assertSessionHas('success');

    $file->refresh();
    expect((float) $file->total_amount)->toBe(10000.0)->and($file->costingHeadcountChanged())->toBeTrue();
    $this->get(route('visa.applications.show', $file))->assertSee('The admin set the costing for 2 applicants; the file now has 3.');
});

test('a Non-Immigrant file takes the costing too, with its lines on the booking agreement', function () {
    $this->actingAs($this->agent)->post('/visa-assistance/applications', [
        'service_type' => 'visit_visa', 'client_name' => 'Mark Lim', 'client_email' => 'mark@example.com',
        'destination_country' => 'Japan', 'has_inviter' => 0, 'purpose' => 'tourist', 'processing_speed' => 'regular', 'service_fee' => 3500,
    ] + (($sheet = VisaWorksheets::resolve('Japan', null, 'tourist')) ? ['form_'.$sheet => ['phone' => '0917 000 0000']] : []))->assertRedirect();
    $file = VisaApplication::latest('id')->firstOrFail();
    expect($file->approval_status)->toBe('pending');

    approveWithCosting($this, $this->admin, $file, costingLines($file, [], [['description' => 'Document translation', 'amount' => 800, 'remarks' => 'Two pages, Japanese']]))->assertSessionHas('success');

    $file->refresh();
    expect((float) $file->total_amount)->toBe(4300.0)->and($file->agreement_resign_needed)->toBeFalse();
    $this->actingAs($this->agent)->get(route('visa.applications.agreement', $file))->assertOk()
        ->assertSee('Document translation')->assertSee('Two pages, Japanese')->assertSee('PhP 4,300.00');
});

test('the Step 2 signature button waits for the new agreement too', function () {
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 6000]]));

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertSee('record the new signature at the top of the page')
        ->assertDontSee('Client signed the agreement</button>', false);
    $this->from(route('visa.applications.show', $file))->post(route('visa.applications.stage', $file))->assertSessionHas('error');
    expect($file->fresh()->agreement_signed_at)->toBeNull();

    $this->get(route('visa.applications.agreement', $file))->assertOk();
    $this->post(route('visa.applications.stage', $file))->assertSessionHas('success');
    expect($file->fresh()->agreement_signed_at)->not->toBeNull()->and($file->fresh()->agreement_resign_needed)->toBeFalse();
});

test('the cashier takes no payment until the client signs the new amounts', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 6000]]));
    $file->refresh();

    expect(VisaPaymentRecorder::blockedReason($file))->toContain('client signs the new agreement');
    $this->actingAs($cashier)->get(route('cashier.visa.show', $file->id))->assertOk()->assertSee('client signs the new agreement');
    $this->post(route('cashier.visa.store', $file->id), ['amount' => 1000, 'method' => 'cash', 'cashier_acknowledged' => 1])->assertSessionHas('error');
    expect((float) $file->fresh()->amount_paid)->toBe(0.0);

    $this->actingAs($this->agent)->get(route('visa.applications.agreement', $file));
    $this->post(route('visa.applications.agreement-resigned', $file))->assertSessionHas('success');
    expect(VisaPaymentRecorder::blockedReason($file->fresh()))->toBeNull();
});

test('an agent changing the fee after the client signed clears the signature too', function () {
    $file = costedEVisa($this->agent);
    // Returned by the admin: the agent can change the fee again.
    $this->actingAs($this->admin)->post(route('admin.visa-approvals.reject', ['file', $file->id]), ['review_note' => 'Check the fee'])->assertSessionHas('success');

    // The same fee saved again keeps the signature.
    $this->actingAs($this->agent)->post(route('visa.applications.stage', $file), ['service_fee' => 5000, 'visa_fee' => 5000])->assertSessionHas('success');
    expect($file->fresh()->agreement_signed_at)->not->toBeNull();

    $this->post(route('visa.applications.stage', $file), ['service_fee' => 4500, 'visa_fee' => 5000])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message) => str_contains($message, 'sign again'));

    $file->refresh();
    expect($file->agreement_signed_at)->toBeNull()->and($file->agreement_resign_needed)->toBeTrue()
        ->and((float) $file->costing_previous_total)->toBe(10000.0)->and((float) $file->total_amount)->toBe(9500.0)
        ->and($file->costing_updated_by)->toBe($this->agent->id);
    $this->get(route('visa.applications.show', $file))->assertSee('Costing changed by '.$this->agent->name)->assertSee('PHP 10,000.00 → PHP 9,500.00');

    // Not signed yet: a fee change clears nothing.
    $fresh = costedEVisa($this->agent, signed: false);
    $this->actingAs($this->admin)->post(route('admin.visa-approvals.reject', ['file', $fresh->id]), ['review_note' => 'Check']);
    $this->actingAs($this->agent)->post(route('visa.applications.stage', $fresh), ['service_fee' => 4000, 'visa_fee' => 5000]);
    expect($fresh->fresh()->agreement_resign_needed)->toBeFalse();
});

test('a Non-Immigrant edit that changes the fees after signing clears the signature', function () {
    $edit = [
        'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com',
        'destination_country' => 'United Arab Emirates', 'checklist_key' => 'uae_tourist', 'visa_duration_days' => 30, 'has_inviter' => 1,
        'processing_speed' => 'regular', 'service_fee' => 3500, 'visa_fee' => 6500,
    ];
    $this->actingAs($this->agent)->post(route('visa.applications.store'), $edit + ['service_type' => 'visit_visa'])->assertSessionHasNoErrors();
    $file = VisaApplication::latest('id')->firstOrFail();
    approveWithCosting($this, $this->admin, $file, null);
    $file->forceFill(['status' => 'agreement', 'agreement_signed_at' => now()])->save();

    $this->actingAs($this->agent)->put(route('visa.applications.update', $file), ['service_fee' => 4000, 'service_type' => 'visit_visa'] + $edit)
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message) => str_contains($message, 'sign again'));

    $file->refresh();
    expect($file->agreement_signed_at)->toBeNull()->and($file->agreement_resign_needed)->toBeTrue()->and((float) $file->total_amount)->toBe(10500.0);
});

test('where AMEGA pays the visa fee, the Visa Fee line is marked and cannot be emptied or changed while its payment is pending', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com',
        'destination_country' => 'United Arab Emirates', 'checklist_key' => 'uae_tourist', 'visa_duration_days' => 30, 'has_inviter' => 1,
        'processing_speed' => 'regular', 'service_fee' => 3500, 'visa_fee' => 6500,
    ])->assertSessionHasNoErrors();
    $file = VisaApplication::latest('id')->firstOrFail();
    expect($file->flowRule('pays_visa_fee'))->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index'))->assertSee('AMEGA pays this amount to the embassy');

    // Moving the visa fee to another line would leave nothing to pay the embassy from.
    approveWithCosting($this, $this->admin, $file, costingLines($file, [1 => ['amount' => 0]], [['description' => 'Embassy fee', 'amount' => 6500]]))
        ->assertSessionHasErrors('costing');
    expect($file->fresh()->approval_status)->toBe('pending');

    // A visa fee payment already asked for: the Visa Fee line stays as it is; other lines can still change.
    $file->forceFill(['visa_payout_status' => 'requested', 'visa_payout_amount' => 6500])->save();
    approveWithCosting($this, $this->admin, $file, costingLines($file, [1 => ['amount' => 7000]]))->assertSessionHasErrors('costing');
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 4000]]))->assertSessionHas('success');
    expect((float) $file->fresh()->total_amount)->toBe(10500.0);
});

test('on the preview the costing sits in the Payment card and is sent with the Approve at the top', function () {
    $file = costedEVisa($this->agent);

    $page = $this->actingAs($this->admin)->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()
        ->assertSee('id="approve-file-'.$file->id.'"', false)->assertSee('Add Costing Details')->getContent();
    // The card's fields belong to the Approve form, which holds no costing of its own.
    expect(substr_count($page, 'form="approve-file-'.$file->id.'"'))->toBeGreaterThanOrEqual(6)
        ->and(substr_count($page, 'data-costing'))->toBe(1);

    // The agent's preview shows the card as before, with nothing to edit.
    $this->actingAs($this->agent)->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()->assertDontSee('Add Costing Details');
});

test('the Service Fee can be broken down: its parts set the fee and print under it', function () {
    $file = costedEVisa($this->agent, signed: false);

    // The amount sent for the fee is ignored: its parts make it.
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['amount' => 1, 'parts' => [
        ['description' => 'Processing', 'amount' => 3000],
        ['description' => 'Documentation', 'amount' => 1500],
        ['description' => 'Courier', 'amount' => 1000],
    ]]]))->assertSessionHasNoErrors()->assertSessionHas('success');

    $file->refresh();
    $fee = $file->costLines->firstWhere('fee_key', 'service_fee');
    expect((float) $fee->amount)->toBe(5500.0)->and((float) $file->service_fee)->toBe(5500.0)->and((float) $file->total_amount)->toBe(10500.0)
        ->and($fee->parts)->toBe([['description' => 'Processing', 'amount' => 3000], ['description' => 'Documentation', 'amount' => 1500], ['description' => 'Courier', 'amount' => 1000]]);
    expect(ActivityLog::where('action', 'COSTING')->latest('id')->value('description'))->toContain('breakdown: Processing 3,000.00, Documentation 1,500.00, Courier 1,000.00');

    $this->actingAs($this->agent)->get(route('visa.applications.agreement', $file))->assertOk()
        ->assertSeeInOrder(['Service Fee', 'PhP 5,500.00', 'Processing', 'PhP 3,000.00', 'Documentation', 'PhP 1,500.00', 'Courier', 'PhP 1,000.00', 'Visa Fee']);
    $this->get(route('visa.applications.show', $file))->assertSee('Processing 3,000.00');
});

test('only the Service Fee takes a breakdown, each part needs a name, and moving money between parts after signing clears the signature', function () {
    $file = costedEVisa($this->agent);

    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['parts' => [['description' => '', 'amount' => 100]]]]))
        ->assertSessionHasErrors('costing.0.parts.0.description');

    // Parts sent on the Visa Fee are ignored.
    approveWithCosting($this, $this->admin, $file, costingLines($file, [
        0 => ['parts' => [['description' => 'Processing', 'amount' => 4000], ['description' => 'Courier', 'amount' => 1000]]],
        1 => ['parts' => [['description' => 'Embassy', 'amount' => 1]]],
    ]))->assertSessionHas('success');
    $file->refresh();
    expect($file->costLines->firstWhere('fee_key', 'visa_fee')->parts)->toBeNull()
        ->and((float) $file->visa_fee)->toBe(5000.0)
        // Same 5,000 fee, but the client signed one Service Fee line: the parts are new amounts on the agreement.
        ->and($file->agreement_resign_needed)->toBeTrue();
});

test('an agent changing the Service Fee drops a breakdown that no longer adds up', function () {
    $file = costedEVisa($this->agent);
    approveWithCosting($this, $this->admin, $file, costingLines($file, [0 => ['parts' => [['description' => 'Processing', 'amount' => 4000], ['description' => 'Courier', 'amount' => 1000]]]]));

    $file->refresh();
    $file->forceFill(['service_fee' => 6000])->save();
    $file->syncCostLines();

    $fee = $file->fresh()->costLines->firstWhere('fee_key', 'service_fee');
    expect((float) $fee->amount)->toBe(6000.0)->and($fee->parts)->toBeNull();
});

test('the editor offers a Breakdown on the Service Fee line', function () {
    $file = costedEVisa($this->agent);
    $this->actingAs($this->admin)->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()
        ->assertSee('+ Breakdown')->assertSee('+ Add part')->assertSee('[parts][${p}][amount]', false);
});
