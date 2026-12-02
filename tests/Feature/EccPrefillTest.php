<?php

use App\Models\ImmigrationClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a new ECC fills its details from the client\'s file, and a saved one keeps what was saved', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $profile = User::factory()->create(['role' => 'client', 'gender' => 'female', 'spouse_name' => 'Kim, Jisoo']);
    $folder = ImmigrationClient::create(['user_id' => $profile->id, 'last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M123456', 'visa_expiry_date' => '2027-01-29']);
    $folder->extensions()->create(['sequence' => 1, 'extension_date' => '2026-12-01', 'estimated_cost' => 2930]);

    $html = $this->actingAs($admin)->get(route('admin.client-sheets.edit', ['client_sheet' => $folder, 'service' => 'ecc']))->assertOk()
        ->assertSee("Filled in from the client's file", false)->getContent();

    expect($html)->toContain('name="petition[details][last_day_of_stay]" value="2027-01-29"')
        ->toContain('name="petition[details][present_status]" value="9(A) Temporary Visitor"')
        ->toContain('name="petition[details][spouse_name]" value="Kim, Jisoo"')
        ->toMatch('/name="petition\[details\]\[sex\]" value="F"[^>]*checked/');
});
