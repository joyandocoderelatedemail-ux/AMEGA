<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaPricingTier;
use App\Support\VisaPlaybook;
use Database\Seeders\VisaPricingSeeder;

/**
 * China, from the office's China Visa Application Process Flow and China Visa Document Checklist: its own steps, the
 * entry type, six checklists by passport and application type, six document statuses, and the portal tick-lists.
 */
function chinaFile(User $agent, string $status = 'pending', string $checklist = 'china_tourist'): VisaApplication
{
    $file = VisaApplication::withoutGlobalScopes()->forceCreate([
        'reference' => 'VSA-C'.random_int(1000, 9999), 'service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'China',
        'checklist_key' => $checklist, 'purpose' => 'tourist', 'entry_type' => 'double', 'status' => $status, 'currency' => 'PHP', 'service_fee' => 5000, 'visa_fee' => 4900,
        'total_amount' => 9900, 'amount_paid' => 9900, 'approval_status' => 'approved', 'created_by' => $agent->id, 'processing_speed' => 'regular',
    ]);
    $file->applicants()->create(['applicant_number' => 1, 'first_name' => 'Jane', 'last_name' => 'Tan', 'is_primary' => true]);

    return $file->fresh();
}

test('China walks its own steps and keeps the entry type', function () {
    $file = chinaFile(User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stepTitles())->toBe([
        'Initial Assessment', 'Visa Type, Passport & Application Type, Admin Approval', 'Payment & Service Agreement',
        'Document Submission & Monitoring', 'Draft Application, Client Review & Online Submission', 'Visa Center Submission', 'Visa Result & Passport Collection',
    ])
        ->and($file->flowEntryLabel())->toBe('Double entry')
        ->and($file->liaison())->toBeNull()
        ->and(array_values($file->documentStatuses()))->toBe(['Pending', 'Requested', 'Incomplete', 'Complete Documents', 'On Hold', 'For Verification']);
});

test('other flows keep their four document statuses', function () {
    $file = VisaApplication::withoutGlobalScopes()->forceCreate([
        'reference' => 'VSA-U1', 'service_type' => 'visit_visa', 'client_name' => 'A', 'destination_country' => 'United Arab Emirates',
        'status' => 'pending', 'currency' => 'PHP', 'created_by' => User::factory()->create()->id,
    ]);

    expect(array_keys($file->documentStatuses()))->toBe(['pending', 'complete', 'on_hold', 'for_verification']);
});

test('China has six checklists by passport, application type and purpose', function () {
    expect(collect(config('visa_checklists.China'))->map(fn ($variant) => $variant['label'])->all())->toBe([
        'china_tourist' => 'Tourist, Philippine passport, first-time',
        'china_tourist_reapply' => 'Tourist, Philippine passport, re-application',
        'china_foreign_tourist' => 'Tourist, foreign passport, first-time',
        'china_foreign_tourist_reapply' => 'Tourist, foreign passport, re-application',
        'china_business' => 'Business, Philippine passport',
        'china_foreign_business' => 'Business, foreign passport',
    ]);
});

test('a new China file needs the entry type, and saves it', function () {
    $this->seed(VisaPricingSeeder::class);
    $officer = User::factory()->create(['role' => 'visa_assistance']);
    $data = ['service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'China', 'checklist_key' => 'china_tourist', 'has_inviter' => '0', 'service_fee' => 5000];

    $this->actingAs($officer)->post('/visa-assistance/applications', $data)->assertSessionHasErrors('entry_type');
    $this->actingAs($officer)->post('/visa-assistance/applications', $data + ['entry_type' => 'multiple', 'form_china' => ['phone' => '09171234567']])->assertSessionHasNoErrors();

    expect(VisaApplication::withoutGlobalScopes()->where('destination_country', 'China')->value('entry_type'))->toBe('multiple');
});

test('the drafting and visa centre steps are ticked off, with the China visa centre links', function () {
    expect(collect(VisaPlaybook::links('China', 'drafting'))->pluck('url')->all())->toBe(['https://www.visaforchina.cn/MNL4_EN/']);

    $file = chinaFile(User::factory()->create(['role' => 'visa_assistance']), 'drafting');
    expect($file->stageTasks())->toHaveKeys(['draft_prepared', 'client_confirmed', 'uploaded_submitted', 'portal_certified'])
        ->and($file->stageBlocker())->toContain('China visa application prepared');
});

test('China is offered again on new files, and the database update can be undone', function () {
    $this->seed(VisaPricingSeeder::class);
    VisaPricingTier::where('service_type', 'visit_visa')->where('country', 'China')->update(['is_active' => false]);

    $migration = require database_path('migrations/2026_12_11_170000_offer_china_as_a_destination_again.php');
    $migration->up();
    expect(VisaPricingTier::destinationRates()->pluck('country')->all())->toContain('China')->not->toContain('United Kingdom');

    $migration->down();
    expect(VisaPricingTier::destinationRates()->pluck('country')->all())->not->toContain('China');
});
