<?php

use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaPricingTier;
use App\Support\AdminNotifications;
use App\Support\DocumentStorage;
use App\Support\TicketNotifications;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * The UAE's own visa flow (config/visa_flows.php, the office's UAE workflow and checklist): its stages and steps, the
 * Tourist and Visiting Relatives checklists, the 30/60-day duration, the documents status, and the visa fee AMEGA pays
 * out after its own admin approval (the client's payment being approved first, as for every file).
 */
beforeEach(function () {
    Notification::fake();
    Storage::fake(DocumentStorage::diskName());
});

/** A UAE file opened by a visa agent (PHP 3,500 service + 6,500 visa, a 30-day tourist visa). */
function uaeFile($test, User $agent, array $overrides = []): VisaApplication
{
    $test->actingAs($agent)->post(route('visa.applications.store'), $overrides + [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'client_email' => 'rosa@example.com',
        'destination_country' => 'United Arab Emirates', 'checklist_key' => 'uae_tourist', 'visa_duration_days' => 30, 'has_inviter' => 1,
        'processing_speed' => 'regular', 'service_fee' => 3500, 'visa_fee' => 6500,
    ])->assertSessionHasNoErrors();

    return VisaApplication::latest('id')->firstOrFail();
}

function uaeAgent(): User
{
    return User::factory()->create(['role' => 'visa_assistance']);
}

test('a UAE file walks the UAE steps, while other countries keep the standard ones', function () {
    User::factory()->create(['role' => 'admin']);
    $file = uaeFile($this, uaeAgent());

    expect($file->stages())->toBe(['pending', 'agreement', 'requirements', 'lodged', 'result'])
        ->and($file->stepTitles())->toHaveCount(6)
        ->and($file->stepTitles()[4])->toBe('Document Review, Visa Payment & Submission')
        ->and($file->status_label)->toBe('Visa Type, Duration & Admin Approval')
        ->and($file->visa_duration_days)->toBe(30)
        ->and($file->has_inviter)->toBeTrue()
        ->and($file->needsAppearance())->toBeFalse()
        ->and((float) $file->total_amount)->toBe(10000.0);

    $japan = new VisaApplication(['service_type' => 'visit_visa', 'destination_country' => 'Japan']);
    expect($japan->stages())->toContain('drafting')->and($japan->stepTitles())->toHaveCount(7);
});

test('the UAE asks for the visa duration, and offers the Tourist and Visiting Relatives checklists', function () {
    User::factory()->create(['role' => 'admin']);
    $agent = uaeAgent();

    $this->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'destination_country' => 'United Arab Emirates',
        'checklist_key' => 'uae_tourist', 'service_fee' => 3500, 'visa_fee' => 6500,
    ])->assertSessionHasErrors('visa_duration_days');

    // The UAE asks whether the client has an inviter; other destinations do not.
    $this->actingAs($agent)->post(route('visa.applications.store'), [
        'service_type' => 'visit_visa', 'client_name' => 'Rosa Diaz', 'destination_country' => 'United Arab Emirates',
        'checklist_key' => 'uae_tourist', 'visa_duration_days' => 30, 'service_fee' => 3500, 'visa_fee' => 6500,
    ])->assertSessionHasErrors('has_inviter');

    $variants = config('visa_checklists')['United Arab Emirates'];
    $sponsor = fn (string $key) => collect($variants[$key]['sections'])->firstWhere('key', 'sponsor')['rows'];
    expect(array_keys($variants))->toBe(['uae_tourist', 'uae_visit_relatives'])
        ->and($sponsor('uae_tourist'))->toBe([])
        ->and(array_column($sponsor('uae_visit_relatives'), 'label'))->toContain('Ejari / Contract of Lease', 'Emirates ID copy');

    $this->actingAs($agent)->get(route('visa.visit.file'))->assertOk()->assertSee('name="visa_duration_days"', false)->assertSee('60 days')
        ->assertSee('Does the client have an inviter?')->assertSee('Ejari / Contract of Lease')->assertSee('clear scanned copies');
});

test('the client pays after the first approval; AMEGA pays the visa fee after a second one, then submits', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = uaeAgent();
    $file = uaeFile($this, $agent);

    // Approval 1: the file, before the cashier takes the client's payment.
    expect($file->isAwaitingApproval())->toBeTrue();
    $this->actingAs($admin)->post(route('admin.visa-approvals.approve', ['file', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $this->actingAs($agent)->post(route('visa.applications.advance', $file))->assertSessionHas('success');

    // Payment & Agreement: signed, and the client pays the visa fee and the service fee at the cashier.
    $this->actingAs($agent)->post(route('visa.applications.stage', $file));
    $this->actingAs(User::factory()->create(['role' => 'cashier']))->post(route('cashier.visa.store', $file->id), [
        'amount' => 10000, 'method' => 'cash', 'reference' => 'OR-1', 'cashier_acknowledged' => 1,
    ])->assertSessionHas('success');
    $this->actingAs($agent)->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('requirements');

    // Document Collection moves on only at Complete Documents.
    $this->actingAs($agent)->post(route('visa.applications.stage', $file), ['action' => 'acknowledged']);
    $this->actingAs($agent)->post(route('visa.applications.stage', $file), ['action' => 'documents_status', 'documents_status' => 'on_hold']);
    $this->actingAs($agent)->post(route('visa.applications.advance', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'on hold'));
    $this->actingAs($agent)->post(route('visa.applications.stage', $file), ['action' => 'documents_status', 'documents_status' => 'complete']);
    $this->actingAs($agent)->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('lodged');

    // Nothing is submitted before the visa fee is paid; the payout waits for approval 2.
    $this->actingAs($agent)->post(route('visa.applications.stage', $file), ['lodged_at' => today()->toDateString()])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'Pay the visa fee first'));
    $this->actingAs($agent)->post(route('visa.applications.visa-payout.request', $file))->assertSessionHas('success');
    expect($file->fresh())->visa_payout_status->toBe('requested')->and((float) $file->fresh()->visa_payout_amount)->toBe(6500.0);
    $cashier = User::factory()->create(['role' => 'cashier']);
    $payout = fn (array $form) => $this->actingAs($agent)->post(route('visa.applications.visa-payout.record', $file), $form);
    // Not approved yet: the agent cannot record it.
    $payout(['visa_paid_out_at' => today()->toDateString(), 'visa_payout_reference' => 'X'])->assertSessionHas('error');

    $this->actingAs($admin)->get(route('admin.visa-approvals.index'))->assertOk()->assertSee('Visa fee payment')->assertSee('Pay the visa fee of PHP 6,500.00');
    // It counts on the admin's Visa Approvals badge and bell, as a file waiting for approval does.
    expect(AdminNotifications::for($admin)['visa_approvals'])->toBe(1);
    // The admin can approve or return it from the file's preview; the agent who asked cannot.
    $preview = route('visa.applications.show', [$file, 'preview' => 1]);
    $this->actingAs($agent)->get($preview)->assertOk()->assertDontSee('data-payout-approval', false);
    $this->actingAs($admin)->get($preview)->assertOk()->assertSee('Visa fee payment: PHP 6,500.00')->assertSee('Approve payment')
        ->assertSee('action="'.route('admin.visa-approvals.approve', ['payout', $file->id]).'"', false)->assertSee('action="'.route('admin.visa-approvals.reject', ['payout', $file->id]).'"', false);

    $this->actingAs($admin)->post(route('admin.visa-approvals.approve', ['payout', $file->id]))->assertSessionHasErrors('admin_acknowledged');
    $this->actingAs($admin)->post(route('admin.visa-approvals.approve', ['payout', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $this->get($preview)->assertOk()->assertDontSee('data-payout-approval', false);
    expect(AdminNotifications::for($admin)['visa_approvals'])->toBe(0);

    // Approved, the agent pays it and records it on the file; the cashier has no part in it.
    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertSee('Approved: pay it and record it')->assertSee('Record visa fee payment');
    $this->actingAs($cashier)->get(route('cashier.visa.index'))->assertOk()->assertDontSee('Visa fees to pay out');
    $this->get(route('cashier.visa.show', $file->id))->assertOk()->assertDontSee('Visa fee payout')->assertDontSee('Record visa fee payment');
    $this->post(route('visa.applications.visa-payout.record', $file), ['visa_payout_reference' => 'X']);
    expect(TicketNotifications::waitingForCashier()['visa'])->toBe(0)->and($file->fresh()->visa_paid_out_at)->toBeNull();

    // The receipt and the acknowledgement are needed; then the submission is recorded.
    $payout(['visa_paid_out_at' => today()->toDateString(), 'visa_payout_reference' => 'UAE-778', 'payout_acknowledged' => 1])->assertSessionHasErrors('receipt');
    $payout(['visa_paid_out_at' => today()->toDateString(), 'visa_payout_reference' => 'UAE-778', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 80, 'application/pdf')])
        ->assertSessionHasErrors('payout_acknowledged');
    $payout([
        'visa_paid_out_at' => today()->toDateString(), 'visa_payout_reference' => 'UAE-778', 'payout_acknowledged' => 1,
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 80, 'application/pdf'),
    ])->assertSessionHas('success');
    expect($file->fresh()->documents()->where('document_type', 'visa_fee_receipt')->count())->toBe(1)->and($file->fresh()->visa_payout_reference)->toBe('UAE-778');
    $payout(['visa_payout_reference' => 'AGAIN'])->assertSessionHas('error', fn ($m) => str_contains($m, 'already recorded'));

    $this->actingAs($agent)->post(route('visa.applications.stage', $file), ['lodged_at' => today()->toDateString()])->assertSessionHas('success');
    $this->actingAs($agent)->post(route('visa.applications.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('result');
});

test('the visa fee is asked for only once the client has paid in full, and nobody approves their own request', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $other = User::factory()->create(['role' => 'admin']);
    $file = uaeFile($this, uaeAgent());
    $file->forceFill(['approval_status' => VisaApplication::APPROVAL_APPROVED, 'status' => 'lodged'])->save();

    $this->actingAs($admin)->post(route('visa.applications.visa-payout.request', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'pay in full'));

    $file->forceFill(['amount_paid' => 10000])->save();
    $this->actingAs($admin)->post(route('visa.applications.visa-payout.request', $file))->assertSessionHas('success');
    $this->get(route('visa.applications.show', [$file, 'preview' => 1]))->assertSee('another approver must approve it')->assertDontSee('Approve payment');
    $this->actingAs($admin)->post(route('admin.visa-approvals.approve', ['payout', $file->id]), ['admin_acknowledged' => 1])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'yourself'));

    // Returned with a note: the agent sees it and may ask again.
    $this->actingAs($other)->post(route('admin.visa-approvals.reject', ['payout', $file->id]), ['review_note' => 'Wrong amount'])->assertSessionHas('success');
    expect($file->fresh())->visa_payout_status->toBe('returned')->visa_payout_note->toBe('Wrong amount');
    $this->actingAs($admin)->get(route('visa.applications.show', $file))->assertSee('Returned: Wrong amount');
    $this->actingAs($admin)->post(route('visa.applications.visa-payout.request', $file))->assertSessionHas('success');
});

test('the Dubai price and files become the United Arab Emirates, with a 60-day price, once', function () {
    $migration = require base_path('database/migrations/2026_11_26_160100_rename_dubai_visa_to_united_arab_emirates.php');
    $migration->up(); // already priced under the new name: nothing is added twice
    expect(VisaPricingTier::where('country', 'United Arab Emirates')->count())->toBe(2);

    // The live database: one "Dubai" row, edited by an admin, and a file filed under it.
    VisaPricingTier::where('country', 'United Arab Emirates')->delete();
    VisaPricingTier::create(['service_type' => 'visit_visa', 'label' => 'Visit Visa — Dubai', 'country' => 'Dubai', 'amount' => 11000, 'service_fee' => 4000, 'visa_fee' => 7000, 'currency' => 'PHP', 'is_active' => true, 'needs_review' => false, 'sort_order' => 17]);
    $file = VisaApplication::withoutGlobalScopes()->create(['reference' => 'VA-T', 'service_type' => 'visit_visa', 'status' => 'pending', 'client_name' => 'X', 'destination_country' => 'Dubai']);
    $migration->up();

    $rows = VisaPricingTier::where('country', 'United Arab Emirates')->orderBy('id')->get();
    expect($rows->pluck('label')->all())->toBe(['Visit Visa — United Arab Emirates (30 days)', 'Visit Visa — United Arab Emirates (60 days)'])
        ->and((float) $rows[1]->visa_fee)->toBe(7000.0)
        ->and($file->fresh()->destination_country)->toBe('United Arab Emirates')
        ->and(VisaPricingTier::forDuration('United Arab Emirates', 60)?->id)->toBe($rows[1]->id);
});

test('Step 2 takes the signed agreement as several pages at once, listed in order', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = uaeAgent();
    $file = uaeFile($this, $agent);
    $this->actingAs($admin)->post(route('admin.visa-approvals.approve', ['file', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $file->forceFill(['status' => 'agreement'])->save();

    $this->actingAs($agent)->get(route('visa.applications.show', $file))->assertOk()
        ->assertSee('Signed agreement (scan of every page)')->assertSee('name="files[]" multiple', false);

    $this->post(route('visa.documents.store', $file), [
        'document_type' => 'signed_agreement',
        'files' => [UploadedFile::fake()->image('page-1.jpg'), UploadedFile::fake()->image('page-2.jpg'), UploadedFile::fake()->create('page-3.pdf', 50, 'application/pdf')],
    ])->assertSessionHasNoErrors()->assertSessionHas('success', '3 files filed.');

    $pages = $file->documents()->where('document_type', 'signed_agreement')->orderBy('id')->get();
    expect($pages)->toHaveCount(3)->and($pages->pluck('original_name')->all())->toBe(['page-1.jpg', 'page-2.jpg', 'page-3.pdf']);
    foreach ($pages as $page) {
        Storage::disk(DocumentStorage::diskName())->assertExists($page->file_path);
    }

    $this->get(route('visa.applications.show', $file))->assertSeeInOrder(['Page 1', 'page-1.jpg', 'Page 2', 'page-2.jpg', 'Page 3', 'page-3.pdf'])->assertSee('Upload more pages');

    // Only scans and PDFs, and at least one file.
    $this->post(route('visa.documents.store', $file), ['document_type' => 'signed_agreement', 'files' => [UploadedFile::fake()->create('notes.docx', 10)]])
        ->assertSessionHasErrors('files.0');
    $this->post(route('visa.documents.store', $file), ['document_type' => 'signed_agreement'])->assertSessionHasErrors('files');
    expect($file->documents()->where('document_type', 'signed_agreement')->count())->toBe(3);
});
