<?php

use App\Models\User;
use App\Models\VisaApplication;
use Database\Seeders\VisaPricingSeeder;

/** Every Non-Immigrant file records whether the visa is New or Renew (Step 1), shown on the file page. */
test('a new file saves New or Renew, and the file page shows it', function () {
    $this->seed(VisaPricingSeeder::class);
    $officer = User::factory()->create(['role' => 'visa_assistance']);

    $this->actingAs($officer)->post('/visa-assistance/applications', [
        'service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'China', 'checklist_key' => 'china_tourist_reapply',
        'entry_type' => 'single', 'application_kind' => 'renew', 'has_inviter' => '0', 'service_fee' => 5000, 'form_china' => ['phone' => '09171234567'],
    ])->assertSessionHasNoErrors();

    $file = VisaApplication::withoutGlobalScopes()->latest('id')->first();
    expect($file->application_kind)->toBe('renew');

    $this->actingAs($officer)->get(route('visa.applications.show', $file))->assertOk()->assertSee('New or Renew')->assertSee('Renew');
});

test('only New or Renew is accepted', function () {
    $this->seed(VisaPricingSeeder::class);
    $officer = User::factory()->create(['role' => 'visa_assistance']);

    $this->actingAs($officer)->post('/visa-assistance/applications', [
        'service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'Japan', 'application_kind' => 'extend',
    ])->assertSessionHasErrors('application_kind');
});

test('the wizard asks New or Renew at Step 1', function () {
    $officer = User::factory()->create(['role' => 'visa_assistance']);

    $this->actingAs($officer)->get(route('visa.visit.file'))->assertOk()
        ->assertSee('New or Renew? *', false)->assertSee('name="application_kind" value="renew"', false);
});
