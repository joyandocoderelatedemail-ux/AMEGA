<?php

use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientDocument;
use App\Models\ImmigrationPetition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ackFolder(): ImmigrationClient
{
    return ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456', 'visa_expiry_date' => '2027-01-29']);
}

test('every Immigration service\'s requirements step has the Print acknowledgment button', function (string $service) {
    $admin = User::factory()->create(['role' => 'admin']);
    $folder = ackFolder();

    $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $folder, 'service' => $service]))->assertOk()
        ->assertSee('Print acknowledgment')->assertSee('data-service="'.$service.'"', false);
})->with(['visa_extension', 'ecc', 'permanent_13a_series', 're_stamping_amendment', '13a_spouse', '13a_permanent', 'dual_citizenship', 'visa_downgrading', 'visa_overstaying']);

test('the acknowledgement lists what is ticked on screen, for the client to sign', function () {
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Ana Staff']);
    $folder = ackFolder();
    $ecc = ImmigrationPetition::CHECKLISTS['ecc'];

    $this->actingAs($admin)->get(route('admin.client-sheets.acknowledgement', [
        'clientSheet' => $folder->id, 'service' => 'ecc', 'screen' => 1, 'items' => ['photos', 'passport_copy', 'not_an_item'],
    ]))->assertOk()
        ->assertSee('ACKNOWLEDGMENT OF DOCUMENTS')->assertSee('Minjun Kim')->assertSee('M123456')->assertSee('ECC')
        ->assertSee($ecc['photos'])->assertSee($ecc['passport_copy'])
        ->assertDontSee($ecc['departure_ticket'])->assertDontSee('not_an_item')
        ->assertSee('Received by (AMEGA staff)')->assertSee('Ana Staff')
        ->assertSee('images/letterhead/amega-a4.jpg', false);
});

test('a sheet not saved yet prints with the name typed on screen', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.client-sheets.acknowledgement', [
        'service' => 'visa_downgrading', 'screen' => 1, 'items' => ['letter_request'], 'name' => 'Ana Cruz',
    ]))->assertOk()->assertSee('Ana Cruz')->assertSee(ImmigrationPetition::CHECKLISTS['downgrade']['letter_request']);
});

test('a Visa Extension lists the folder documents on file, and an unknown service is a 404', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $folder = ackFolder();
    $folder->documents()->create(['document_type' => 'acr_icard', 'date_paid' => '2026-11-20']);

    $this->actingAs($admin)->get(route('admin.client-sheets.acknowledgement', ['clientSheet' => $folder->id, 'service' => 'visa_extension']))
        ->assertOk()->assertSee(ImmigrationClientDocument::TYPES['acr_icard'])->assertDontSee(ImmigrationClientDocument::TYPES['crtv']);

    $this->actingAs($admin)->get(route('admin.client-sheets.acknowledgement', ['service' => 'nope']))->assertNotFound();
});
