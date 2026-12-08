<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\VisaChecklist;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Australia's own visa flow (config/visa_flows.php, the office's Australia step-by-step guide and requirements
 * checklist, December 2026): documents before payment, the ImmiAccount tick-list, and the four checklists.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

function australiaFile($test, User $agent, string $checklist = 'australia_tourist'): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Mia Santos', 'client_email' => 'mia@example.com',
        'destination_country' => 'Australia', 'checklist_key' => $checklist, 'has_inviter' => 0,
        'processing_speed' => 'regular', 'service_fee' => 5000, 'visa_fee' => 9000,
        'form_australia_tourist' => ['phone' => '0917 000 0000'],
        'form_australia_business' => ['phone' => '0917 000 0000'],
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('an Australia file collects the documents before the payment, and AMEGA pays the visa fee', function () {
    User::factory()->create(['role' => 'admin']);
    $file = australiaFile($this, User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stages())->toBe(['pending', 'requirements', 'agreement', 'drafting', 'lodged', 'result'])
        ->and($file->stepTitles())->toBe([
            'Sub-Category Selection', 'Initial Assessment & Admin Approval', 'Document Collection & Review',
            'Payment & Service Agreement', 'ImmiAccount & Application', 'Submission, Visa Fee & Biometrics', 'Visa Result',
        ])
        ->and($file->flowRule('pays_visa_fee'))->toBeTrue()
        ->and($file->flowRule('document_statuses'))->toBeTrue()
        ->and($file->needsAppearance())->toBeFalse();
});

test('Australia has the four checklists from the office sheet', function () {
    $australia = collect(VisaChecklist::variants('Australia'));

    expect($australia->keys()->all())->toBe(['australia_tourist', 'australia_partner', 'australia_business', 'australia_visit_relative'])
        ->and($australia['australia_business']['purpose'])->toBe('business');

    $rows = fn (string $key, string $section) => collect(collect(config("visa_checklists.Australia.$key.sections"))->firstWhere('key', $section)['rows'] ?? [])->pluck('label');
    expect($rows('australia_tourist', 'sponsor')->all())->toBe([])
        ->and($rows('australia_tourist', 'applicant'))->toContain('Cover letter explaining the purpose and duration of the visit')
        ->and($rows('australia_partner', 'applicant')->implode(' '))->toContain('Proof of genuine relationship')
        ->and($rows('australia_visit_relative', 'sponsor')->implode(' '))->toContain("Relative's invitation letter");
});

test('the ImmiAccount step needs every item ticked before submission', function () {
    User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $file = australiaFile($this, $agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();

    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('ImmiAccount created')
        // The website is a button at the top of the step, once.
        ->assertSeeInOrder(['Official website for this step', 'href="https://online.immi.gov.au/lusc/login"', 'Create the ImmiAccount', 'ImmiAccount created'], false)
        ->assertDontSee('Create the ImmiAccount here:');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => ['immi_account']]);
    expect($file->fresh()->stageBlocker())->toContain('Still to tick off');

    $this->post(route('visa.applications.stage', $file), ['action' => 'tasks', 'tasks' => array_keys($file->fresh()->stageTasks())]);
    expect($file->fresh()->stageBlocker())->toBeNull();
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('lodged');
});

test('the filled draft form prints from every step after Step 1, once the admin approved the file', function () {
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $file = VisaApplication::create(['reference' => 'VSA-DF1', 'client_name' => 'Jane Tan', 'service_type' => 'visit_visa', 'destination_country' => 'Australia', 'purpose' => 'tourist',
        'status' => 'agreement', 'approval_status' => 'approved', 'created_by' => $agent->id, 'total_amount' => 1000]);
    $add = fn (string $first, ?array $answers, int $number) => $file->applicants()->create(['first_name' => $first, 'last_name' => 'Tan', 'applicant_number' => $number, 'is_primary' => $number === 1, 'form_details' => $answers]);
    $jane = $add('Jane', ['significant_dates' => 'Wedding on 12 March'], 1);
    $ben = $add('Ben', null, 2);
    $show = fn () => $this->actingAs($agent)->get(route('visa.applications.show', $file->fresh()))->assertOk();
    $url = fn ($applicant) => 'href="'.route('visa.worksheets.print', [$file, $applicant]).'"';

    foreach (['agreement', 'requirements', 'drafting', 'lodged', 'result', 'released'] as $status) {
        $file->update(['status' => $status]);
        // Only what is filled in: not the applicant with no answers yet.
        $page = $show()->assertSee('Print filled draft form')->assertSee($url($jane), false);
        // (A released file also lists its applicants, each with their own print link.)
        if ($status !== 'released') {
            $page->assertDontSee($url($ben), false);
        }
    }
    $this->get(route('visa.worksheets.print', [$file, $jane]))->assertOk()->assertSee('Wedding on 12 March');

    // Several people: a menu with each one's form.
    $ben->update(['form_details' => ['significant_dates' => 'None']]);
    $show()->assertSee('Print filled draft forms (2)')->assertSee($url($jane), false)->assertSee($url($ben), false);

    // Held by the admin, or a destination with no draft form: no button.
    $file->update(['status' => 'agreement', 'approval_status' => 'pending']);
    $show()->assertDontSee('Print filled draft form');
    $file->update(['approval_status' => 'approved', 'destination_country' => 'Japan']);
    $show()->assertDontSee('Print filled draft form');
});
