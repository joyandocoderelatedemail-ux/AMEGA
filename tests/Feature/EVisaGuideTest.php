<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * The E-Visa flow per destination (config/evisa_countries.php, from the counter's India, Vietnam and Thailand guides):
 * visa type and entry at Step 1, the country's documents at Step 3, the website and what to enter at Step 4.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    $this->admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'admin']);
});

function guidedEVisa(User $agent, array $overrides = []): VisaApplication
{
    test()->actingAs($agent)->post(route('visa.applications.store'), $overrides + [
        'service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'client_email' => 'jane@example.com', 'destination_country' => 'Vietnam',
        'applicant_type' => 'individual', 'purpose' => 'tourist', 'entry_type' => 'single',
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('Step 1 asks for the visa type and entry of a guided destination, and shows what to check', function () {
    $this->actingAs($this->agent)->get(route('visa.visit.file', ['service' => 'e_visa']))->assertOk()
        ->assertSee('data-evisa-guide', false)->assertSee('Tourist E-Visa (DL), up to 90 days')
        ->assertSee('Philippine passport holders enter Vietnam visa-free for up to 21 days')->assertSee('name="entry_type"', false);
});

test('a guided destination needs its visa type, and its entry where it has one', function () {
    $base = ['service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'applicant_type' => 'individual'];

    $this->actingAs($this->agent)->post(route('visa.applications.store'), $base + ['destination_country' => 'Vietnam'])
        ->assertSessionHasErrors(['purpose', 'entry_type']);
    $this->post(route('visa.applications.store'), $base + ['destination_country' => 'Vietnam', 'purpose' => 'medical', 'entry_type' => 'single'])
        ->assertSessionHasErrors('purpose');

    // India has no entry choice: the type alone, and a stray entry is not kept.
    $this->post(route('visa.applications.store'), $base + ['destination_country' => 'India', 'purpose' => 'medical', 'entry_type' => 'multiple'])->assertSessionHasNoErrors();
    $india = VisaApplication::latest('id')->first();
    expect($india->purpose)->toBe('medical')->and($india->entry_type)->toBeNull()->and($india->eVisaTypeLabel())->toBe('Medical');

    $thai = guidedEVisa($this->agent, ['destination_country' => 'Thailand', 'purpose' => 'business', 'entry_type' => 'multiple']);
    expect($thai->eVisaTypeLabel())->toBe('Business E-Visa (Non-Immigrant B), up to 90 days per stay · Multiple entry');

    // A destination without a guide asks for neither.
    $this->post(route('visa.applications.store'), $base + ['destination_country' => 'Cambodia'])->assertSessionHasNoErrors();
    expect(VisaApplication::latest('id')->first()->purpose)->toBeNull();
});

test('Step 3 lists the country documents; each is uploaded or ticked received before the file moves on', function () {
    $file = guidedEVisa($this->agent);
    $file->forceFill(['status' => 'requirements', 'approval_status' => 'approved', 'acknowledgement_signed_at' => now(), 'total_amount' => 3000, 'amount_paid' => 3000])->save();

    expect($file->fresh()->missingDocuments())->toBe(['Copy of passport', 'Passport size picture', 'Confirmed ticket', 'Confirmed hotel accommodation'])
        ->and($file->fresh()->stageBlocker())->toContain('Still missing: Copy of passport');

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Vietnam e-visa documents')->assertSee('0 of 4 received')->assertSee('name="evisa_item" value="passport"', false)->assertSee('Received on paper');

    // Two passport pages, uploaded against the row; the other three ticked as handed over on paper.
    foreach (['passport-1.jpg', 'passport-2.jpg'] as $name) {
        $this->postJson(route('visa.documents.store', $file), ['evisa_item' => 'passport', 'file' => UploadedFile::fake()->image($name)])->assertOk();
    }
    foreach (['photo', 'flight', 'hotel'] as $item) {
        $this->post(route('visa.applications.evisa-checklist', $file), ['item' => $item])->assertSessionHas('success');
    }

    $file->refresh();
    expect($file->missingDocuments())->toBe([])
        ->and($file->documents()->pluck('remarks')->unique()->all())->toBe(['Copy of passport'])
        ->and((string) $file->stageBlocker())->not->toContain('Still missing');
    $this->get(route('visa.applications.show', $file))->assertSee('4 of 4 received')->assertSee('(2 files)')->assertSee('(received on paper)');
    $this->get(route('visa.applications.acknowledgement', $file))->assertSee('Copy of passport (2 files)');

    // Unticking puts it back; a document not on the checklist is refused.
    $this->post(route('visa.applications.evisa-checklist', $file), ['item' => 'hotel']);
    expect($file->fresh()->missingDocuments())->toBe(['Confirmed hotel accommodation']);
    $this->post(route('visa.applications.evisa-checklist', $file), ['item' => 'visa'])->assertSessionHas('error');
    $this->postJson(route('visa.documents.store', $file), ['evisa_item' => 'visa', 'file' => UploadedFile::fake()->image('x.jpg')])->assertStatus(422);
});

test('Step 4 shows the official website, what to enter and the processing time', function () {
    $file = guidedEVisa($this->agent, ['destination_country' => 'India', 'purpose' => 'tourist']);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('https://indianvisaonline.gov.in/evisa/tvoa.html', false)->assertSee('What to enter on the website')
        ->assertSee('Educational background and occupation')->assertSee('5 to 7 business days');
});

test('the visa type shows on the agreement, the approvals list and the file, and an edit keeps it', function () {
    $file = guidedEVisa($this->agent);
    $this->post(route('visa.applications.stage', $file), ['service_fee' => 2500, 'visa_fee' => 1500])->assertSessionHas('success');
    $this->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('success');

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index'))->assertSee('Vietnam · Tourist E-Visa (DL), up to 90 days · Single entry');
    $this->post(route('admin.visa-approvals.approve', ['file', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');

    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertSee('Tourist E-Visa (DL), up to 90 days · Single entry');
    $this->get(route('visa.applications.agreement', $file))->assertOk()->assertSee('E-Visa · Vietnam · Tourist E-Visa (DL), up to 90 days · Single entry');
    $this->get(route('visa.applications.edit', $file))->assertOk()->assertSee('Vietnam visa type *');
});

test('Step 4 holds the file until the visa fee paid online is recorded with its receipt', function () {
    $file = guidedEVisa($this->agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved', 'visa_fee' => 1500, 'encoded_at' => now(), 'portal_reference' => 'VN-123'])->save();

    expect($file->fresh()->stageBlocker())->toBe('Record the visa fee paid online (amount, reference and receipt).');
    $show = route('visa.applications.show', $file);
    $this->actingAs($this->agent)->get($show)->assertSee('Visa fee paid online')->assertSee('Record visa fee payment');

    $this->from($show)->post(route('visa.applications.evisa-fee', $file), ['visa_payout_amount' => 1500, 'visa_paid_out_at' => now()->toDateString(), 'visa_payout_reference' => 'PAY-77'])
        ->assertSessionHasErrors('receipt');
    $this->post(route('visa.applications.evisa-fee', $file), ['visa_payout_amount' => 1500, 'visa_paid_out_at' => now()->addDay()->toDateString(), 'visa_payout_reference' => 'PAY-77', 'receipt' => UploadedFile::fake()->create('r.pdf', 50, 'application/pdf')])
        ->assertSessionHasErrors('visa_paid_out_at');

    $this->post(route('visa.applications.evisa-fee', $file), ['visa_payout_amount' => 1520.50, 'visa_paid_out_at' => now()->toDateString(), 'visa_payout_reference' => 'PAY-77', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf')])
        ->assertSessionHas('success');

    $file->refresh();
    expect((float) $file->visa_payout_amount)->toBe(1520.5)->and($file->visa_payout_reference)->toBe('PAY-77')
        ->and($file->documents()->where('document_type', 'visa_fee_receipt')->count())->toBe(1)
        ->and($file->stageBlocker())->toBeNull();
    $this->get($show)->assertSee('Paid PHP 1,520.50')->assertSee('PAY-77')->assertSee('receipt.pdf');

    // Recorded once.
    $this->post(route('visa.applications.evisa-fee', $file), ['visa_payout_amount' => 1, 'visa_paid_out_at' => now()->toDateString(), 'visa_payout_reference' => 'X', 'receipt' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])
        ->assertSessionHas('error');
});

test('an approved e-visa is uploaded before the file is released', function () {
    $file = guidedEVisa($this->agent);
    $file->forceFill(['status' => 'result', 'approval_status' => 'approved', 'result' => 'approved', 'result_at' => now()])->save();

    expect($file->fresh()->stageBlocker())->toBe('Upload the approved e-visa.');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertSee('Approved e-visa')->assertSee('name="document_type" value="visa_scan"', false);

    $this->postJson(route('visa.documents.store', $file), ['document_type' => 'visa_scan', 'file' => UploadedFile::fake()->create('evisa.pdf', 80, 'application/pdf')])->assertOk();
    expect($file->fresh()->stageBlocker())->toBeNull();

    // A denied result needs no e-visa.
    $denied = guidedEVisa($this->agent, ['client_name' => 'Ana Reyes']);
    $denied->forceFill(['status' => 'result', 'approval_status' => 'approved', 'result' => 'denied', 'result_at' => now()])->save();
    expect($denied->fresh()->stageBlocker())->toBeNull();
});
