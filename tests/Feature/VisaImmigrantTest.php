<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaPricingTier;
use App\Support\DocumentStorage;
use App\Support\ImmigrantForms;
use App\Support\ImmigrantPrices;
use App\Support\VisaWorksheets;
use Database\Seeders\VisaPricingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * The Immigrant service, from the office's guides in Drive > IMMIGRANT VISA: seven visa types (config/immigrant_visas.php)
 * on the same stages, the fee first, the checklist that holds the file, and full payment before the interview stage.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
    $this->seed(VisaPricingSeeder::class);
    $this->agent = User::factory()->create(['role' => 'visa_assistance', 'name' => 'Vera Visa']);
    $this->admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'admin']);   // a second approver, so nobody self-approves
    $this->cashier = User::factory()->create(['role' => 'cashier']);
});

/** A file opened through the wizard's own form. */
function openImmigrant(object $test, string $type = 'us_spouse', array $extra = []): VisaApplication
{
    $test->actingAs($test->agent)->post(route('visa.applications.store'), $extra + [
        'service_type' => 'immigrant', 'purpose' => $type, 'client_name' => 'Maria Santos', 'client_email' => 'maria@example.com', 'us_citizen_parent' => 'John Smith', 'applicant_type' => 'individual',
    ])->assertSessionHasNoErrors();

    return VisaApplication::withoutGlobalScopes()->latest('id')->firstOrFail();
}

/** The file put on a stage with everything before it done. */
function immigrantAt(object $test, string $status, string $type = 'us_spouse', array $extra = []): VisaApplication
{
    $file = openImmigrant($test, $type);
    $file->forceFill($extra + ['status' => $status, 'approval_status' => 'approved', 'agreement_signed_at' => now(), 'acknowledgement_signed_at' => now(), 'amount_paid' => $file->total_amount])->save();

    return $file->fresh();
}

test('the office\'s seven visa types are there, each with its phases, checklist and price', function () {
    $visas = config('immigrant_visas');
    expect(collect($visas)->map(fn ($visa) => $visa['country'])->all())->toBe([
        'us_spouse' => 'USA', 'us_fiance' => 'USA', 'us_family' => 'USA', 'us_widow' => 'USA', 'uk_settlement' => 'United Kingdom', 'au_partner' => 'Australia', 'au_citizenship' => 'Australia',
    ]);

    foreach ($visas as $key => $visa) {
        $records = collect($visa['records'])->flatMap(fn ($fields) => array_keys($fields))->unique()->all();
        expect($visa['steps'])->toHaveCount(4, $key)
            ->and(array_keys($visa['tasks']))->toBe(['agreement', 'drafting', 'lodged', 'appointment', 'result'], $key)
            ->and(array_keys($visa['documents']))->toBe(['applicant', 'petitioner', 'both'], $key)
            ->and(array_diff($records, ['lodged_at', 'portal_reference', 'embassy_reference', 'biometrics_at', 'appointment_at']))->toBe([], $key);
        // The office's prices: PHP 90,000 for the US (a dependent 45,000), PHP 60,000 for the UK and Australia.
        expect((float) ImmigrantPrices::for($key)['applicant'])->toBe($visa['country'] === 'USA' ? 90000.0 : 60000.0, $key)
            ->and(ImmigrantPrices::total($key, 2))->toBe($visa['country'] === 'USA' ? 180000.0 : null, $key);
    }
});

test('the service is on the dashboard, the lists, the price page and the wizard', function () {
    $this->actingAs($this->agent)->get(route('visa.dashboard'))->assertOk()->assertSee(route('visa.services', 'immigrant'), false);
    $this->get(route('visa.services', 'immigrant'))->assertOk()->assertSee(route('visa.visit.new', ['service' => 'immigrant']), false);
    $this->get(route('visa.visit.new', ['service' => 'immigrant']))->assertOk();
    $this->get(route('visa.fees.index'))->assertOk()->assertSee('US Spouse Visa (CR-1 / IR-1)')->assertSee('UK Settlement Visa (Spouse / Partner)');

    $wizard = $this->get(route('visa.visit.file', ['service' => 'immigrant']))->assertOk();
    foreach (config('immigrant_visas') as $visa) {
        $wizard->assertSee($visa['label'])->assertSee($visa['check'][0]);
    }
});

test('opening a file takes the visa type\'s country and price, with each dependent', function () {
    $file = openImmigrant($this, 'us_family', ['applicant_type' => 'group', 'members' => [['first_name' => 'Ana', 'last_name' => 'Santos'], ['first_name' => 'Ben', 'last_name' => 'Santos']]]);
    expect($file->destination_country)->toBe('USA')->and($file->status)->toBe('agreement')->and($file->approval_status)->toBeNull()
        ->and($file->dependents())->toBe(2)->and((float) $file->service_fee)->toBe(180000.0)->and((float) $file->total_amount)->toBe(180000.0)
        ->and($file->us_citizen_parent)->toBe('John Smith');

    // The UK has no price for a dependent, so the agent enters the fee.
    $uk = openImmigrant($this, 'uk_settlement', ['applicant_type' => 'group', 'members' => [['first_name' => 'Ana', 'last_name' => 'Santos']]]);
    expect((float) $uk->total_amount)->toBe(0.0);
    $this->get(route('visa.applications.show', $uk))->assertOk()->assertSee('no price for a dependent of this visa type');

    $this->post(route('visa.applications.store'), ['service_type' => 'immigrant', 'client_name' => 'X', 'purpose' => 'mars_visa'])->assertSessionHasErrors(['purpose', 'us_citizen_parent']);
});

test('a price not published on the Fees page is never charged', function () {
    VisaPricingTier::where('service_type', 'immigrant')->where('label', 'like', '%Spouse Visa%')->update(['is_active' => false]);
    $file = openImmigrant($this);
    expect((float) $file->total_amount)->toBe(0.0)->and($file->stageBlocker())->toContain('Save the fee first');
});

test('every visa type walks from the agreement to release, waiting at each gate', function (string $type) {
    $file = openImmigrant($this, $type);
    $show = route('visa.applications.show', $file);
    $stage = route('visa.applications.stage', $file);
    $advance = fn () => $this->actingAs($this->agent)->post(route('visa.applications.advance', $file));
    $visa = config("immigrant_visas.{$type}");
    $tick = function () use ($file, $stage) {
        $this->actingAs($this->agent)->post($stage, ['action' => 'tasks', 'tasks' => array_keys($file->fresh()->stageTasks())])->assertSessionHasNoErrors();
    };

    // Step 2: signed, approved by the admin, a down payment at the cashier, and the assessment ticked.
    $this->actingAs($this->agent)->get($show)->assertOk()->assertDontSee('Fill in draft form')->assertSee('Not included: government and medical fees the client pays')->assertSee($visa['excluded'][0][0]);
    $this->post($stage)->assertSessionHasNoErrors();
    $this->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('success');
    $this->actingAs($this->admin)->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()->assertSee($visa['label'])->assertSee('John Smith');
    $this->post(route('admin.visa-approvals.approve', ['file', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $this->actingAs($this->cashier)->post(route('cashier.visa.store', $file->id), ['amount' => 20000, 'method' => 'cash', 'cashier_acknowledged' => 1])->assertSessionHasNoErrors();
    expect($file->fresh()->stageBlocker())->toContain('Still to tick off');
    $tick();
    $advance();
    expect($file->fresh()->status)->toBe('requirements');

    // Step 3: every needed document settled, then the Acknowledgment.
    $this->get($show)->assertOk()->assertSee('data-immigrant-checklist', false);
    expect($file->fresh()->stageBlocker())->toContain('Still missing');
    foreach (collect($file->fresh()->immigrantChecklist())->collapse()->where('optional', false) as $row) {
        $this->post(route('visa.applications.immigrant-checklist', $file), ['item' => $row['key'], 'mark' => 'paper']);
    }
    expect($file->fresh()->stageBlocker())->toBe('Record that the client signed the Acknowledgment of Documents.');
    $this->post($stage, ['action' => 'acknowledged']);
    $advance();
    expect($file->fresh()->status)->toBe('drafting');

    // Steps 4 to 6: the phase's ticks and records; the balance before the interview stage.
    foreach (['drafting' => 'lodged', 'lodged' => 'appointment', 'appointment' => 'result'] as $now => $next) {
        $page = $this->get($show)->assertOk()->assertSee($file->fresh()->status_label);
        foreach ($visa['links'][$now] ?? [] as $link) {
            $page->assertSee($link['url'], false);
        }
        $advance();
        expect($file->fresh()->status)->toBe($now);
        // Step 4 is prepared from the application form, where the visa type has one.
        if ($now === 'drafting' && isset($visa['form'])) {
            expect($file->fresh()->stageBlocker())->toBe('Fill in the application form of: '.$file->fresh()->applicants->first()->full_name.'.');
            $this->put(route('visa.worksheets.update', [$file, $file->applicants()->first()]), ['form' => ['place_of_birth' => 'Angeles City', 'passport_country' => 'Philippines']])->assertSessionHasNoErrors();
        }
        $tick();
        if ($file->fresh()->missingRecords() !== []) {
            expect($file->fresh()->stageBlocker())->toStartWith('Enter: ');
        }
        if ($records = $file->fresh()->stageRecords()) {
            $this->post($stage, array_map(fn ($record) => $record[1] === 'date' ? '2026-12-01' : 'REF-123', $records) + ['action' => 'record'])->assertSessionHasNoErrors();
        }
        if ($now === 'lodged') {
            expect($file->fresh()->stageBlocker())->toContain('must be fully paid');
            $advance();
            expect($file->fresh()->status)->toBe('lodged');
            $this->actingAs($this->cashier)->post(route('cashier.visa.store', $file->id), ['amount' => $file->fresh()->outstandingBalance(), 'method' => 'cash', 'cashier_acknowledged' => 1])->assertSessionHasNoErrors();
        }
        $advance();
        expect($file->fresh()->status)->toBe($next);
    }

    // Step 7: the result, the briefing and the release.
    $this->get($show)->assertOk();
    $this->post($stage, ['result' => 'approved', 'result_at' => '2026-12-10'])->assertSessionHasNoErrors();
    expect($file->fresh()->stageBlocker())->toContain('Still to tick off');
    $tick();
    $advance();
    expect($file->fresh()->status)->toBe('released');
    $this->get($show)->assertOk();
})->with(array_keys(require __DIR__.'/../../config/immigrant_visas.php'));

test('a document is uploaded, received on paper, or not applicable, and an "if any" one never holds the file', function () {
    $file = immigrantAt($this, 'requirements');
    $mark = route('visa.applications.immigrant-checklist', $file);
    $row = fn (string $key) => collect($file->fresh()->immigrantChecklist())->collapse()->firstWhere('key', $key);
    $missing = count($file->missingDocuments());
    expect(implode(' ', $file->missingDocuments()))->not->toContain('(if any)')->toContain('NBI clearance — Applicant');

    $this->actingAs($this->agent)->post(route('visa.documents.store', $file), ['immigrant_item' => 'applicant.nbi', 'files' => [UploadedFile::fake()->create('nbi-1.pdf', 20, 'application/pdf'), UploadedFile::fake()->create('nbi-2.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
    $this->post($mark, ['item' => 'applicant.pay_slip', 'mark' => 'na'])->assertSessionHas('success');
    $this->post($mark, ['item' => 'petitioner.drivers_license', 'mark' => 'paper'])->assertSessionHas('success');

    expect($row('applicant.nbi')['files'])->toHaveCount(2)->and($row('applicant.pay_slip')['mark'])->toBe('na')->and(count($file->fresh()->missingDocuments()))->toBe($missing - 3);
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('not applicable')->assertSee('nbi-1.pdf');
    // The client's acknowledgment lists both the uploads and what came on paper.
    $this->get(route('visa.applications.acknowledgement', $file))->assertOk()->assertSee('NBI clearance (2 files)')->assertSee('Received on paper')->assertSee('license');

    $this->post($mark, ['item' => 'applicant.pay_slip', 'mark' => ''])->assertSessionHas('success');
    expect($row('applicant.pay_slip')['done'])->toBeFalse();
    $this->post($mark, ['item' => 'applicant.unicorn', 'mark' => 'na'])->assertSessionHas('error');
    $this->post(route('visa.documents.store', $file), ['immigrant_item' => 'applicant.unicorn', 'files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]])->assertSessionHas('error');
});

test('the agreement names the petitioner and the fees that are not included', function () {
    $file = immigrantAt($this, 'agreement');
    $this->actingAs($this->agent)->get(route('visa.applications.agreement', $file))->assertOk()
        ->assertSee('JOHN SMITH')->assertSee('SPOUSE VISA (CR-1 / IR-1)')->assertSee('90,000.00')->assertSee('Not included.')->assertSee('USCIS Immigrant Fee, per applicant');
});

test('a refused application is finished without the visa briefing, and the client is told plainly', function () {
    $file = immigrantAt($this, 'result', 'au_citizenship');
    $this->actingAs($this->agent)->post(route('visa.applications.stage', $file), ['result' => 'denied', 'result_at' => '2026-12-10'])->assertSessionHasNoErrors();
    expect($file->fresh()->stageBlocker())->toBeNull()->and($file->immigrantServiceName())->toBe('citizenship application');
    $this->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('released');
});

test('the visa type can be corrected until the file goes to the admin', function () {
    $file = openImmigrant($this, 'us_spouse');
    $data = ['service_type' => 'immigrant', 'client_name' => 'Maria Santos', 'us_citizen_parent' => 'John Smith', 'service_fee' => 60000];
    $this->get(route('visa.applications.edit', $file))->assertOk()->assertSee('id="immigrant_type"', false);
    $this->put(route('visa.applications.update', $file), $data + ['purpose' => 'uk_settlement'])->assertSessionHasNoErrors();
    expect($file->fresh()->purpose)->toBe('uk_settlement')->and($file->fresh()->destination_country)->toBe('United Kingdom')->and($file->fresh()->approval_status)->toBeNull();

    $file->fresh()->forceFill(['approval_status' => 'approved'])->save();
    $this->put(route('visa.applications.update', $file), $data + ['purpose' => 'au_partner'])->assertSessionHasErrors('purpose');
    expect($file->fresh()->purpose)->toBe('uk_settlement');
});

test('an Immigrant file leaves the other services\' stage names and checklists alone', function () {
    $usa = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'USA', 'purpose' => 'tourist']);
    $citizen = new VisaApplication(['service_type' => 'citizenship', 'purpose' => 'crba']);
    expect($usa->immigrantVisa())->toBeNull()->and($usa->immigrantChecklist())->toBe([])->and($citizen->stepTitles())->toBe(VisaApplication::CITIZENSHIP_STEPS)->and($citizen->stageLabel('appointment'))->toBe('Application & Embassy Appointment');
});

test('each visa type has its form from the office, and the widow(er) visa has none', function () {
    expect(collect(config('immigrant_visas'))->map(fn ($visa) => $visa['form'] ?? null)->all())->toBe([
        'us_spouse' => 'us_petition', 'us_fiance' => 'us_fiance', 'us_family' => 'us_petition', 'us_widow' => null,
        'uk_settlement' => 'uk_settlement', 'au_partner' => 'au_partner', 'au_citizenship' => 'au_citizenship',
    ]);
    $widow = immigrantAt($this, 'drafting', 'us_widow');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $widow))->assertOk()->assertDontSee('data-immigrant-forms', false);
    $this->get(route('visa.worksheets.edit', [$widow, $widow->applicants()->first()]))->assertNotFound();
});

test('a form is filled in with every answer and prints them', function (string $type) {
    $file = immigrantAt($this, 'drafting', $type);
    $applicant = $file->applicants()->first();
    $form = VisaWorksheets::forFile($file);
    $answers = collect(VisaWorksheets::sections($form))->flatten(1)->reject(fn ($field) => $field[2] === 'handwritten')->mapWithKeys(fn ($field, $at) => [$field[0] => match ($field[2]) {
        'date' => '2001-02-03', 'yesno' => 'yes', 'select' => array_key_first($field[3]), 'checks' => [array_key_first($field[3])],
        'long' => "Paragraph {$at}.\n".str_repeat('Long answer. ', 60), default => "Answer {$at}",
    }])->all();

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()->assertSee('Fill in form')->assertSee(route('visa.worksheets.blank', $form), false);
    $this->get(route('visa.worksheets.edit', [$file, $applicant]))->assertOk()->assertSee(VisaWorksheets::TITLES[$form]);
    $this->put(route('visa.worksheets.update', [$file, $applicant]), ['form' => $answers])->assertSessionHasNoErrors();
    // Every answer is kept as given, to the last one.
    expect($applicant->fresh()->form_details)->toEqual(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $answers));

    $print = $this->get(route('visa.worksheets.print', [$file, $applicant]))->assertOk()->assertSee('03-02-2001');
    foreach (array_keys(VisaWorksheets::sections($form)) as $section) {
        $print->assertSee($section);
    }
    expect($file->fresh()->draftFormsMissing())->toBe([]);
})->with(['us_spouse', 'us_fiance', 'uk_settlement', 'au_partner', 'au_citizenship']);

test('a Social Security or National Insurance number is never asked for or stored, only printed as a line', function () {
    $file = immigrantAt($this, 'drafting', 'us_spouse');
    $applicant = $file->applicants()->first();
    $this->actingAs($this->agent)->get(route('visa.worksheets.edit', [$file, $applicant]))->assertOk()->assertDontSee('pet_ssn')
        // The petitioner's name starts from the file.
        ->assertSee('value="Smith"', false)->assertSee('value="John"', false);
    $this->put(route('visa.worksheets.update', [$file, $applicant]), ['form' => ['pet_ssn' => '123-45-6789', 'ben_ssn' => '123-45-6789', 'pet_family' => 'Smith']])->assertSessionHasNoErrors();
    expect($applicant->fresh()->form_details)->toBe(['pet_family' => 'Smith']);
    $this->get(route('visa.worksheets.print', [$file, $applicant]))->assertOk()->assertSee('U.S. Social Security Number')->assertDontSee('123-45-6789');
    expect(collect(VisaWorksheets::sections('uk_settlement'))->flatten(1)->firstWhere(0, 'spon_ni')[2])->toBe('handwritten');
});

test('the main applicant alone fills in a US or partner form; everyone fills in their own UK or citizenship form', function () {
    foreach (['us_family' => 1, 'au_partner' => 1, 'uk_settlement' => 2, 'au_citizenship' => 2] as $type => $count) {
        $file = immigrantAt($this, 'drafting', $type);
        $child = $file->applicants()->create(['applicant_number' => 2, 'first_name' => 'Ana', 'last_name' => 'Santos', 'is_primary' => false]);
        $file = $file->fresh();
        expect($file->formApplicants())->toHaveCount($count, $type)->and($file->draftFormsMissing())->toHaveCount($count, $type);
        $this->actingAs($this->agent)->get(route('visa.worksheets.edit', [$file, $child]))->assertStatus($count === 1 ? 404 : 200);
    }
});

test('a petitioner name is split for the form, and only where the form has one', function () {
    expect(ImmigrantForms::petitionerName('us_fiance', ' John Paul  Smith '))->toBe(['pet_family' => 'Smith', 'pet_given' => 'John Paul'])
        ->and(ImmigrantForms::petitionerName('uk_settlement', 'Smith'))->toBe(['spon_family' => 'Smith'])
        ->and(ImmigrantForms::petitionerName('au_citizenship', 'John Smith'))->toBe([]);
});
