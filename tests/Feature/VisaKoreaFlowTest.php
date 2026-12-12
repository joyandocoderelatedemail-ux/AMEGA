<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaPricingTier;
use App\Support\VisaPlaybook;
use Database\Seeders\VisaPricingSeeder;

/**
 * South Korea, from the office's Step-by-Step Guide and Flow & Checklist: its own steps, five sub-category checklists,
 * the document verification status, the KVAC forms and the Korea Visa Portal, and the liaison agency hand-over.
 */
function koreaFile(User $agent, string $status = 'pending', string $checklist = 'korea_tourist'): VisaApplication
{
    $file = VisaApplication::withoutGlobalScopes()->forceCreate([
        'reference' => 'VSA-K'.random_int(1000, 9999), 'service_type' => 'visit_visa', 'client_name' => 'Jane Tan', 'destination_country' => 'Korea',
        'checklist_key' => $checklist, 'purpose' => 'tourist', 'status' => $status, 'currency' => 'PHP', 'service_fee' => 2000, 'visa_fee' => 1500,
        'total_amount' => 3500, 'amount_paid' => 3500, 'approval_status' => 'approved', 'created_by' => $agent->id, 'processing_speed' => 'regular',
    ]);
    $file->applicants()->create(['applicant_number' => 1, 'first_name' => 'Jane', 'last_name' => 'Tan', 'is_primary' => true]);

    return $file->fresh();
}

test('Korea walks its own steps, ending with the hand-over and Awaiting Results', function () {
    $file = koreaFile(User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stepTitles())->toBe([
        'Initial Assessment', 'Sub-Category & Sponsorship, Admin Approval', 'Payment & Service Agreement',
        'Application Forms & Documents', 'Requirement Verification', 'Hand-over to Liaison Agency', 'Awaiting Results',
    ])
        ->and($file->liaison())->not->toBeNull()
        ->and($file->flowRule('document_statuses'))->toBeTrue()
        ->and(VisaApplication::appearanceDefaultFor('Korea'))->toBeFalse()->and(VisaApplication::biometricsDefaultFor('Korea'))->toBeFalse();
});

test('Korea has the five sub-category checklists from the office sheet', function () {
    $variants = collect(config('visa_checklists.Korea'))->map(fn ($variant) => $variant['label'])->all();

    expect($variants)->toBe([
        'korea_tourist' => 'Self-Funded Tourist (C-3-9)',
        'korea_boyfriend' => 'Sponsored by Korean Boyfriend (C-3-9)',
        'korea_business' => 'Self-Employed / Business Owner',
        'korea_family' => 'Visiting Family (C-3-1 / F-1)',
        'korea_senior' => 'Senior Citizen',
    ]);
});

test('the KVAC forms and the Korea Visa Portal show as buttons, with the tick-lists', function () {
    expect(collect(VisaPlaybook::links('Korea', 'requirements'))->pluck('url')->all())->toBe(['https://visaforkorea-mn.com/upload/Application%20Form_DPCF_KVAC2024_3.pdf'])
        ->and(collect(VisaPlaybook::links('Korea', 'result'))->pluck('url')->all())->toBe(['https://www.visa.go.kr/openPage.do?MENU_ID=10301']);

    $file = koreaFile(User::factory()->create(['role' => 'visa_assistance']), 'drafting');
    expect($file->stageTasks())->toHaveKeys(['cross_checked', 'fees_settled'])
        ->and($file->stageBlocker())->toContain('Names, passport numbers, travel dates and sponsor details cross-checked');
});

test('Korea is offered again on new files, and the database update can be undone', function () {
    $this->seed(VisaPricingSeeder::class);
    VisaPricingTier::where('service_type', 'visit_visa')->where('country', 'Korea')->update(['is_active' => false]);

    $migration = require database_path('migrations/2026_12_11_160000_offer_korea_as_a_destination_again.php');
    $migration->up();
    expect(VisaPricingTier::destinationRates()->pluck('country')->all())->toContain('Korea')->not->toContain('United Kingdom');

    $migration->down();
    expect(VisaPricingTier::destinationRates()->pluck('country')->all())->not->toContain('Korea');
});
