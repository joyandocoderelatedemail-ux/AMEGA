<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\VisaWorksheets;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Pressing Send to Admin twice while the first press is still saving opened two files with two references. Each form
 * now carries a one-time submission token: the same token opens one file only.
 */
beforeEach(function () {
    Notification::fake();
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    User::factory()->count(2)->create(['role' => 'admin']);
    $this->file = [
        'service_type' => 'visit_visa', 'client_name' => 'Janis Bungque', 'client_email' => 'janis@example.com',
        'destination_country' => 'Japan', 'has_inviter' => 0, 'purpose' => 'tourist', 'processing_speed' => 'regular', 'service_fee' => 15000,
    ] + (($sheet = VisaWorksheets::resolve('Japan', null, 'tourist')) ? ['form_'.$sheet => ['phone' => '0917 000 0000']] : []);
});

test('sending the same form twice opens one file, and the second press goes to it', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), $this->file + ['submission_token' => 'tok-1'])->assertSessionHasNoErrors();
    $first = VisaApplication::sole();

    $this->post(route('visa.applications.store'), $this->file + ['submission_token' => 'tok-1'])
        ->assertRedirect(route('visa.applications.show', $first))->assertSessionHas('success', 'This file was already sent, so it was not saved twice.');

    expect(VisaApplication::count())->toBe(1);
});

test('a press while the first is still saving opens nothing', function () {
    Cache::add('visa-store:'.$this->agent->id.':tok-2', 'sending', now()->addHour());

    $this->actingAs($this->agent)->post(route('visa.applications.store'), $this->file + ['submission_token' => 'tok-2'])
        ->assertRedirect(route('visa.services', 'visit_visa'))->assertSessionHas('success', fn (string $m) => str_contains($m, 'already being sent'));
    expect(VisaApplication::count())->toBe(0);
});

test('a form refused for a missing field can be corrected and sent with the same token', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), ['client_name' => ''] + $this->file + ['submission_token' => 'tok-3'])
        ->assertSessionHasErrors('client_name');
    expect(VisaApplication::count())->toBe(0);

    $this->post(route('visa.applications.store'), $this->file + ['submission_token' => 'tok-3'])->assertSessionHasNoErrors();
    expect(VisaApplication::count())->toBe(1);
});

test('two different forms still open two files, and a form without a token still works', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), $this->file + ['submission_token' => 'a']);
    $this->post(route('visa.applications.store'), $this->file + ['submission_token' => 'b']);
    $this->post(route('visa.applications.store'), $this->file);

    expect(VisaApplication::count())->toBe(3);
});

test('the tokens are per agent: another agent\'s same token is not refused', function () {
    $this->actingAs($this->agent)->post(route('visa.applications.store'), $this->file + ['submission_token' => 'same']);
    $other = User::factory()->create(['role' => 'visa_assistance']);
    $this->actingAs($other)->post(route('visa.applications.store'), $this->file + ['submission_token' => 'same']);

    expect(VisaApplication::withoutGlobalScopes()->count())->toBe(2);
});

test('the wizards carry a token and lock their button once pressed', function () {
    $this->actingAs($this->agent);
    foreach (['visit_visa', 'e_visa'] as $service) {
        $this->get(route('visa.visit.file', ['service' => $service]))->assertOk()
            ->assertSee('name="submission_token"', false)->assertSee('sending: false', false)->assertSee('data-send', false);
    }
});
