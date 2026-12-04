<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DocumentStorage;
use App\Support\Schengen;
use App\Support\VisaChecklist;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * The Schengen flow (config/visa_flows.php, the office's general Schengen process, December 2026) and the per-country
 * checklists, starting with the Netherlands.
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

function schengenFile($test, User $agent, string $checklist = 'netherlands_tourist'): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Mia Santos', 'client_email' => 'mia@example.com',
        'destination_country' => 'Netherlands (Schengen)', 'checklist_key' => $checklist, 'has_inviter' => 0,
        'processing_speed' => 'regular', 'service_fee' => 6000,
        'form_schengen' => ['phone' => '0917 000 0000'],
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

test('a Schengen file walks the Schengen steps: documents before payment, and an appearance at the visa center', function () {
    User::factory()->create(['role' => 'admin']);
    $file = schengenFile($this, User::factory()->create(['role' => 'visa_assistance']));

    expect($file->stages())->toBe(['pending', 'requirements', 'agreement', 'drafting', 'lodged', 'result'])
        ->and($file->stepTitles())->toBe([
            'Visa Type & Main Destination', 'Initial Assessment & Admin Approval', 'Document Checklist & Tracking',
            'Registration & Payment', 'Form Preparation & Client Review', 'Appointment, Final Preparation & Submission',
            'Monitoring & Visa Decision',
        ])
        ->and($file->flowRule('pays_visa_fee'))->toBeNull()
        ->and($file->needsAppearance())->toBeTrue()
        ->and(array_keys($file->stageTasks()))->toBe(['country_identified', 'background_assessed', 'history_checked', 'insurance_arranged']);
});

test('the Netherlands has its six checklists from the office sheet, named after the country', function () {
    $schengen = collect(VisaChecklist::variants('Netherlands (Schengen)'));

    expect($schengen->keys()->all())->toBe(['netherlands_tourist', 'netherlands_tourist_sponsored', 'netherlands_visit_relatives',
        'netherlands_visit_relatives_sponsored', 'netherlands_business', 'netherlands_mvv'])
        ->and($schengen['netherlands_tourist']['label'])->toBe('Tourist – Self-Funded')
        ->and($schengen['netherlands_business']['purpose'])->toBe('business');

    $rows = fn (string $key, string $section) => collect(collect(VisaChecklist::find('Netherlands (Schengen)', $key)['sections'])->firstWhere('key', $section)['rows'] ?? [])->pluck('label');
    expect($rows('netherlands_tourist', 'sponsor')->all())->toBe([])
        ->and($rows('netherlands_tourist', 'applicant')->implode(' '))->toContain('EUR 30,000')
        ->and($rows('netherlands_visit_relatives', 'sponsor'))->toContain("Host's contact information")
        ->and($rows('netherlands_business', 'sponsor'))->toContain('Netherlands company: Official Invitation Letter')
        ->and($rows('netherlands_mvv', 'minor'))->toContain('Proof of parent-child relationship');
});

test('Germany, Switzerland, France, Italy and Sweden each have the six categories, with no row twice in a list', function () {
    foreach (['Germany', 'Switzerland', 'France', 'Italy', 'Sweden'] as $name) {
        $country = strtolower($name);
        $visiting = $country === 'germany' ? 'germany_visit_relative' : "{$country}_visit_relatives";
        expect(array_keys(VisaChecklist::variants("$name (Schengen)")))->toBe(["{$country}_tourist", "{$country}_tourist_sponsored", $visiting,
            "{$country}_visit_relatives_sponsored", "{$country}_business", "{$country}_long_term"]);
    }

    foreach (Schengen::destinations() as $destination) {
        foreach (VisaChecklist::variants($destination) as $key => $list) {
            foreach ($list['sections'] as $section) {
                $ids = array_column($section['rows'], 'id');
                expect($ids)->toBe(array_values(array_unique($ids)), "$key {$section['key']} repeats a row");
            }
        }
    }

    $rows = fn (string $key, string $section) => collect(collect(VisaChecklist::findByKey($key)[1]['sections'])->firstWhere('key', $section)['rows'] ?? []);
    expect($rows('germany_tourist_sponsored', 'sponsor')->pluck('label')->implode(' '))->toContain('Verpflichtungserklärung')
        ->and($rows('france_visit_relatives', 'sponsor')->pluck('label')->implode(' '))->toContain("Attestation d'accueil")
        ->and($rows('italy_long_term', 'minor')->pluck('label'))->toContain('DSWD travel clearance, when applicable')
        // Own funds are required self-funded and optional when sponsored.
        ->and($rows('sweden_tourist', 'applicant')->firstWhere('id', 'bank_certificate'))->not->toHaveKey('optional')
        ->and($rows('sweden_tourist_sponsored', 'applicant')->firstWhere('id', 'bank_certificate')['optional'])->toBeTrue();
});

test('each Schengen country is its own destination in the Country list, sharing the one Schengen flow and price', function () {
    $agent = User::factory()->create(['role' => 'visa_assistance']);
    $html = $this->actingAs($agent)->get(route('visa.visit.file'))->assertOk()->getContent();

    expect($html)->toContain('Netherlands (Schengen)')->toContain('Sweden (Schengen)')
        ->not->toContain('"country":"Schengen (Europe)"');

    $file = schengenFile($this, $agent, 'netherlands_business');
    expect($file->destination_country)->toBe('Netherlands (Schengen)')
        ->and($file->stepTitles()[0])->toBe('Visa Type & Main Destination')
        ->and($file->checklist()['label'])->toBe('Business – Short-Stay')
        ->and(VisaChecklist::title($file->destination_country, $file->checklist()))->toBe('NETHERLANDS BUSINESS – SHORT-STAY VISA CHECKLIST');

    // Another country's list is refused, and the whole region is no longer offered for a new file.
    $this->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'X', 'destination_country' => 'Netherlands (Schengen)', 'checklist_key' => 'france_tourist', 'has_inviter' => 0, 'service_fee' => 7000,
    ])->assertSessionHasErrors('checklist_key');
    $this->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'X', 'destination_country' => 'Schengen (Europe)', 'purpose' => 'tourist', 'service_fee' => 7000,
    ])->assertSessionHasErrors('destination_country');

    // A file opened on the region before keeps its list.
    $old = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'Schengen (Europe)', 'checklist_key' => 'italy_tourist']);
    expect($old->checklist()['label'])->toBe('Tourist – Self-Funded');
});

test('a long-term Schengen visa follows the national process, not the short-stay Schengen steps', function () {
    $file = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'Italy (Schengen)', 'checklist_key' => 'italy_long_term', 'status' => 'pending']);
    $shortStay = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'Italy (Schengen)', 'checklist_key' => 'italy_tourist', 'status' => 'pending']);

    expect($file->flowKey())->toBe('Schengen National Visa')
        ->and($file->stepTitles()[4])->toBe('National Application & Prior Authorization')
        ->and(array_keys($file->stageTasks()))->toBe(['authority_confirmed', 'eligibility_checked'])
        ->and($file->needsAppearance())->toBeTrue()
        ->and($shortStay->stepTitles()[4])->toBe('Form Preparation & Client Review')
        ->and(array_keys($shortStay->stageTasks()))->toContain('country_identified');

    foreach (Schengen::destinations() as $destination) {
        $longTerm = collect(VisaChecklist::variants($destination))->filter(fn ($list) => ($list['flow'] ?? null) === 'Schengen National Visa');
        expect($longTerm)->toHaveCount(1, "$destination has one long-term type on the national flow");
    }
});
