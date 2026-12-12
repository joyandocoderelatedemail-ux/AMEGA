<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\VisaChecklist;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Japan's own visa flow (config/visa_flows.php, the office's Japan process flow and requirements flow, December 2026):
 * its steps, the five requirement tracks and the tick-lists from form preparation to passport release.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

function japanFile($test, User $agent, string $checklist = 'japan_tourist'): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Mia Santos', 'client_email' => 'mia@example.com',
        'destination_country' => 'Japan', 'checklist_key' => $checklist, 'has_inviter' => 0,
        'processing_speed' => 'regular', 'service_fee' => 3500,
        'form_japan' => ['phone' => '0917 000 0000'],
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('a Japan file walks the Japan steps, with no appearance and no visa fee paid by AMEGA', function () {
    User::factory()->create(['role' => 'admin']);
    $file = japanFile($this, User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stepTitles())->toBe([
        'Initial Assessment', 'Sub-Category Selection & Admin Approval', 'Payment & Service Agreement',
        // Filed through a liaison agency (config/visa_liaison.php): the hand-over, then the results awaited.
        'Receiving & Review of Documents', 'Form Preparation & Final Quality Check', 'Hand-over to Liaison Agency',
        'Awaiting Results',
    ])
        ->and($file->flowRule('pays_visa_fee'))->toBeNull()
        ->and($file->needsAppearance())->toBeFalse();
});

test('Japan has the requirement tracks from the office sheet, each on the core baseline documents', function () {
    $japan = collect(VisaChecklist::variants('Japan'));

    expect($japan->keys()->all())->toBe(['japan_tourist', 'japan_sponsor_ph', 'japan_sponsor_japan', 'japan_visit_relative', 'japan_sofa']);

    $rows = fn (string $key, string $section) => collect(collect(config("visa_checklists.Japan.$key.sections"))->firstWhere('key', $section)['rows'] ?? [])->pluck('label');
    foreach ($japan->keys() as $key) {
        expect($rows($key, 'applicant'))->toContain('Schedule of stay (Japan travel itinerary)', 'PSA birth certificate and PSA authorization letter');
    }
    expect($rows('japan_tourist', 'sponsor')->all())->toBe([])
        ->and($rows('japan_sponsor_ph', 'sponsor'))->toContain('Letter of Guarantee')
        ->and($rows('japan_visit_relative', 'applicant'))->toContain('Complete chain of PSA birth and marriage certificates')
        ->and($rows('japan_sofa', 'sponsor'))->toContain('Statement of Service / Certificate of Employment');
});

test('form preparation needs every item ticked before the file moves on to submission', function () {
    User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $file = japanFile($this, $agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();

    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('To do at this step')->assertSee('MOFA Travel Itinerary prepared');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => ['form_drafted']]);
    expect($file->fresh()->stageBlocker())->toContain('Still to tick off');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => array_keys($file->fresh()->stageTasks())]);
    // Then who gets the papers, and when: the liaison agency files it.
    expect($file->fresh()->stageBlocker())->toContain('Enter the liaison agency');
    $this->post(route('visa.applications.liaison', $file), ['action' => 'prepare', 'liaison_agency' => 'Partner Travel Corp', 'liaison_planned_at' => now()->toDateString()]);
    expect($file->fresh()->stageBlocker())->toBeNull();
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('lodged');
});
