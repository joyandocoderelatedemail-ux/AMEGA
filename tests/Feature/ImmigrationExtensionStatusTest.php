<?php

use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationStatusChange;
use App\Models\User;
use App\Support\ImmigrationCases;

function extensionStatusClient(): ImmigrationClient
{
    return ImmigrationClient::create(['last_name' => 'Bungque', 'given_name' => 'Janis', 'passport_number' => 'P342342423', 'nationality' => 'Korean']);
}

function paidExtension(ImmigrationClient $client, array $attributes = []): ImmigrationClientExtension
{
    return ImmigrationClientExtension::factory()->for($client, 'client')->create($attributes + [
        'sequence' => 1, 'estimated_cost' => 3800, 'amount_paid' => 3800, 'approval_status' => 'approved',
    ]);
}

test('a Visa Extension row is a file with a reference and starts in preparation', function () {
    $extension = paidExtension(extensionStatusClient());
    $row = ImmigrationCases::row($extension, $extension->client);

    expect($row['kind'])->toBe('extension')
        ->and($row['reference'])->toStartWith('VE-')
        ->and($row['progress_label'])->toBe('On-going Preparation')
        ->and($row['label'])->toBe('Visa Extension')
        ->and(ImmigrationCases::find('extension', $extension->id)?->is($extension))->toBeTrue();
});

test('the Visa Extension page has the status dropdown for the latest extension', function () {
    $client = extensionStatusClient();
    paidExtension($client);
    $latest = paidExtension($client, ['sequence' => 2]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('admin.client-sheets.edit', ['client_sheet' => $client->id, 'service' => 'visa_extension']))
        ->assertOk()
        ->assertSee(route('admin.immigration.cases.status', ['extension', $latest->id]), false)
        ->assertSeeInOrder(['On-going Preparation', 'For Validation', 'Approved', 'Released', 'Denied', 'Withdrawn by Client', 'Deferred by Applicant']);
});

test('a Visa Extension status is saved with its remark in the history', function () {
    $extension = paidExtension(extensionStatusClient());

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post(route('admin.immigration.cases.status', ['extension', $extension->id]), ['status' => 'submitted', 'remark' => 'Filed at the BI'])
        ->assertSessionHas('success');

    $extension->refresh();
    expect($extension->workflow_status)->toBe('submitted')
        ->and($extension->filed_on)->not->toBeNull()
        ->and(ImmigrationStatusChange::forCase('extension', $extension->id)->first()?->remark)->toBe('Filed at the BI');
});

test('releasing a Visa Extension locks its status until an approver reopens it', function () {
    $extension = paidExtension(extensionStatusClient());
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('admin.immigration.cases.status', ['extension', $extension->id]), [
        'status' => 'released', 'released_on' => now()->toDateString(), 'remark' => 'Passport picked up',
    ])->assertSessionHas('success');
    expect($extension->fresh()->released_on)->not->toBeNull();

    $this->actingAs($admin)->post(route('admin.immigration.cases.status', ['extension', $extension->id]), ['status' => 'denied', 'remark' => 'Too late'])
        ->assertSessionHas('error');

    $this->actingAs($admin)->post(route('admin.immigration.cases.reopen', ['extension', $extension->id]))->assertSessionHas('success');
    expect($extension->fresh()->released_on)->toBeNull();
});

test('an unpaid Visa Extension cannot be marked Submitted', function () {
    $extension = paidExtension(extensionStatusClient(), ['amount_paid' => 0]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post(route('admin.immigration.cases.status', ['extension', $extension->id]), ['status' => 'submitted', 'remark' => 'Filed'])
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'cashier'));

    expect($extension->fresh()->workflow_status)->toBeNull();
});

test('the Visa Extension list shows each client\'s extension status', function () {
    $client = extensionStatusClient();
    paidExtension($client, ['workflow_status' => 'for_validation']);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('admin.client-sheets.applications', ['service' => 'visa_extension']))
        ->assertOk()
        ->assertSee('For Validation');
});

/** The folder save with one ledger row as given. */
function ledgerSave(ImmigrationClient $client, int $sequence, array $row): array
{
    return [
        'service' => 'visa_extension',
        'last_name' => $client->last_name,
        'given_name' => $client->given_name,
        'passport_number' => $client->passport_number,
        'nationality' => $client->nationality,
        'extensions' => [$sequence => $row + ['duration' => '']],
    ];
}

test('a released extension row is locked: changing it is refused, saving it unchanged is not', function () {
    $client = extensionStatusClient();
    $extension = paidExtension($client, [
        'extension_date' => '2026-11-01', 'details' => 'Visa waiver, 29 days', 'refund' => null, 'released_on' => '2026-11-20',
    ]);
    $admin = User::factory()->create(['role' => 'admin']);
    $unchanged = ['extension_date' => '2026-11-01', 'details' => 'Visa waiver, 29 days', 'estimated_cost' => '3800.00', 'refund' => ''];

    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $client->id, 'service' => 'visa_extension']))
        ->assertOk()->assertSee('name="extensions[1][details]"', false)->assertSee('readonly', false);

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $client), ledgerSave($client, 1, ['details' => 'Changed after release'] + $unchanged))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'released and locked'));
    expect($extension->fresh()->details)->toBe('Visa waiver, 29 days');

    $this->actingAs($admin)->put(route('admin.client-sheets.update', $client), ledgerSave($client, 1, $unchanged))
        ->assertSessionMissing('error');
    expect($extension->fresh()->released_on)->not->toBeNull();
});

test('the Cases list shows each client\'s latest Visa Extension with its status, and finds it by reference', function () {
    $client = extensionStatusClient();
    $older = paidExtension($client);
    $latest = paidExtension($client, ['sequence' => 2, 'workflow_status' => 'for_submission']);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.immigration.cases'))->assertOk()
        ->assertSee($latest->reference())
        ->assertDontSee($older->reference())
        ->assertSee(route('admin.immigration.cases.status', ['extension', $latest->id]), false);

    $this->actingAs($admin)->get(route('admin.immigration.cases', ['status' => 'for_submission']))->assertOk()->assertSee($latest->reference());
    $this->actingAs($admin)->get(route('admin.immigration.cases', ['q' => $latest->reference()]))->assertOk()->assertSee($latest->reference());
});
