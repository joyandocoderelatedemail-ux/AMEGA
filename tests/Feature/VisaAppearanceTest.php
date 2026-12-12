<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\VisaWorksheets;
use Illuminate\Support\Facades\Notification;

/**
 * Every Non-Immigrant file answers "Embassy appearance / interview?" and "Biometrics?" (pre-filled from the country,
 * changed per client); the Submission step asks only for the dates answered Yes.
 */
beforeEach(function () {
    Notification::fake();
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    User::factory()->count(2)->create(['role' => 'admin']);
});

function appearanceFile(User $agent, array $answers = [], string $country = 'Canada'): VisaApplication
{
    test()->actingAs($agent)->post(route('visa.applications.store'), $answers + [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com', 'destination_country' => $country,
        'purpose' => 'tourist', 'processing_speed' => 'regular', 'service_fee' => 3500, 'has_inviter' => 0,
    ] + (($sheet = VisaWorksheets::resolve($country, null, 'tourist')) ? ['form_'.$sheet => ['phone' => '0917 000 0000']] : []))->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('the wizard asks both questions, pre-filled from the country', function () {
    $this->actingAs($this->agent)->get(route('visa.visit.file'))->assertOk()
        ->assertSee('data-appearance-questions', false)->assertSee('Embassy appearance / interview?')->assertSee('Biometrics?')
        ->assertSee('name="requires_biometrics"', false);

    expect(VisaApplication::appearanceDefaultFor('Australia'))->toBeFalse()
        ->and(VisaApplication::appearanceDefaultFor('New Zealand'))->toBeFalse()
        ->and(VisaApplication::biometricsDefaultFor('Australia'))->toBeFalse()
        ->and(VisaApplication::appearanceDefaultFor('USA'))->toBeTrue()->and(VisaApplication::biometricsDefaultFor('USA'))->toBeTrue()
        // Canada: biometrics at the visa centre, no embassy interview.
        ->and(VisaApplication::appearanceDefaultFor('Canada'))->toBeFalse()->and(VisaApplication::biometricsDefaultFor('Canada'))->toBeTrue();
});

test('no answer keeps the country usual; an answer is kept per client', function () {
    $usual = appearanceFile($this->agent);
    expect($usual->needsAppearance())->toBeFalse()->and($usual->needsBiometrics())->toBeTrue();

    $biometricsOnly = appearanceFile($this->agent, ['requires_appearance' => '0', 'requires_biometrics' => '1', 'client_name' => 'Ana Reyes', 'client_email' => 'ana@example.com']);
    expect($biometricsOnly->needsAppearance())->toBeFalse()->and($biometricsOnly->needsBiometrics())->toBeTrue();
});

test('Submission asks only for the dates answered Yes', function () {
    $file = appearanceFile($this->agent, ['requires_appearance' => '0', 'requires_biometrics' => '1']);
    $file->forceFill(['status' => 'lodged', 'approval_status' => 'approved', 'total_amount' => 3500, 'amount_paid' => 3500, 'visa_paid_out_at' => now(), 'playbook_progress' => ['lodged' => array_keys($file->stageTasks('lodged'))]])->save();

    $show = route('visa.applications.show', $file);
    $this->actingAs($this->agent)->get($show)->assertSee('name="biometrics_at"', false)->assertDontSee('name="appointment_at"', false)
        ->assertSee('Then record the submission, the biometrics date');

    $this->from($show)->post(route('visa.applications.stage', $file), ['lodged_at' => now()->toDateString()])->assertSessionHasErrors('biometrics_at');
    $this->post(route('visa.applications.stage', $file), ['lodged_at' => now()->toDateString(), 'biometrics_at' => now()->addWeek()->toDateString()])->assertSessionHasNoErrors();
    expect($file->fresh()->stageBlocker())->toBeNull();

    // Neither: no dates asked at all.
    $none = appearanceFile($this->agent, ['requires_appearance' => '0', 'requires_biometrics' => '0', 'client_name' => 'Ana Reyes', 'client_email' => 'ana@example.com']);
    $none->forceFill(['status' => 'lodged', 'approval_status' => 'approved', 'total_amount' => 3500, 'amount_paid' => 3500, 'visa_paid_out_at' => now(), 'lodged_at' => now(), 'playbook_progress' => ['lodged' => array_keys($none->stageTasks('lodged'))]])->save();
    expect($none->fresh()->stageBlocker())->toBeNull();
    $this->get(route('visa.applications.show', $none))->assertDontSee('name="biometrics_at"', false)->assertSee('This client needs no embassy appearance or biometrics.');
});

test('Edit changes the answers', function () {
    $file = appearanceFile($this->agent);
    $file->forceFill(['approval_status' => 'approved'])->save();
    $this->actingAs($this->agent)->get(route('visa.applications.edit', $file))->assertOk()->assertSee('Embassy appearance / interview?');

    $this->put(route('visa.applications.update', $file), [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com', 'destination_country' => 'Canada',
        'purpose' => 'tourist', 'processing_speed' => 'regular', 'service_fee' => 3500, 'has_inviter' => 0, 'requires_appearance' => '1', 'requires_biometrics' => '0',
    ])->assertSessionHasNoErrors();

    $file->refresh();
    expect($file->needsAppearance())->toBeTrue()->and($file->needsBiometrics())->toBeFalse();
});
