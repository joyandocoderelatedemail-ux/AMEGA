<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\VisaChecklist;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Canada's own visa flow (config/visa_flows.php, the office's Canada process and checklist, November 2026): its
 * steps, the five checklists, the IRCC tick-lists and the visa fee AMEGA pays out.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

function canadaFile($test, User $agent, string $checklist = 'canada_visit_relatives'): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Mia Santos', 'client_email' => 'mia@example.com',
        'destination_country' => 'Canada', 'checklist_key' => $checklist, 'has_inviter' => 1,
        'processing_speed' => 'regular', 'service_fee' => 6500, 'visa_fee' => 8500,
        'form_canada' => ['phone' => '0917 000 0000'],
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('a Canada file walks the Canada steps, with AMEGA paying the visa fee', function () {
    User::factory()->create(['role' => 'admin']);
    $file = canadaFile($this, User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stages())->toBe(['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'])
        ->and($file->stepTitles())->toBe([
            'Initial Assessment', 'Visa Category Selection & Admin Approval', 'Payment & Service Agreement',
            'Document Collection & Submission Monitoring', 'Account Creation & Application Preparation',
            'Government Fee Payment, Submission & Biometrics', 'Application Monitoring & Final Result',
        ])
        ->and($file->flowRule('pays_visa_fee'))->toBeTrue()
        ->and($file->flowRule('document_statuses'))->toBeTrue()
        ->and($file->needsAppearance())->toBeFalse();
});

test('Canada has the five checklists from the office sheet', function () {
    $canada = collect(VisaChecklist::variants('Canada'));

    expect($canada->keys()->all())->toBe(['canada_tourist', 'canada_tourist_sponsored', 'canada_visit_relatives', 'canada_visit_relatives_sponsored', 'canada_business'])
        ->and($canada['canada_business']['purpose'])->toBe('business')
        ->and($canada['canada_visit_relatives']['purpose'])->toBe('family');

    $rows = fn (string $key, string $section) => collect(collect(config("visa_checklists.Canada.$key.sections"))->firstWhere('key', $section)['rows'] ?? [])->pluck('label');
    expect($rows('canada_tourist', 'sponsor')->all())->toBe([])
        ->and($rows('canada_tourist', 'applicant'))->toContain('Updated bank certificate', 'Proposed travel itinerary and accommodation details')
        ->and($rows('canada_tourist_sponsored', 'sponsor'))->toContain('Sponsorship letter', 'Latest Notice of Assessment (NOA), if available')
        ->and($rows('canada_visit_relatives', 'sponsor'))->toContain("Inviter's contact details")
        ->and($rows('canada_visit_relatives_sponsored', 'sponsor'))->toContain('Invitation and sponsorship letter', 'Proof of financial capacity')
        ->and($rows('canada_business', 'sponsor'))->toContain('Philippine employer: company sponsorship letter', 'Canadian company: official business invitation letter')
        ->and($rows('canada_tourist', 'minor'))->toContain("Parents' valid identification");
});

test('Application Preparation needs every IRCC item ticked before the file moves on', function () {
    User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $file = canadaFile($this, $agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();

    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('To do at this step')->assertSee('Official IRCC online account created')
        ->assertSee('https://portal-portail.apps.cic.gc.ca/');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => ['ircc_account']]);
    expect($file->fresh()->stageBlocker())->toContain('Still to tick off');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => array_keys($file->fresh()->stageTasks())]);
    expect($file->fresh()->stageBlocker())->toBeNull();
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('lodged')
        ->and(array_keys($file->fresh()->stageTasks()))->toBe(['biometrics_checked', 'additional_requirements']);
});
