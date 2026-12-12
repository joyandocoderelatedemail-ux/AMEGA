<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Japan and Korea go through a partner accredited agency (config/visa_liaison.php): Step 0 explains it, Submission
 * records the hand-over (agency, date, visa fee and receipt) before the submission, Results the passport's return.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    User::factory()->count(2)->create(['role' => 'admin']);
});

function liaisonFile(User $agent, string $country = 'Japan'): VisaApplication
{
    $file = VisaApplication::withoutGlobalScopes()->forceCreate([
        'reference' => 'VSA-LIA-'.random_int(1000, 9999), 'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'destination_country' => $country,
        'purpose' => 'tourist', 'status' => 'lodged', 'currency' => 'PHP', 'service_fee' => 3500, 'visa_fee' => 1150, 'total_amount' => 4650, 'amount_paid' => 4650,
        'approval_status' => 'approved', 'created_by' => $agent->id, 'processing_speed' => 'regular', 'requires_appearance' => false,
    ]);
    $file->applicants()->create(['applicant_number' => 1, 'first_name' => 'Rosa', 'last_name' => 'Diaz', 'is_primary' => true]);

    return $file;
}

test('Step 0 explains the liaison process for Japan and Korea', function () {
    $this->actingAs($this->agent)->get(route('visa.visit.file'))->assertOk()
        ->assertSee('Japan and Korea: filed through a liaison agency')->assertSee('Japan Visa Application Centre (JVAC, VFS Global)')
        ->assertSee('Korea Visa Application Center (KVAC, Taguig)');
});

test('Submission waits for the hand-over to the liaison agency, with its receipt', function () {
    $file = liaisonFile($this->agent);
    expect($file->liaison())->not->toBeNull()
        ->and($file->fresh()->stageBlocker())->toContain('Record the hand-over to the liaison agency');

    $show = route('visa.applications.show', $file);
    $this->actingAs($this->agent)->get($show)->assertSee('Filed through a liaison agency')->assertSee('Record hand-over')
        ->assertSee('Once the hand-over is recorded, the file moves on to Awaiting Results.')
        // The hand-over is the submission: no submission form, no Japan Submission ticks.
        ->assertDontSee('name="lodged_at"', false)->assertDontSee('Application monitored');
    expect($file->fresh()->status_label)->toBe('Hand-over to Liaison Agency')
        ->and($file->fresh()->stepTitles())->toContain('Hand-over to Liaison Agency')->toContain('Awaiting Results');

    $this->from($show)->post(route('visa.applications.liaison', $file), ['action' => 'handover', 'liaison_handed_at' => now()->toDateString(), 'liaison_fee_amount' => 1150])
        ->assertSessionHasErrors(['liaison_agency', 'receipt']);

    $this->post(route('visa.applications.liaison', $file), [
        'action' => 'handover', 'liaison_agency' => 'Partner Travel Corp', 'liaison_handed_at' => now()->toDateString(),
        'liaison_fee_amount' => 1150, 'liaison_reference' => 'PTC-889', 'receipt' => UploadedFile::fake()->create('ptc.pdf', 40, 'application/pdf'),
    ])->assertSessionHas('success');

    $file->refresh();
    expect($file->liaison_agency)->toBe('Partner Travel Corp')->and((float) $file->liaison_fee_amount)->toBe(1150.0)
        ->and($file->documents()->where('remarks', 'Liaison agency receipt')->count())->toBe(1)
        ->and($file->stageBlocker())->toBeNull()
        ->and($file->lodged_at->toDateString())->toBe(now()->toDateString())->and($file->embassy_reference)->toBe('PTC-889');
    $this->get($show)->assertSee('Handed to')->assertSee('Partner Travel Corp')->assertSee('PTC-889')->assertSee('ptc.pdf');

    // Next is Awaiting Results.
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('result')->and($file->fresh()->status_label)->toBe('Awaiting Results');
});

test('Step 4 asks for the agency and date instead of the official website, and prints the acknowledgment it signs', function (string $country) {
    $file = liaisonFile($this->agent, $country);
    $file->forceFill(['status' => 'drafting', 'checklist_key' => strtolower($country) === 'korea' ? 'korea_tourist' : null,
        'playbook_progress' => ['drafting' => array_keys($file->stageTasks('drafting'))]])->save();
    $applicant = $file->applicants()->first();
    $document = fn (array $data) => $file->documents()->create($data + ['visa_applicant_id' => $applicant->id, 'file_path' => 'x', 'original_name' => 'x.pdf', 'status' => 'uploaded']);
    $document(['document_type' => 'passport_scan']);
    $document(['document_type' => 'other', 'remarks' => 'Bank statement']);
    $document(['document_type' => 'other', 'remarks' => 'Bank statement']);
    $document(['document_type' => 'signed_agreement']);
    $show = route('visa.applications.show', $file);
    $print = route('visa.applications.liaison-acknowledgement', $file);

    expect($file->fresh()->stageBlocker())->toBe('Enter the liaison agency and the date the documents are given to it.');
    $this->actingAs($this->agent)->get($show)->assertOk()->assertSee('Documents for the liaison agency')
        ->assertDontSee('Details encoded on official website')->assertDontSee('name="portal_reference"', false)->assertDontSee($print);

    $save = route('visa.applications.liaison', $file);
    $this->post($save, ['action' => 'prepare'])->assertSessionHasErrors(['liaison_agency', 'liaison_planned_at']);
    $this->post($save, ['action' => 'prepare', 'liaison_agency' => 'Partner Travel Corp', 'liaison_planned_at' => now()->addDays(2)->toDateString()])->assertSessionHasNoErrors();

    $file->refresh();
    expect($file->stageBlocker())->toBeNull()->and($file->liaison_handed_at)->toBeNull();
    $this->get($show)->assertOk()->assertSee($print);
    $this->get($print)->assertOk()->assertSee('ACKNOWLEDGMENT OF DOCUMENTS AND FEES')->assertSee('Partner Travel Corp')->assertSee(now()->addDays(2)->format('F j, Y'))
        ->assertSee('Bank statement')->assertSee('2 files')->assertSee('PHP 1,150.00')->assertDontSee('Signed agreement');

    // Step 5 starts from them.
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    $this->get($show)->assertOk()->assertSee('value="Partner Travel Corp"', false)->assertSee($print)->assertSee('Signed acknowledgment or receipt');
})->with(['Japan', 'Korea']);

test('the acknowledgment names no visa fee when the client pays it, and other countries keep the official website', function () {
    $japan = liaisonFile($this->agent);
    $japan->forceFill(['visa_payer' => 'client', 'visa_fee' => 0])->save();
    $this->actingAs($this->agent)->get(route('visa.applications.liaison-acknowledgement', $japan))->assertOk()->assertSee('the client pays it directly');

    $canada = liaisonFile($this->agent, 'Canada');
    $canada->forceFill(['status' => 'drafting'])->save();
    $this->get(route('visa.applications.show', $canada))->assertOk()->assertSee('Details encoded on official website')->assertDontSee('Documents for the liaison agency');
    $this->get(route('visa.applications.liaison-acknowledgement', $canada))->assertSessionHas('error');
});

test('the result waits for the passport to come back from the agency', function () {
    $file = liaisonFile($this->agent, 'Korea');
    $file->forceFill(['status' => 'result', 'result' => 'approved', 'result_at' => now(), 'liaison_agency' => 'Partner Travel Corp', 'liaison_handed_at' => now()->subDays(5),
        // Korea's own Awaiting Results ticks (config/visa_playbooks.php), done.
        'playbook_progress' => ['result' => array_keys($file->stageTasks('result'))]])->save();

    expect($file->fresh()->stageBlocker())->toBe('Enter the date the liaison agency returned the passport.');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertSee('Passport back from the liaison agency');

    $this->post(route('visa.applications.liaison', $file), ['action' => 'returned', 'liaison_returned_at' => now()->subDays(6)->toDateString()])
        ->assertSessionHasErrors('liaison_returned_at');
    $this->post(route('visa.applications.liaison', $file), ['action' => 'returned', 'liaison_returned_at' => now()->toDateString()])->assertSessionHas('success');

    expect($file->fresh()->stageBlocker())->toBeNull();
});

test('other countries have no liaison step', function () {
    $file = liaisonFile($this->agent, 'Canada');
    expect($file->liaison())->toBeNull();
    $this->actingAs($this->agent)->post(route('visa.applications.liaison', $file), ['action' => 'handover'])->assertSessionHas('error');
});
