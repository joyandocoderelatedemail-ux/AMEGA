<?php

use App\Models\User;
use App\Models\VisaApplication;
use Database\Seeders\VisaPricingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Who pays the visa fee on a Japan, Korea, China or UAE file (Step 1): AMEGA (admin-approved payment), a third party
 * (recorded with its receipt) or the client (off our bill).
 */
function payerFile(User $agent, string $country, ?string $payer, array $extra = []): VisaApplication
{
    $file = VisaApplication::withoutGlobalScopes()->forceCreate($extra + [
        'reference' => 'VSA-P'.random_int(10000, 99999), 'service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => $country,
        'purpose' => 'tourist', 'visa_payer' => $payer, 'status' => 'lodged', 'currency' => 'PHP', 'service_fee' => 3500, 'visa_fee' => 2000,
        'total_amount' => 5500, 'amount_paid' => 5500, 'approval_status' => 'approved', 'created_by' => $agent->id, 'processing_speed' => 'regular',
        'requires_appearance' => false, 'requires_biometrics' => false, 'has_inviter' => false, 'entry_type' => $country === 'China' ? 'single' : null,
    ]);
    $file->applicants()->create(['applicant_number' => 1, 'first_name' => 'Jane', 'last_name' => 'Tan', 'is_primary' => true]);
    $file->update(['playbook_progress' => ['lodged' => array_keys($file->stageTasks())]]);

    return $file->fresh();
}

beforeEach(function () {
    Storage::fake(config('filesystems.documents_disk'));
    $this->agent = User::factory()->create(['role' => 'visa_assistance']);
});

test('only Japan, Korea, China and the UAE ask who pays, and older files keep the usual payer', function () {
    expect(collect(config('visa_flows'))->map(fn ($flow) => $flow['visa_payer'] ?? null)->filter()->all())->toBe([
        'United Arab Emirates' => 'amega', 'Japan' => 'third_party', 'Korea' => 'third_party', 'China' => 'third_party',
    ])
        ->and(payerFile($this->agent, 'United Arab Emirates', null)->paysVisaFee())->toBeTrue()
        ->and(payerFile($this->agent, 'Japan', null)->liaisonTakesFee())->toBeTrue()
        ->and(payerFile($this->agent, 'Canada', null)->visaPayer())->toBeNull()
        ->and(payerFile($this->agent, 'Canada', null)->paysVisaFee())->toBeTrue();
});

test('the wizard asks it, and a file the client pays for leaves the visa fee off the bill', function () {
    $this->seed(VisaPricingSeeder::class);
    $this->actingAs($this->agent)->get(route('visa.visit.file'))->assertOk()
        ->assertSee('Visa payment: who pays the visa fee?')->assertSee('name="visa_payer" value="third_party"', false);

    $data = ['service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'China', 'checklist_key' => 'china_tourist', 'entry_type' => 'single',
        'has_inviter' => '0', 'service_fee' => 5000, 'visa_fee' => 4900, 'form_china' => ['phone' => '09171234567']];
    $this->actingAs($this->agent)->post('/visa-assistance/applications', $data + ['visa_payer' => 'friend'])->assertSessionHasErrors('visa_payer');
    $this->actingAs($this->agent)->post('/visa-assistance/applications', $data + ['visa_payer' => 'client'])->assertSessionHasNoErrors();

    $file = VisaApplication::withoutGlobalScopes()->latest('id')->first();
    expect($file->visa_payer)->toBe('client')->and((float) $file->visa_fee)->toBe(0.0)->and((float) $file->total_amount)->toBe(5000.0);
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('Visa payment');
});

test('AMEGA pays: every one of the four goes through the admin-approved payment first', function (string $country) {
    $file = payerFile($this->agent, $country, 'amega');

    expect($file->stageBlocker())->toContain('Request the visa fee payment from the admin')->and($file->payoutRequestBlocker())->toBeNull();
    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()->assertSee('Request visa fee payment')->assertDontSee('data-third-party-fee', false);

    $file->forceFill(['visa_paid_out_at' => now(), 'visa_payout_status' => 'approved'])->save();
    expect($file->stageBlocker())->not->toContain('visa fee');
})->with(['Japan', 'Korea', 'China', 'United Arab Emirates']);

test('a third party pays: China and the UAE record who, when, how much and the receipt', function (string $country) {
    $file = payerFile($this->agent, $country, 'third_party');
    expect($file->stageBlocker())->toContain('Record the visa fee paid to the third party');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $file))->assertOk()->assertSee('data-third-party-fee', false);

    $data = ['action' => 'third_party', 'liaison_agency' => 'Great Wall Services', 'liaison_handed_at' => now()->toDateString(), 'liaison_fee_amount' => 2000];
    $this->post(route('visa.applications.liaison', $file), $data)->assertSessionHasErrors('receipt');
    $this->post(route('visa.applications.liaison', $file), $data + ['receipt' => UploadedFile::fake()->create('or.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();

    $file = $file->fresh();
    expect($file->liaison_agency)->toBe('Great Wall Services')->and((float) $file->liaison_fee_amount)->toBe(2000.0)
        ->and($file->lodged_at)->toBeNull()->and($file->documents()->where('remarks', 'Third party receipt')->count())->toBe(1)
        ->and($file->stageBlocker())->toBe('Enter the date the application was submitted.');
    $this->get(route('visa.applications.show', $file))->assertOk()->assertSee('Great Wall Services');
})->with(['China', 'United Arab Emirates']);

test('a third party payment waits for the client to pay in full', function () {
    $file = payerFile($this->agent, 'China', 'third_party', ['amount_paid' => 1000]);

    $this->actingAs($this->agent)->post(route('visa.applications.liaison', $file), [
        'action' => 'third_party', 'liaison_agency' => 'X', 'liaison_handed_at' => now()->toDateString(), 'liaison_fee_amount' => 2000, 'receipt' => UploadedFile::fake()->create('or.pdf', 20, 'application/pdf'),
    ])->assertSessionHas('error');
    expect($file->fresh()->liaison_handed_at)->toBeNull();
});

test('the client pays: Japan hands over the documents alone, and China only records the submission', function () {
    $japan = payerFile($this->agent, 'Japan', 'client', ['visa_fee' => 0, 'total_amount' => 3500, 'amount_paid' => 3500]);
    expect($japan->stageBlocker())->toBe('Record the hand-over to the liaison agency: the agency and the date.');
    $this->actingAs($this->agent)->get(route('visa.applications.show', $japan))->assertOk()->assertSee('data-client-pays', false)->assertDontSee('name="liaison_fee_amount"', false);
    $this->post(route('visa.applications.liaison', $japan), ['action' => 'handover', 'liaison_agency' => 'Nippon Agency', 'liaison_handed_at' => now()->toDateString()])->assertSessionHasNoErrors();
    expect($japan->fresh()->stageBlocker())->toBeNull()->and($japan->fresh()->liaison_fee_amount)->toBeNull();
    $this->get(route('visa.applications.show', $japan))->assertOk()->assertSee('Nippon Agency');

    expect(payerFile($this->agent, 'China', 'client')->stageBlocker())->toBe('Enter the date the application was submitted.');
});

test('who pays can be changed until the payment starts', function () {
    $this->seed(VisaPricingSeeder::class);
    $admin = User::factory()->create(['role' => 'admin']);
    $file = payerFile($admin, 'Korea', 'third_party');
    $data = ['service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'Korea', 'checklist_key' => 'korea_tourist', 'has_inviter' => '0', 'service_fee' => 3500, 'visa_fee' => 2000, 'amount_paid' => 5500];

    $this->actingAs($admin)->get(route('visa.applications.edit', $file))->assertOk()->assertSee('name="visa_payer"', false);
    $this->put(route('visa.applications.update', $file), $data + ['visa_payer' => 'amega'])->assertSessionHasNoErrors();
    expect($file->fresh()->visa_payer)->toBe('amega');

    $file->fresh()->forceFill(['visa_payout_status' => 'requested'])->save();
    $this->put(route('visa.applications.update', $file), $data + ['visa_payer' => 'client'])->assertSessionHasErrors('visa_payer');
    expect($file->fresh()->visa_payer)->toBe('amega');
});
