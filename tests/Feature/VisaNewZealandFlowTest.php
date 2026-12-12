<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\VisaChecklist;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * New Zealand's own visa flow (config/visa_flows.php, the office's New Zealand workflow and checklist): its steps, the
 * five checklists by visa type and who pays, the Application Preparation tick-list, and the visa fee AMEGA pays out.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

function nzFile($test, User $agent, string $checklist = 'nz_visit_relatives'): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Mia Santos', 'client_email' => 'mia@example.com',
        'destination_country' => 'New Zealand', 'checklist_key' => $checklist, 'has_inviter' => 1,
        'processing_speed' => 'regular', 'service_fee' => 6400, 'visa_fee' => 3600,
        // New Zealand's draft application form is filled in before the file goes to the admin.
        'form_new_zealand' => ['phone' => '0917 000 0000'],
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('a New Zealand file walks the New Zealand steps, with AMEGA paying the visa fee and no embassy appearance', function () {
    User::factory()->create(['role' => 'admin']);
    $file = nzFile($this, User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stages())->toBe(['pending', 'agreement', 'requirements', 'drafting', 'lodged', 'result'])
        ->and($file->stepTitles())->toBe([
            'Initial Assessment', 'Visa Type Selection & Admin Approval', 'Payment & Service Agreement',
            'Document Collection & Status Monitoring', 'Application Preparation', 'Final Submission & Visa Fee Payment', 'Results',
        ])
        ->and($file->flowRule('pays_visa_fee'))->toBeTrue()
        ->and($file->flowRule('document_statuses'))->toBeTrue()
        ->and($file->needsAppearance())->toBeFalse();
});

test('New Zealand has the five checklists from the office sheet, with the sponsor or inviter documents of each', function () {
    $nz = collect(VisaChecklist::variants('New Zealand'));

    expect($nz->keys()->all())->toBe(['nz_tourist', 'nz_tourist_sponsored', 'nz_visit_relatives', 'nz_visit_relatives_sponsored', 'nz_business'])
        ->and($nz['nz_business']['purpose'])->toBe('business')
        ->and($nz['nz_visit_relatives']['purpose'])->toBe('family');

    $sponsorRows = fn (string $key) => collect(config("visa_checklists.New Zealand.$key.sections"))->firstWhere('key', 'sponsor')['rows'];
    expect(collect($sponsorRows('nz_tourist'))->pluck('label')->all())->toBe([])
        ->and(collect($sponsorRows('nz_visit_relatives_sponsored'))->pluck('label'))->toContain('Invitation and sponsorship letter', 'Proof of income / financial capacity')
        ->and(collect($sponsorRows('nz_business'))->pluck('label')->all())->toBe(['Business registration', 'Passport or ID copy of company representative', 'Bank statements for the past 6 months']);
});

test('Application Preparation shows its tick-list, and the file moves on only once every item is ticked', function () {
    User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $file = nzFile($this, $agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();

    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('To do at this step')->assertSee('Client group chat created')->assertSee('RealMe')
        ->assertSee('https://www.realme.govt.nz/');

    // Half done: it stays.
    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => ['details_complete', 'portal_account', 'not_a_task']])
        ->assertSessionHas('success', 'Saved: 2 of 6 ticked.');
    expect($file->fresh()->tickedTasks())->toBe(['details_complete', 'portal_account'])
        ->and($file->fresh()->stageBlocker())->toContain('Still to tick off')->toContain('Client group chat created');
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('error');

    // Everything ticked: it moves on to Final Submission & Visa Fee Payment.
    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => array_keys($file->fresh()->stageTasks())])
        ->assertSessionHas('success', 'Every item is ticked: the file can move on.');
    expect($file->fresh()->stageBlocker())->toBeNull();
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('lodged');
});

test('other destinations keep no tick-list, so their steps are not blocked by one', function () {
    $file = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'United Kingdom', 'status' => 'drafting']);

    expect($file->stageTasks())->toBe([])->and($file->untickedTasks())->toBe([]);
});
