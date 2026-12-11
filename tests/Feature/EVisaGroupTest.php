<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * A group E-Visa: the other applicants typed on Step 1, the fee per person, the list locked with the fee, and the
 * passport reminder. An individual E-Visa works as before.
 */
function groupEVisa(User $officer, array $members = [['first_name' => 'Ana', 'last_name' => 'Reyes', 'passport_number' => 'P111'], ['first_name' => 'Ben', 'last_name' => 'Cruz']]): VisaApplication
{
    test()->actingAs($officer)->post(route('visa.applications.store'), [
        'service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'client_email' => 'jane@example.com', 'destination_country' => 'Cambodia',
        'applicant_type' => 'group', 'members' => $members,
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

beforeEach(function () {
    Notification::fake();
    $this->officer = User::factory()->create(['role' => 'visa_assistance']);
    $this->admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'admin']);
});

test('Step 1 takes Individual or Group, with the other applicants of a group', function () {
    $this->actingAs($this->officer)->get(route('visa.visit.file', ['service' => 'e_visa']))->assertOk()
        ->assertSee('Application type')->assertSee('Other applicants');
    $this->get(route('visa.visit.file', ['service' => 'passporting']))->assertOk()->assertDontSee('Other applicants');

    $file = groupEVisa($this->officer);
    expect($file->isEVisaGroup())->toBeTrue()->and($file->status)->toBe('agreement')
        ->and($file->applicants()->orderBy('applicant_number')->get()->map->full_name->all())->toBe(['Jane Tan', 'Ana Reyes', 'Ben Cruz']);

    // A member needs a name; members sent with an individual file are ignored.
    $this->post(route('visa.applications.store'), ['service_type' => 'e_visa', 'client_name' => 'No Name', 'destination_country' => 'Cambodia', 'applicant_type' => 'group', 'members' => [['first_name' => 'Ana', 'last_name' => '']]])
        ->assertSessionHasErrors('members.0.last_name');
    $this->post(route('visa.applications.store'), ['service_type' => 'e_visa', 'client_name' => 'Solo', 'destination_country' => 'Cambodia', 'applicant_type' => 'individual', 'members' => [['first_name' => 'Ana', 'last_name' => 'Reyes']]]);
    expect(VisaApplication::where('client_name', 'Solo')->sole()->applicants()->count())->toBe(1);
});

test('a group fee is typed per person, follows the people, and locks with them once sent', function () {
    $file = groupEVisa($this->officer);
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('id="applicants"', false)->assertSee('Service fee per person (PHP)')->assertSee('Total for 3 people');

    $this->post(route('visa.applications.stage', $file), ['service_fee' => 3500, 'visa_fee' => 500.50])->assertSessionHas('success');
    expect((float) $file->fresh()->service_fee)->toBe(10500.0)->and((float) $file->fresh()->total_amount)->toBe(12001.5);

    $this->post(route('visa.applicants.store', $file), ['first_name' => 'Carl', 'last_name' => 'Diaz'])->assertSessionHas('success');
    expect((float) $file->fresh()->total_amount)->toBe(16002.0);
    // The client can be taken off: the next one becomes the primary applicant.
    $this->delete(route('visa.applicants.destroy', [$file, $file->applicants()->where('is_primary', true)->first()]))->assertSessionHas('success');
    expect((float) $file->fresh()->total_amount)->toBe(12001.5)->and($file->applicants()->where('is_primary', true)->sole()->full_name)->toBe('Ana Reyes');

    $this->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('success');
    $this->post(route('visa.applicants.store', $file), ['first_name' => 'Late', 'last_name' => 'Comer'])->assertSessionHas('error');
    $this->delete(route('visa.applicants.destroy', [$file, $file->applicants()->first()]))->assertSessionHas('error');
    expect($file->applicants()->count())->toBe(3)->and((float) $file->fresh()->total_amount)->toBe(12001.5);
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('locked with the fee')->assertDontSee('Remove Ana Reyes');

    $this->actingAs($this->admin)->get(route('admin.visa-approvals.index'))->assertOk()->assertSee('Group of 3');
    $this->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertOk()->assertSee('3 on this file, at PHP 4,000.50 per person.')->assertSee('Passport P111');
});

test('a group of one is not sent, and Edit changes the type without sending the file', function () {
    $file = groupEVisa($this->officer, []);
    $this->post(route('visa.applications.stage', $file), ['service_fee' => 3500]);
    $this->post(route('visa.applications.send-to-admin', $file))->assertSessionHas('error', fn ($text) => str_contains($text, 'add the others'));
    $this->delete(route('visa.applicants.destroy', [$file, $file->applicants()->first()]))->assertSessionHas('error');

    $edit = ['service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'Cambodia', 'service_fee' => 3500];
    $this->put(route('visa.applications.update', $file), $edit + ['applicant_type' => 'individual'])->assertSessionHasNoErrors();
    expect($file->fresh()->isGroupPackage())->toBeFalse()->and($file->fresh()->approval_status)->toBeNull();

    // A second person makes it a group again, at the same fee each; it cannot be Individual with two people.
    $this->post(route('visa.applicants.store', $file), ['first_name' => 'Ana', 'last_name' => 'Reyes']);
    expect($file->fresh()->isGroupPackage())->toBeTrue()->and((float) $file->fresh()->total_amount)->toBe(7000.0);
    $this->put(route('visa.applications.update', $file), $edit + ['applicant_type' => 'individual'])->assertSessionHasErrors('applicant_type');
});

test('Step 3 reminds whose passport copy is missing, without holding the file', function () {
    Storage::fake(DocumentStorage::diskName());
    $file = groupEVisa($this->officer);
    $file->forceFill(['status' => 'requirements', 'approval_status' => 'approved', 'total_amount' => 100, 'amount_paid' => 100, 'acknowledgement_signed_at' => now()])->save();
    $ana = $file->applicants()->where('first_name', 'Ana')->first();

    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('Jane Tan, Ana Reyes, Ben Cruz.')->assertSee('name="visa_applicant_id"', false);
    $this->post(route('visa.documents.store', $file), ['document_type' => 'passport_scan', 'visa_applicant_id' => $ana->id, 'file' => UploadedFile::fake()->image('ana.jpg')])->assertSessionHas('success');
    expect($file->fresh()->missingPassportCopies())->toBe(['Jane Tan', 'Ben Cruz'])->and($file->fresh()->stageBlocker())->toBeNull();
});

test('the destination is picked from the country list', function () {
    $this->actingAs($this->officer)->get(route('visa.visit.file', ['service' => 'e_visa', 'country' => 'USA']))->assertOk()
        ->assertSee('name="destination_country"', false)->assertSee('value="United States"', false)->assertSee('Zimbabwe');

    $file = ['service_type' => 'e_visa', 'client_name' => 'Solo', 'applicant_type' => 'individual'];
    $this->post(route('visa.applications.store'), $file + ['destination_country' => 'Somewhere'])->assertSessionHasErrors('destination_country');
    $this->post(route('visa.applications.store'), $file + ['destination_country' => 'Cambodia'])->assertSessionHasNoErrors();
    expect(VisaApplication::where('client_name', 'Solo')->sole()->destination_country)->toBe('Cambodia');
});

test('the other applicants are searched in the client list and filled from their record', function () {
    $client = User::factory()->create(['role' => 'client', 'name' => 'Maria Lopez Santos', 'first_name' => 'Maria', 'middle_name' => 'Lopez', 'last_name' => 'Santos', 'gender' => 'Female',
        'nationality' => 'Spain', 'passport_number' => 'ESP9001', 'passport_expiry' => '2031-05-01', 'date_of_birth' => '1990-02-03']);

    $details = $this->actingAs($this->officer)->getJson(route('visa.lookup', ['service' => 'e_visa', 'q' => 'ESP9001']))->assertOk()
        ->assertJsonPath('clients.0.id', $client->id)->json('clients.0.details');
    expect($details)->toBe(['first_name' => 'Maria', 'last_name' => 'Santos', 'date_of_birth' => '1990-02-03', 'nationality' => 'Spain', 'passport_number' => 'ESP9001', 'passport_expiry_date' => '2031-05-01']);

    $file = groupEVisa($this->officer, [$details + ['client_id' => $client->id]]);
    $member = $file->applicants()->where('last_name', 'Santos')->sole();
    expect($member->middle_name)->toBe('Lopez')->and($member->gender)->toBe('Female')->and($member->passport_number)->toBe('ESP9001')
        ->and($member->registeredClient()?->id)->toBe($client->id);

    // Only a client can be picked, and Step 2 has the same search.
    $this->post(route('visa.applications.store'), ['service_type' => 'e_visa', 'client_name' => 'Bad', 'destination_country' => 'Cambodia', 'applicant_type' => 'group', 'members' => [$details + ['client_id' => $this->admin->id]]])
        ->assertSessionHasErrors('members.0.client_id');
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('id="applicant-search"', false);
});

test('a new file copied from a group keeps its people', function () {
    $source = groupEVisa($this->officer);
    $this->post(route('visa.applications.store'), ['service_type' => 'e_visa', 'client_name' => 'Jane Tan', 'client_email' => 'jane@example.com', 'destination_country' => 'Cambodia',
        'applicant_type' => 'group', 'copy_from' => $source->id, 'members' => [['first_name' => 'New', 'last_name' => 'Person']]])->assertSessionHasNoErrors();

    expect(VisaApplication::latest('id')->first()->applicants()->count())->toBe(4);
});

test('an E-Visa goes straight to its steps: no next-step banner, Forms row or owner card, on any step', function (string $status) {
    $file = groupEVisa($this->officer);
    $file->forceFill(['status' => $status])->save();

    $this->get(route('visa.applications.show', $file))->assertOk()
        ->assertDontSee('Next step')->assertDontSee('data-filled-forms', false)->assertDontSee('only the owner and admins can see this file');
    // The consent form and the notice to the client are buttons beside Edit, each once.
    $html = $this->get(route('visa.applications.show', $file))->assertSee('href="'.route('visa.consent-blank').'"', false)->assertSee(route('visa.applications.notify', $file), false)->getContent();
    expect(substr_count($html, '<span>Notice</span>'))->toBe(1)->and(substr_count($html, 'notice_for'))->toBe(1);
    // An admin still sees the owner, to reassign the file.
    $this->actingAs($this->admin)->get(route('visa.applications.show', $file))->assertOk()
        ->assertDontSee('Next step')->assertDontSee('data-filled-forms', false)->assertSee('Reassign');

    // The other services keep all three.
    $file->forceFill(['service_type' => 'passporting', 'status' => 'agreement'])->save();
    $this->actingAs($this->officer)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Next step')->assertSee('data-filled-forms', false)->assertSee('only the owner and admins can see this file');
})->with(['agreement', 'requirements', 'drafting', 'result', 'released']);
