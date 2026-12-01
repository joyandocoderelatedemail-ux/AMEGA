<?php

use App\Models\ImmigrationClient;
use App\Models\ImmigrationPetition;
use App\Models\User;
use App\Notifications\ImmigrationApprovalRequestedNotification;
use App\Support\ImmigrationCases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function approvalAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function approvalAgent(): User
{
    return User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
}

function approvalSheet(): ImmigrationClient
{
    return ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456', 'nationality' => 'Korean', 'visa_expiry_date' => '2026-10-21']);
}

/** An ECC saved the way the wizard sends it, with the acknowledgement ticked. */
function saveEcc(object $test, User $user, ImmigrationClient $sheet, array $petition = [], array $extra = [])
{
    return $test->actingAs($user)->put(route('admin.client-sheets.update', $sheet), array_merge([
        'service' => 'ecc', 'last_name' => 'Kim', 'given_name' => 'Minjun', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'petition' => ['details' => ['ecc_kind' => 'ecc']] + $petition,
    ], $extra));
}

test('the last step asks for an acknowledgement before saving, and the save is refused without it', function () {
    $sheet = approvalSheet();
    $admin = approvalAdmin();

    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc']))->assertOk()
        ->assertSee('I acknowledge that the dates, the fee, the payment and all the details entered are correct.')
        ->assertSee('name="acknowledged"', false)->assertSee('name="acknowledgement_required"', false)
        ->assertSee(':disabled="! acknowledged"', false);

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), [
        'service' => 'ecc', 'last_name' => 'Kim', 'given_name' => 'Minjun', 'acknowledgement_required' => 1,
        'petition' => ['details' => ['ecc_kind' => 'ecc']],
    ])->assertSessionHasErrors('acknowledged');
    expect($sheet->fresh()->petitions)->toHaveCount(0);

    saveEcc($this, $admin, $sheet)->assertSessionHasNoErrors();
    expect($sheet->fresh()->petitions)->toHaveCount(1);
});

test('an admin saving a case approves it on the spot, and nothing is sent', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $sheet = approvalSheet();

    saveEcc($this, $admin, $sheet);

    $case = $sheet->fresh()->openPetition('ecc');
    expect($case->approval_status)->toBe('approved')->and($case->reviewed_by)->toBe($admin->id)->and($case->acknowledged_by)->toBe($admin->id);
    Notification::assertNothingSent();
});

test('an agent saving a case sends it to the admins, and cannot print or file it until it is approved', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();

    saveEcc($this, $agent, $sheet)->assertSessionHas('success', fn (string $m) => str_contains($m, 'Sent to the admin for approval.'));

    $case = $sheet->fresh()->openPetition('ecc');
    expect($case->approval_status)->toBe('pending')->and($case->acknowledged_by)->toBe($agent->id)->and($case->approval_requested_at)->not->toBeNull();
    Notification::assertSentTo($admin, ImmigrationApprovalRequestedNotification::class);

    // Printing goes back to the case; the admin prints it.
    $this->actingAs($agent)->get(route('admin.client-sheets.petition-form', [$sheet, 'ecc', 'case' => $case->id]))->assertRedirect()
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'waiting for an admin to approve it'));
    $this->actingAs($agent)->get(route('admin.client-sheets.petition-checklist', [$sheet, 'ecc', 'case' => $case->id]))->assertRedirect();
    $this->actingAs($admin)->get(route('admin.client-sheets.petition-form', [$sheet, 'ecc', 'case' => $case->id]))->assertOk();

    // The status is locked while it waits (the dropdown is disabled): no status at all, and no release.
    foreach (['for_validation', 'submitted', 'awaiting_decision', 'for_briefing', 'approved'] as $status) {
        $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => $status])->assertSessionHas('error');
    }
    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => 'released', 'released_on' => now()->toDateString()])->assertSessionHas('error');
    expect($case->fresh()->workflow_status)->toBeNull()->and($case->fresh()->released_on)->toBeNull();
});

test('Save and print by an agent stays on the case and says it prints once approved', function () {
    Notification::fake();
    $agent = approvalAgent();
    $sheet = approvalSheet();

    $response = saveEcc($this, $agent, $sheet, [], ['then' => 'print']);
    $response->assertSessionHas('success', fn (string $m) => str_contains($m, 'You can print it once the admin approves it.'));
    expect($response->headers->get('Location'))->toContain('/edit')->not->toContain('/petition/ecc/form');
});

test('Save and print by an admin goes straight to the form', function () {
    $sheet = approvalSheet();

    $response = saveEcc($this, approvalAdmin(), $sheet, [], ['then' => 'print']);
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/petition/ecc/form');
});

test('an admin approves with an acknowledgement, and the agent can then print it, and file it once the cashier is paid', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet, ['fee' => 2000]);
    $case = $sheet->fresh()->openPetition('ecc');

    $this->actingAs($admin)->get(route('admin.immigration-approvals.index'))->assertOk()
        ->assertSee($case->reference())->assertSee('Minjun Kim')->assertSee($agent->name);

    // Only an admin reaches the page.
    $this->actingAs($agent)->get(route('admin.immigration-approvals.index'))->assertForbidden();
    $this->actingAs($agent)->post(route('admin.immigration-approvals.approve', ['ecc', $case->id]), ['admin_acknowledged' => 1])->assertForbidden();
    expect($case->fresh()->approval_status)->toBe('pending');

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['ecc', $case->id]))->assertSessionHasErrors('admin_acknowledged');
    expect($case->fresh()->approval_status)->toBe('pending');

    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['ecc', $case->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $case = $case->fresh();
    expect($case->approval_status)->toBe('approved')->and($case->reviewed_by)->toBe($admin->id)->and($case->reviewed_at)->not->toBeNull();

    $this->actingAs($agent)->get(route('admin.client-sheets.petition-form', [$sheet, 'ecc', 'case' => $case->id]))->assertOk();

    // Filed with the BI only after the cashier takes a payment.
    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => 'submitted'])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'no payment recorded at the cashier'));
    $this->actingAs(User::factory()->create(['role' => 'cashier']))->post(route('cashier.immigration.cases.store', ['ecc', $case->id]), ['amount' => 500, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success');
    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => 'submitted'])->assertSessionHas('success');
    expect($case->fresh()->workflow_status)->toBe('submitted');

    $this->actingAs($admin)->get(route('admin.immigration-approvals.index', ['tab' => 'approved']))->assertOk()->assertSee($case->reference());
});

test('a returned case shows the reason, blocks printing, and goes back to pending when the agent corrects it', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->openPetition('ecc');

    $this->actingAs($admin)->post(route('admin.immigration-approvals.reject', ['ecc', $case->id]), [])->assertSessionHasErrors('review_note');
    $this->actingAs($admin)->post(route('admin.immigration-approvals.reject', ['ecc', $case->id]), ['review_note' => 'The departure date is wrong'])->assertSessionHas('success');
    expect($case->fresh()->approval_status)->toBe('returned')->and($case->fresh()->review_note)->toBe('The departure date is wrong');

    $this->actingAs($agent)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id]))->assertOk()
        ->assertSee('Returned by the admin: The departure date is wrong');
    $this->actingAs($agent)->get(route('admin.client-sheets.petition-form', [$sheet, 'ecc', 'case' => $case->id]))->assertRedirect()
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'The departure date is wrong'));
    $this->actingAs($admin)->get(route('admin.immigration-approvals.index', ['tab' => 'returned']))->assertOk()->assertSee('The departure date is wrong');

    saveEcc($this, $agent, $sheet);
    $case = $case->fresh();
    expect($case->approval_status)->toBe('pending')->and($case->review_note)->toBeNull();
    Notification::assertSentToTimes($admin, ImmigrationApprovalRequestedNotification::class, 2);
});

test('the Cases list and the folder show a case waiting for the admin', function () {
    Notification::fake();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);

    $this->actingAs(approvalAdmin())->get(route('admin.immigration.cases'))->assertOk()->assertSee('Waiting for Admin Approval');
    $this->actingAs($agent)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc']))->assertOk()
        ->assertSee('Waiting for the admin to approve this file.');
});

test('every kind of case takes its fee only: a payment option or amount sent with the form is ignored', function () {
    $admin = approvalAdmin();
    $sheet = approvalSheet();
    $put = fn (array $payload) => $this->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), ['last_name' => 'Kim', 'given_name' => 'Minjun'] + $payload)->assertSessionHasNoErrors();
    $payment = ['fee' => '8000', 'payment_type' => 'full', 'amount_paid' => '8000', 'terms_count' => '3'];

    $put(['service' => 'visa_overstaying', 'overstay' => ['expired_on' => '2026-09-01'] + $payment]);
    $put(['service' => 're_stamping_amendment', 'restamping' => ['applications' => ['transfer']] + $payment]);
    $put(['service' => '13a_spouse', 'petition' => ['details' => ['spouse_name' => 'Maria']] + $payment]);

    foreach ([$sheet->fresh()->overstays->first(), $sheet->fresh()->restampings->first(), $sheet->fresh()->openPetition('spouse')] as $case) {
        expect((float) $case->fee)->toBe(8000.0)->and($case->amount_paid)->toBeNull()->and($case->payment_type)->toBeNull()
            ->and($case->paymentBalance())->toBe(8000.0)->and($case->approval_status)->toBe('approved');
    }

    // The form says the client pays at the cashier, and has no payment fields.
    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => '13a_spouse']))->assertOk()
        ->assertSee('the client pays at the cashier')->assertDontSee('name="petition[payment_type]"', false)->assertDontSee('name="petition[amount_paid]"', false);
});

test('a Visa Extension an agent adds waits for the admin, and the visa moves on once it is approved and paid at the cashier', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();

    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        // An Amount Paid sent with the form is ignored: the cashier records the money.
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'amount_paid' => 1000, 'duration' => '29 days']],
    ])->assertSessionHas('success', fn (string $m) => str_contains($m, 'Sent to the admin for approval.') && str_contains($m, 'The visa moves on once the admin approves the extension and the cashier records a payment.'));

    $row = $sheet->fresh()->extensionAt(1);
    expect($row->approval_status)->toBe('pending')->and($row->amount_paid)->toBeNull()
        ->and($row->visa_extended_at)->toBeNull()->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');
    Notification::assertSentTo($admin, ImmigrationApprovalRequestedNotification::class);

    // The BI forms for the folder wait too.
    $this->actingAs($agent)->get(route('admin.client-sheets.bi-form', [$sheet, 'cgaf']))->assertRedirect();
    $this->actingAs($admin)->get(route('admin.client-sheets.bi-form', [$sheet, 'cgaf']))->assertOk();

    $this->actingAs($admin)->get(route('admin.immigration-approvals.index'))->assertOk()->assertSee('Visa Extension')->assertSee('Minjun Kim');
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'goes to the cashier'));
    expect($sheet->fresh()->extensionAt(1)->approval_status)->toBe('approved')->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');

    // The cashier's first payment renews it.
    $this->actingAs(User::factory()->create(['role' => 'cashier']))->post(route('cashier.immigration.store', $sheet->fresh()->extensionAt(1)->id), ['amount' => 1000, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'renewed until November 19, 2026'));
    expect($sheet->fresh()->extensionAt(1)->visa_extended_at)->not->toBeNull()
        ->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-11-19');

    // Approving again moves nothing.
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), ['admin_acknowledged' => 1])->assertSessionHas('error');
    expect($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-11-19');
    $this->actingAs($agent)->get(route('admin.client-sheets.bi-form', [$sheet, 'cgaf']))->assertOk();
});

test('a returned Visa Extension goes back to the agent, and an admin adding one approves it at once', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    $row = ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'duration' => '29 days'];
    $payload = fn () => ['last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => $sheet->fresh()->visa_expiry_date->toDateString(), 'then' => 'stay', 'extensions' => [1 => $row]];

    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), $payload());
    $this->actingAs($admin)->post(route('admin.immigration-approvals.reject', ['extensions', $sheet->id]), ['review_note' => 'Wrong SOA number'])->assertSessionHas('success');
    expect($sheet->fresh()->extensionAt(1)->approval_status)->toBe('returned')->and($sheet->fresh()->visa_expiry_date->toDateString())->toBe('2026-10-21');
    $this->actingAs($agent)->get(route('admin.client-sheets.edit', $sheet))->assertOk()->assertSee('returned by the admin: Wrong SOA number');

    // The admin entering their own row is approved immediately.
    $other = approvalSheet();
    $this->actingAs($admin)->put(route('admin.client-sheets.update', $other), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'then' => 'stay', 'extensions' => [1 => $row],
    ])->assertSessionHas('success', fn (string $m) => str_contains($m, 'once the cashier records a payment'));
    expect($other->fresh()->extensionAt(1)->approval_status)->toBe('approved');
});

test('cases saved before approvals existed are not held up', function () {
    $agent = approvalAgent();
    $sheet = approvalSheet();
    $case = ImmigrationPetition::create(['immigration_client_id' => $sheet->id, 'type' => 'ecc', 'details' => [], 'fee' => 1000, 'amount_paid' => 1000]);

    expect($case->approval_status)->toBeNull()->and($case->isCleared())->toBeTrue();
    $this->actingAs($agent)->get(route('admin.client-sheets.petition-form', [$sheet, 'ecc', 'case' => $case->id]))->assertOk();
    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => 'submitted'])->assertSessionHas('success');
});

test('an admin opening a file from the approvals page sees a read-only preview they can approve or return', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->openPetition('ecc');

    // The approvals page links to the preview.
    $this->actingAs($admin)->get(route('admin.immigration-approvals.index'))->assertOk()
        ->assertSee('>Preview</a>', false)->assertSee('preview=1', false);

    $page = $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id, 'preview' => 1]))->assertOk()
        ->assertSee('Preview only')->assertSee('Nothing here can be changed from this page.')
        ->assertSee('Back to approvals')->assertSee(route('admin.immigration-approvals.approve', ['ecc', $case->id]), false)
        ->assertSee(route('admin.immigration-approvals.reject', ['ecc', $case->id]), false)
        ->assertSee('data-preview', false)->assertDontSee('Start a service')
        ->getContent();
    // The fields are disabled and the save buttons and uploads are hidden.
    expect($page)->toContain('field.disabled = true')->and($page)->toContain('form[data-preview] [data-save-controls]');
    // Every step is on one page to scroll through, with no step bar or Continue buttons.
    expect($page)->toContain('all: true')->toContain('The whole file')
        ->not->toContain('aria-label="Client sheet steps"')->not->toContain("'Continue to ' + titles[step + 1]");

    // The ordinary file stays editable.
    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id]))->assertOk()
        ->assertDontSee('Preview only')->assertDontSee('data-preview', false)->assertDontSee('Start a service');
    // An agent gets the same one-page view, with no Approve / Return of their own.
    $this->actingAs($agent)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id, 'preview' => 1]))->assertOk()
        ->assertSee('The whole file')->assertSee('Back to applications')->assertSee('Waiting for Admin Approval')
        ->assertDontSee(route('admin.immigration-approvals.approve', ['ecc', $case->id]), false)->assertDontSee('Preview only');

    // Once approved the preview has nothing left to approve, and offers Edit instead.
    $this->actingAs($admin)->post(route('admin.immigration-approvals.approve', ['ecc', $case->id]), ['admin_acknowledged' => 1]);
    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id, 'preview' => 1]))->assertOk()
        ->assertSee('Press Edit to change it.')->assertSee('>Edit</a>', false)->assertDontSee('Preview only')
        ->assertDontSee(route('admin.immigration-approvals.reject', ['ecc', $case->id]), false);
});

test('a Visa Extension an agent added previews the same way, approved from the banner', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    $this->actingAs($agent)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'amount_paid' => 2930, 'duration' => '29 days']],
    ]);

    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'preview' => 1]))->assertOk()
        ->assertSee('Preview only')->assertSee(route('admin.immigration-approvals.approve', ['extensions', $sheet->id]), false);
});

test('a service lists its transactions: an agent sees their own, with Open, the waiting state and New', function () {
    Notification::fake();
    $agent = approvalAgent();
    $other = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->petitions->first();

    $otherSheet = ImmigrationClient::create(['last_name' => 'Park', 'given_name' => 'Jisoo', 'passport_number' => 'P777777']);
    // The other agent's own folder (made while the first agent was signed in, so owned by them).
    $otherSheet->forceFill(['created_by' => $other->id])->save();
    saveEcc($this, $other, $otherSheet, [], ['last_name' => 'Park', 'given_name' => 'Jisoo']);

    $page = $this->actingAs($agent)->get(route('admin.client-sheets.applications', ['service' => 'ecc']))->assertOk()
        ->assertSee('Needs action')->assertSee('Minjun Kim')->assertDontSee('Jisoo Park')
        ->assertSee('Waiting for Admin Approval')
        ->assertSee(e(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id, 'preview' => 1])), false)
        ->assertSee(e(route('admin.client-sheets.start', ['service' => 'ecc'])), false)
        ->getContent();
    expect($page)->toContain('New ECC');

    // An admin sees every agent's applications.
    $this->actingAs(approvalAdmin())->get(route('admin.client-sheets.applications', ['service' => 'ecc']))->assertOk()
        ->assertSee('Minjun Kim')->assertSee('Jisoo Park');

    // A service nobody has started shows its empty state.
    $this->actingAs($agent)->get(route('admin.client-sheets.applications', ['service' => 'visa_downgrading']))->assertOk()
        ->assertSee('No Visa Downgrading transactions yet.');
});

test('waiting for the admin is part of the status dropdown, locked, and not a status an agent can set', function () {
    Notification::fake();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->petitions->first();

    // The dropdown reads Waiting for Admin Approval and is disabled; no separate badge is left.
    $page = $this->actingAs(approvalAdmin())->get(route('admin.immigration.cases'))->assertOk()->getContent();
    expect($page)->toContain('Waiting for Admin Approval')->not->toContain('Awaiting admin approval')
        ->and($page)->toMatch('/<select name="status"[^>]*disabled/');

    // It is not an option anyone can post.
    $this->actingAs($agent)->post(route('admin.immigration.cases.status', ['ecc', $case->id]), ['remark' => 'Test remark', 'status' => 'awaiting_admin'])
        ->assertSessionHas('error');
    expect($case->fresh()->workflow_status)->toBeNull();
});

test('an agent opening a returned file can edit it; a waiting one is read-only; New starts the next one for the same client', function () {
    Notification::fake();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->petitions->first();
    $preview = route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc', 'case' => $case->id, 'preview' => 1]);

    // Waiting: read-only, no Edit; the client already has an open ECC, so no New either.
    $this->actingAs($agent)->get($preview)->assertOk()
        ->assertDontSee('>Edit</a>', false)->assertDontSee('New ECC');

    // Returned by the admin: Edit appears, with the reason beside the locked status.
    $this->actingAs(approvalAdmin())->post(route('admin.immigration-approvals.reject', ['ecc', $case->id]), ['review_note' => 'Fix the passport number']);
    $this->actingAs($agent)->get($preview)->assertOk()
        ->assertSee('Returned by Admin')->assertSee('Fix the passport number')->assertSee('>Edit</a>', false);

    // Released: the client can start a new ECC, which opens on Step 0 of the same folder.
    $case->forceFill(['released_on' => now()->toDateString(), 'approval_status' => 'approved'])->save();
    $this->actingAs($agent)->get($preview)->assertOk()
        ->assertSee(e(route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'service' => 'ecc'])), false)
        ->assertSee('Start a new ECC from this file')->assertSee("filled in with this file's answers", false);

    // An older ECC of the same client is not what the new one copies, so its button stays plain.
    $newer = $sheet->petitions()->create(['type' => 'ecc', 'details' => ['ecc_kind' => 'ecc'], 'released_on' => now()->toDateString(), 'approval_status' => 'approved']);
    $this->actingAs($agent)->get($preview)->assertOk()->assertSee('New ECC')->assertDontSee('Start a new ECC from this file');
    expect(ImmigrationCases::previousFor($sheet, 'ecc')->is($newer))->toBeTrue();
});

test('the ECC form and checklist go back to the one-page preview of the application', function () {
    Notification::fake();
    $agent = approvalAgent();
    $sheet = approvalSheet();
    saveEcc($this, $agent, $sheet);
    $case = $sheet->fresh()->petitions->first();
    $preview = route('admin.client-sheets.edit', ['client_sheet' => $sheet->id, 'preview' => 1, 'service' => 'ecc', 'case' => $case->id]);

    foreach (['petition-form', 'petition-checklist'] as $name) {
        $this->actingAs(approvalAdmin())->get(route('admin.client-sheets.'.$name, ['clientSheet' => $sheet, 'type' => 'ecc', 'case' => $case->id]))->assertOk()
            ->assertSee('Back to the application')->assertSee(e($preview), false)->assertDontSee('Back to the client sheet');
    }
});

/** An admin's own Visa Extension row: approved on the spot. */
function approvedLedgerRow(object $test, User $admin, ImmigrationClient $sheet): void
{
    $test->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-10-21', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'duration' => '29 days']],
    ]);
    expect($sheet->fresh()->extensionAt(1)->approval_status)->toBe('approved');
}

test('an agent cannot erase an approved Visa Extension row by clearing it; an admin can', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $sheet = approvalSheet();
    approvedLedgerRow($this, $admin, $sheet);
    $blank = ['last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-11-19', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '', 'details' => '', 'estimated_cost' => '', 'amount_paid' => '', 'refund' => '']]];

    $this->actingAs(approvalAgent())->put(route('admin.client-sheets.update', $sheet), $blank)
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'row 1 is approved'));
    expect($sheet->fresh()->extensionAt(1)->exists)->toBeTrue();

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $sheet), $blank)->assertSessionHasNoErrors();
    expect($sheet->fresh()->extensionAt(1)->exists)->toBeFalse();
});

test('an agent changing the refund of an approved Visa Extension row sends it back to the admin', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $sheet = approvalSheet();
    approvedLedgerRow($this, $admin, $sheet);

    $this->actingAs(approvalAgent())->put(route('admin.client-sheets.update', $sheet), [
        'last_name' => 'Kim', 'given_name' => 'Minjun', 'visa_expiry_date' => '2026-11-19', 'acknowledgement_required' => 1, 'acknowledged' => 1, 'then' => 'stay',
        'extensions' => [1 => ['extension_date' => '2026-10-15', 'estimated_cost' => 2930, 'refund' => 500]],
    ])->assertSessionHas('success', fn (string $m) => str_contains($m, 'Sent to the admin for approval.'));

    expect($sheet->fresh()->extensionAt(1)->approval_status)->toBe('pending');
    Notification::assertSentTo($admin, ImmigrationApprovalRequestedNotification::class);
});

test('a save naming a case that is not in the folder is refused, and the approved case stays locked', function () {
    Notification::fake();
    $admin = approvalAdmin();
    $sheet = approvalSheet();
    saveEcc($this, $admin, $sheet, ['fee' => 1000]);
    $case = $sheet->fresh()->petitions->first();
    expect($case->approval_status)->toBe('approved');

    saveEcc($this, approvalAgent(), $sheet, ['fee' => 5], ['case_id' => 999999])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'not in this client'));

    expect($case->fresh()->approval_status)->toBe('approved')->and((float) $case->fresh()->fee)->toBe(1000.0);
});
