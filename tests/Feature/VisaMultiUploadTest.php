<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\VisaWorksheets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Many files in one upload: the document forms send each file in its own request (so a 50+ page bank statement never
 * meets the server's 20-files or 50 MB per-request limits) and read a JSON answer. Without JavaScript up to 20 still
 * post at once.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
    User::factory()->count(2)->create(['role' => 'admin']);
});

function uploadFile(User $agent, string $service = 'visit_visa'): VisaApplication
{
    $payload = $service === 'visit_visa'
        ? ['service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com', 'destination_country' => 'Japan', 'has_inviter' => 0, 'purpose' => 'tourist', 'processing_speed' => 'regular', 'service_fee' => 3500]
            + (($sheet = VisaWorksheets::resolve('Japan', null, 'tourist')) ? ['form_'.$sheet => ['phone' => '0917 000 0000']] : [])
        : ['service_type' => $service, 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com', 'destination_country' => 'Cambodia', 'applicant_type' => 'individual', 'passport_type' => 'local'];
    test()->actingAs($agent)->post(route('visa.applications.store'), $payload)->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('a 55-page bank statement goes in one page per request, each answered in JSON', function () {
    $file = uploadFile($this->agent);

    foreach (range(1, 55) as $page) {
        $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), [
            'document_type' => 'supporting_documents', 'file' => UploadedFile::fake()->image("statement-{$page}.jpg"),
        ])->assertOk()->assertExactJson(['filed' => 1]);
    }

    $documents = $file->documents()->where('document_type', 'supporting_documents')->get();
    expect($documents)->toHaveCount(55)->and($documents->pluck('original_name')->last())->toBe('statement-55.jpg');
    foreach ($documents as $document) {
        Storage::disk(DocumentStorage::diskName())->assertExists($document->file_path);
    }
});

test('a refused file answers in JSON and the others still go in', function () {
    $file = uploadFile($this->agent);
    $post = fn (UploadedFile $upload) => $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), ['document_type' => 'other', 'remarks' => 'Bank statement', 'file' => $upload]);

    $post(UploadedFile::fake()->image('page-1.jpg'))->assertOk();
    $post(UploadedFile::fake()->create('page-2.pdf', 11000, 'application/pdf'))->assertStatus(422)->assertJsonValidationErrors(['file' => 'Each file must be 10 MB or smaller.']);
    $post(UploadedFile::fake()->create('page-3.exe', 10))->assertStatus(422);
    $post(UploadedFile::fake()->image('page-4.jpg'))->assertOk();

    expect($file->documents()->pluck('original_name')->all())->toBe(['page-1.jpg', 'page-4.jpg'])
        ->and($file->documents()->pluck('remarks')->unique()->all())->toBe(['Bank statement']);
});

test('a released, locked file refuses the upload in JSON', function () {
    $file = uploadFile($this->agent);
    $file->forceFill(['status' => 'released', 'result' => 'approved'])->save();
    if (! $file->isReleasedLocked()) {
        $this->markTestSkipped('This file is not locked once released.');
    }

    $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), ['document_type' => 'other', 'file' => UploadedFile::fake()->image('x.jpg')])
        ->assertStatus(423);
    expect($file->documents()->count())->toBe(0);
});

test('an E-Visa file names every page of a multi-file upload', function () {
    $file = uploadFile($this->agent, 'e_visa');

    foreach (['bank-1.pdf', 'bank-2.pdf', 'bank-3.pdf'] as $name) {
        $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), [
            'document_name' => 'Bank statement', 'file' => UploadedFile::fake()->create($name, 100, 'application/pdf'),
        ])->assertOk();
    }

    expect($file->documents()->pluck('remarks')->all())->toBe(['Bank statement', 'Bank statement', 'Bank statement']);
});

test('without JavaScript up to 20 files still post at once, and more are refused with a message', function () {
    $file = uploadFile($this->agent);
    $pages = fn (int $count) => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, $count));

    $this->actingAs($this->agent)->post(route('visa.documents.store', $file), ['document_type' => 'other', 'files' => $pages(20)])
        ->assertSessionHas('success', '20 files filed.');
    $this->post(route('visa.documents.store', $file), ['document_type' => 'other', 'files' => $pages(21)])->assertSessionHasErrors('files');

    expect($file->documents()->count())->toBe(20);
});

test('every Visa Assistance document form takes many files and sends them one by one', function (string $service) {
    $file = uploadFile($this->agent, $service);
    // Step 3, where the documents are collected.
    $file->forceFill(['status' => 'requirements', 'approval_status' => 'approved'])->save();
    $page = $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()->getContent();

    expect($page)->toContain('data-multi-upload')->toContain('name="files[]" multiple data-files')
        ->toContain('data-upload-status')->toContain('form[data-multi-upload]');
})->with(['visit_visa', 'e_visa', 'passporting']);

test('a filed document can be removed one by one, or several ticked at once', function () {
    $file = uploadFile($this->agent);
    foreach (range(1, 5) as $page) {
        $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), ['document_type' => 'supporting_documents', 'file' => UploadedFile::fake()->image("s{$page}.jpg")])->assertOk();
    }
    $documents = $file->documents()->orderBy('id')->get();
    $file->forceFill(['status' => 'requirements', 'approval_status' => 'approved'])->save();

    $page = $this->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Select all')->assertSee('Remove selected')->assertSee('form="remove-documents-'.$file->id.'"', false)->getContent();
    expect(substr_count($page, 'action="'.route('visa.documents.destroy', $documents[0]).'"'))->toBe(1);

    // One, by an agent (a correction, not an admin-only delete).
    $this->delete(route('visa.documents.destroy', $documents[0]))->assertSessionHas('success', 'Document removed.');
    Storage::disk(DocumentStorage::diskName())->assertMissing($documents[0]->file_path);

    // Three ticked together; another file's document sent with them is left alone.
    $other = uploadFile($this->agent);
    $this->postJson(route('visa.documents.store', $other), ['document_type' => 'supporting_documents', 'file' => UploadedFile::fake()->image('keep.jpg')]);
    $keep = $other->documents()->sole();

    $this->delete(route('visa.documents.destroy-many', $file), ['documents' => [$documents[1]->id, $documents[2]->id, $documents[3]->id, $keep->id]])
        ->assertSessionHas('success', '3 documents removed.');

    expect($file->documents()->pluck('original_name')->all())->toBe(['s5.jpg'])->and($keep->fresh())->not->toBeNull();
    foreach ([1, 2, 3] as $i) {
        Storage::disk(DocumentStorage::diskName())->assertMissing($documents[$i]->file_path);
    }
    expect(ActivityLog::where('action', 'DELETE_DOCUMENT')->latest('id')->value('description'))->toContain('Removed 3 documents')->toContain('s2.jpg, s3.jpg, s4.jpg');

    $this->delete(route('visa.documents.destroy-many', $file), [])->assertSessionHasErrors('documents');
});

test('a released, locked file shows no Remove and refuses removing', function () {
    $file = uploadFile($this->agent);
    $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), ['document_type' => 'supporting_documents', 'file' => UploadedFile::fake()->image('a.jpg')]);
    $document = $file->documents()->sole();
    $file->forceFill(['status' => 'released', 'result' => 'approved'])->save();
    if (! $file->fresh()->isReleasedLocked()) {
        $this->markTestSkipped('This file is not locked once released.');
    }

    $this->delete(route('visa.documents.destroy-many', $file), ['documents' => [$document->id]])->assertSessionHas('error');
    $this->delete(route('visa.documents.destroy', $document))->assertSessionHas('error');
    expect($document->fresh())->not->toBeNull();
});

test('the Acknowledgment of Documents says how many files of each document were filed', function () {
    $file = uploadFile($this->agent);
    $file->forceFill(['status' => 'requirements', 'approval_status' => 'approved'])->save();
    foreach (range(1, 10) as $page) {
        $this->actingAs($this->agent)->postJson(route('visa.documents.store', $file), ['document_type' => 'passport_scan', 'file' => UploadedFile::fake()->image("passport-{$page}.jpg")])->assertOk();
    }
    $this->postJson(route('visa.documents.store', $file), ['document_type' => 'passport_photo', 'file' => UploadedFile::fake()->image('photo.jpg')])->assertOk();

    $this->get(route('visa.applications.acknowledgement', $file))->assertOk()
        ->assertSee('Passport Scan (10 files)')->assertSee('Passport Photo (1 file)')
        ->assertDontSee('Passport Scan, Passport Scan');
});

test('an additional document is uploaded against its request, marks it received and offers an optional Acknowledgment reprint', function () {
    $file = uploadFile($this->agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();
    $this->actingAs($this->agent)->post(route('visa.applications.requests.store', $file), ['label' => 'Bank certificate'])->assertSessionHas('success');

    $show = route('visa.applications.show', $file);
    $this->get($show)->assertOk()->assertSee('name="request_index" value="0"', false)->assertDontSee('Reprint Acknowledgment');

    foreach ([1, 2, 3] as $page) {
        $this->postJson(route('visa.documents.store', $file), ['document_type' => 'other', 'request_index' => 0, 'file' => UploadedFile::fake()->image("cert-{$page}.jpg")])->assertOk();
    }

    $file->refresh();
    expect($file->additional_requests[0]['received_at'])->not->toBeNull()
        ->and($file->documents()->pluck('checklist_item')->unique()->all())->toBe(['request:0'])
        ->and($file->documents()->pluck('remarks')->unique()->all())->toBe(['Bank certificate']);

    $this->get($show)->assertSee('Bank certificate')->assertSee('(3 files)')->assertSee('cert-2.jpg')
        ->assertSee('Reprint Acknowledgment')->assertSee('Optional.');
    $this->get(route('visa.applications.acknowledgement', $file))->assertOk()
        ->assertSeeInOrder(['Documents received', 'Additional requirements requested on '.now()->format('F j, Y'), 'Bank certificate', 'Received '.now()->format('F j, Y').' (3 files)'])
        ->assertDontSee('Other (Bank certificate)');

    // A request that is not on the file is refused.
    $this->postJson(route('visa.documents.store', $file), ['document_type' => 'other', 'request_index' => 7, 'file' => UploadedFile::fake()->image('x.jpg')])->assertStatus(422);
    expect($file->documents()->count())->toBe(3);
});

test('a request marked received on paper also offers the reprint, and the Acknowledgment says what is still awaited', function () {
    $file = uploadFile($this->agent);
    $file->forceFill(['status' => 'drafting', 'approval_status' => 'approved'])->save();
    $this->actingAs($this->agent)->post(route('visa.applications.requests.store', $file), ['label' => 'Hello letter']);
    $this->post(route('visa.applications.requests.store', $file), ['label' => 'Payslips']);

    $this->get(route('visa.applications.show', $file))->assertDontSee('Reprint Acknowledgment');
    $this->post(route('visa.applications.requests.received', [$file, 0]))->assertSessionHas('success');
    $this->get(route('visa.applications.show', $file))->assertSee('Reprint Acknowledgment');

    $this->get(route('visa.applications.acknowledgement', $file))->assertOk()
        ->assertSee('Additional requirements requested on '.now()->format('F j, Y'))
        ->assertSeeInOrder(['Hello letter', 'Received '.now()->format('F j, Y').' (no copy filed)', 'Payslips', 'Not yet received']);
});
