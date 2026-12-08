<?php

use App\Models\SrrvApplication;
use App\Models\SrrvServiceRequest;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * SRRV Termination of Membership (PRA-SD-FORM-0008) and Conversion into Active Investment
 * (PRA-SD-FORM-0010): the PRA checklist for the details given, the termination fees, the conversion
 * rules, the stages, approval and the printed checklist.
 */
function termination(array $details = [], array $checklist = []): array
{
    return [
        'type' => 'termination', 'retiree_name' => 'John Smith', 'retiree_email' => 'john@example.com', 'srrv_card_number' => 'M0012345', 'visa_class' => 'classic',
        'details' => $details + ['reason' => 'voluntary', 'members' => 2, 'with_downgrading' => 1, 'withdraw_deposit' => 0, 'tax_free_importation' => 0, 'via_representative' => 0],
        'checklist' => $checklist,
    ];
}

test('the dashboard cards open Termination and Conversion', function () {
    $officer = User::factory()->create(['role' => 'srrv']);

    $html = $this->actingAs($officer)->get(route('srrv.dashboard'))->assertOk()->getContent();
    expect($html)->toContain('href="'.route('srrv.services', 'termination').'"')
        ->toContain('href="'.route('srrv.services', 'conversion').'"')
        ->not->toContain('Coming soon');

    $this->actingAs($officer)->get(route('srrv.services', 'termination'))->assertOk()->assertSee('No SRRV Termination of Membership transactions yet.');
    $this->actingAs($officer)->get(route('srrv.requests.create', ['type' => 'termination']))->assertOk()
        ->assertSee('SRRV Cancellation Service Request Form')->assertSee('Official Receipt of the PRA fees')->assertSee('Notarized Affidavit of Quitclaim and Release');
    $this->actingAs($officer)->get(route('srrv.requests.create', ['type' => 'conversion']))->assertOk()
        ->assertSee('Deed of Undertaking');
    $this->actingAs($officer)->get(route('srrv.requests.create', ['type' => 'other']))->assertNotFound();
});

test('a termination keeps only the requirements that apply, works out the fees, and moves on once all is in and paid', function () {
    $officer = User::factory()->create(['role' => 'srrv']);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($officer)->post(route('srrv.requests.store'), termination([], ['service_request_form', 'death_certificate']))->assertRedirect();
    $file = SrrvServiceRequest::withoutGlobalScopes()->firstOrFail();

    // Downgrading, 2 members: US$20 + PHP 5,520 each. The death certificate does not apply to a voluntary termination.
    expect((float) $file->fee_usd)->toBe(40.0)->and((float) $file->fee_php)->toBe(11040.0)
        ->and($file->checklist)->toBe(['service_request_form'])
        ->and($file->approval_status)->toBe('pending')
        ->and($file->missingRequirements())->toContain('Valid (unexpired) passport, for the downgrading of the visa')
        ->not->toContain('Death Certificate')->not->toContain('Proof of planned departure (e.g. flight ticket)');

    // Waiting for approval, then the documents, then the fees.
    $this->actingAs($officer)->post(route('srrv.requests.advance', $file))->assertSessionHas('error');
    $this->actingAs($admin)->post(route('admin.srrv-approvals.approve', ['request', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');
    $this->actingAs($officer)->post(route('srrv.requests.advance', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'Still needed'));

    $this->actingAs($officer)->put(route('srrv.requests.update', $file), termination([], ['service_request_form', 'official_receipt', 'passport_with_srrv', 'pra_id_cards', 'valid_passport']));
    $file->refresh();
    $this->actingAs($admin)->post(route('admin.srrv-approvals.approve', ['request', $file->id]), ['admin_acknowledged' => 1]);
    $this->actingAs($officer)->post(route('srrv.requests.advance', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'fees must be fully paid'));

    // The cashier takes the fees, each currency on its own.
    $pay = fn (string $applyTo, float $amount) => $this->actingAs($admin)->post(route('cashier.srrv.requests.store', $file->id), [
        'apply_to' => $applyTo, 'amount' => $amount, 'method' => 'cash', 'reference' => 'OR-1', 'cashier_acknowledged' => 1,
    ]);
    $pay('fee', 40)->assertSessionHas('success');
    $pay('service', 11040)->assertSessionHas('success');
    expect($file->fresh()->payments()->count())->toBe(2);
    $this->actingAs($officer)->post(route('srrv.requests.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('fees_paid');

    foreach (['submitted', 'processing', 'implemented', 'completed'] as $stage) {
        $this->actingAs($officer)->post(route('srrv.requests.advance', $file));
        expect($file->fresh()->status)->toBe($stage);
    }
    expect($file->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($officer)->get(route('srrv.requests.print', $file))->assertOk()
        ->assertSee('CHECKLIST OF DOCUMENTARY REQUIREMENTS FOR TERMINATION OF MEMBERSHIP')->assertSee('PRA-SD-FORM-0008')->assertSee('$ 40.00', false)->assertSee('11,040.00');
});

test('a withdrawal after the principal died asks for the estate papers and the bank details', function () {
    $requirements = SrrvServiceRequest::requirementsFor('termination', ['reason' => 'death', 'withdraw_deposit' => true, 'estate' => 'intestate']);
    $applies = collect($requirements)->filter(fn ($item) => $item[2])->keys()->all();

    expect($applies)->toContain('death_certificate', 'claimant_ids', 'estate_tax', 'proof_of_relationship', 'self_adjudication', 'affidavit_of_publication', 'quitclaim')
        ->not->toContain('letters_testamentary', 'proof_of_incapacity');

    $officer = User::factory()->create(['role' => 'srrv']);
    $this->actingAs($officer)->post(route('srrv.requests.store'), termination(['reason' => 'death', 'withdraw_deposit' => 1]))
        ->assertSessionHasErrors(['details.bank_account_name', 'details.bank_account_number', 'details.bank_name']);
});

test('a conversion follows the PRA rules: Classic, US$50,000, 25 years, 30 days after the SRRV, then the ocular inspection', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $all = array_keys(SrrvServiceRequest::requirementsFor('conversion', []));
    $docs = array_values(array_diff($all, ['spa', 'representative_id']));
    $form = fn (array $details) => [
        'type' => 'conversion', 'retiree_name' => 'Mary Jones', 'visa_class' => 'classic', 'checklist' => $docs,
        'details' => $details + ['property_address' => 'Unit 5, Clark', 'sublessor_name' => 'Clark Homes Inc.'],
    ];

    $this->actingAs($admin)->post(route('srrv.requests.store'), $form(['sublease_amount' => 40000, 'sublease_years' => 20, 'srrv_issued_on' => now()->subDays(10)->toDateString()]))->assertRedirect();
    $file = SrrvServiceRequest::firstOrFail();
    expect($file->approval_status)->toBe('approved'); // the only approver's own save

    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'US$50,000') && str_contains($m, '25 years') && str_contains($m, '30 days'));

    $this->actingAs($admin)->put(route('srrv.requests.update', $file), $form(['sublease_amount' => 60000, 'sublease_years' => 25, 'srrv_issued_on' => now()->subDays(45)->toDateString()]));
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('success');
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file));
    expect($file->fresh()->status)->toBe('ocular_inspection');
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('error', 'Record the date of the ocular inspection first.');
});

test('the desk permissions apply: Open alone cannot start a request; files stay private', function () {
    $viewer = User::factory()->create(['role' => 'agent']);
    $viewer->forceFill(['permissions' => ['srrv.view']])->save();
    $this->actingAs($viewer->refresh())->get(route('srrv.requests.create', ['type' => 'termination']))->assertSessionHas('error');

    $mine = User::factory()->create(['role' => 'srrv']);
    $other = User::factory()->create(['role' => 'srrv']);
    $this->actingAs($mine)->post(route('srrv.requests.store'), termination());
    $file = SrrvServiceRequest::withoutGlobalScopes()->firstOrFail();
    $this->actingAs($other)->get(route('srrv.requests.show', $file))->assertNotFound();
    $this->actingAs($mine)->get(route('srrv.requests.show', $file))->assertOk();
});

test('the desk dashboard keeps only the counts and recent files; the blank PRA forms are in the top bar', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'srrv']))->get(route('srrv.dashboard'))->assertOk()->getContent();

    $page = Str::after($html, '<main');
    expect($page)->not->toContain('Jobs &amp; Pipelines')->not->toContain('Published Fees')->not->toContain('Recent Renewals')
        ->not->toContain('New SRRV Application')->not->toContain('Blank PRA Forms')->not->toContain('Annual Renewal');
    expect($html)
        ->toContain('Blank PRA Forms')
        ->toContain('href="'.route('srrv.forms.blank', 'application').'" role="menuitem"  target="_blank"');
});

/** A long-term lease conversion (PRA-SD-FORM-0002) with every requirement that applies ticked. */
function longTermLease(array $details = []): array
{
    $details += [
        'investment_type' => 'long_term_lease', 'property_address' => 'Lot 3, Balibago, Angeles City', 'property_name' => 'Villa Sol',
        'title_no' => 'TCT 123-456', 'lessor_name' => 'Ana Cruz', 'sublease_amount' => 60000, 'sublease_years' => 25,
        'srrv_issued_on' => now()->subDays(45)->toDateString(), 'old_scheme' => 1,
    ];
    $applies = array_keys(array_filter(SrrvServiceRequest::requirementsFor('conversion', $details), fn ($item) => $item[2]));

    return ['type' => 'conversion', 'retiree_name' => 'Mary Jones', 'srrv_card_number' => 'C0098765', 'visa_class' => 'courtesy',
        'details' => $details, 'checklist' => $applies];
}

test('a long-term lease has its own PRA checklist, takes a Courtesy deposit, and asks for the lessor', function () {
    $lease = SrrvServiceRequest::requirementsFor('conversion', ['investment_type' => 'long_term_lease', 'old_scheme' => true]);
    $applies = array_keys(array_filter($lease, fn ($item) => $item[2]));
    expect($applies)->toContain('lessor_deed', 'title_copy', 'tax_declaration', 'contract_of_lease', 'visitorial_fee_receipt')
        ->not->toContain('sublessor_deed', 'sublease_agreement');
    expect(array_keys(array_filter(SrrvServiceRequest::requirementsFor('conversion', []), fn ($item) => $item[2])))
        ->toContain('sublessor_deed')->not->toContain('lessor_deed', 'visitorial_fee_receipt');

    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->post(route('srrv.requests.store'), longTermLease(['lessor_name' => '']))->assertSessionHasErrors('details.lessor_name');

    $this->actingAs($admin)->post(route('srrv.requests.store'), longTermLease())->assertSessionHasNoErrors();
    $file = SrrvServiceRequest::firstOrFail();
    expect($file->investmentType())->toBe('long_term_lease')
        ->and(SrrvServiceRequest::conversionProblems($file->details, $file->visa_class))->toBe([]); // Courtesy is fine for a lease

    $this->actingAs($admin)->get(route('srrv.requests.print', $file))->assertOk()
        ->assertSee('PRA-SD-FORM-0002')->assertSee('Lessor&#039;s Deed of Undertaking', false)->assertDontSee('Sublessor');
});

test('conversion fees are typed in, and the file goes to the PRA only once they are paid', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->post(route('srrv.requests.store'), longTermLease([
        'visitorial_fee_usd' => 150, 'service_fee_php' => 25000, 'other_fees_php' => 3000, 'other_fees_note' => 'Notarial fees',
    ]));
    $file = SrrvServiceRequest::firstOrFail();

    expect((float) $file->fee_usd)->toBe(150.0)->and((float) $file->fee_php)->toBe(28000.0)->and($file->hasFees())->toBeTrue();
    $this->actingAs($admin)->get(route('srrv.requests.show', $file))->assertOk()
        ->assertSee('Visitorial fee (PRA)')->assertSee('AMEGA service fee and other costs')->assertSee('Notarial fees');

    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'fees must be fully paid'));
    foreach (['fee' => 150, 'service' => 28000] as $applyTo => $amount) {
        $this->actingAs($admin)->post(route('cashier.srrv.requests.store', $file->id), [
            'apply_to' => $applyTo, 'amount' => $amount, 'method' => 'cash', 'cashier_acknowledged' => 1,
        ])->assertSessionHas('success');
    }
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('submitted');

    // No fees entered: nothing to pay, as before.
    $this->actingAs($admin)->post(route('srrv.requests.store'), longTermLease());
    expect(SrrvServiceRequest::latest('id')->first()->hasFees())->toBeFalse();
});

test('a conversion an agent saves waits for the admin before it moves on or prints', function () {
    User::factory()->create(['role' => 'admin']);
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'srrv']);

    $this->actingAs($agent)->post(route('srrv.requests.store'), longTermLease());
    $file = SrrvServiceRequest::withoutGlobalScopes()->firstOrFail();
    expect($file->isAwaitingApproval())->toBeTrue();

    $this->actingAs($agent)->post(route('srrv.requests.advance', $file))->assertSessionHas('error');
    $this->actingAs($agent)->get(route('srrv.requests.request-form', $file))->assertRedirect(route('srrv.requests.show', $file));

    $this->actingAs($admin)->post(route('admin.srrv-approvals.approve', ['request', $file->id]), ['admin_acknowledged' => 1])->assertSessionHas('success');

    $this->actingAs($agent)->get(route('srrv.requests.request-form', $file))->assertOk()
        ->assertSee('INVESTMENT REQUEST FORM')->assertSee('PRA-SD-FORM-0013')->assertSee('Ana Cruz')->assertSee('TCT 123-456');
    $this->actingAs($agent)->post(route('srrv.requests.advance', $file))->assertSessionHas('success');
});

test('a termination charges what the PRA billed when typed, and waits for BI clearance after a derogatory hit', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $docs = ['service_request_form', 'official_receipt', 'passport_with_srrv', 'pra_id_cards', 'valid_passport'];

    // The Citizen's Charter rate (US$20 + PHP 4,020 a member with downgrading), typed over the form's.
    $this->actingAs($admin)->post(route('srrv.requests.store'), termination(['pra_fee_usd' => 40, 'bi_fee_php' => 8040, 'derogatory_hit' => 1], $docs));
    $file = SrrvServiceRequest::firstOrFail();
    expect((float) $file->fee_usd)->toBe(40.0)->and((float) $file->fee_php)->toBe(8040.0)
        ->and($file->missingRequirements())->toContain("Proof the retiree's name was cleared with the BI (not cleared on the derogatory check)");

    // The proof can come later: it holds the file only once it is with the BI.
    $file->forceFill(['status' => 'processing', 'checklist' => $docs])->save();
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('error', fn ($m) => str_contains($m, 'derogatory check'));

    $file->forceFill(['checklist' => [...$docs, 'bi_clearance']])->save();
    $this->actingAs($admin)->post(route('srrv.requests.advance', $file))->assertSessionHas('success');
    expect($file->fresh()->status)->toBe('implemented')->and($file->fresh()->status_label)->toBe('Cancellation Order Implemented');

    // Blank: the PRA rate, as before.
    $this->actingAs($admin)->post(route('srrv.requests.store'), termination());
    expect((float) SrrvServiceRequest::latest('id')->first()->fee_php)->toBe(11040.0);
});

test('a termination prints the PRA cancellation request form with the members, the downgrade and the bank account', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $retiree = SrrvApplication::withoutGlobalScopes()->create([
        'reference' => 'SRV-T-1', 'service_type' => 'new_application', 'visa_class' => 'classic', 'status' => 'released',
        'retiree_name' => 'John Smith', 'form_details' => ['spouse_name' => 'Jane Smith', 'child_1_name' => 'Tom Smith', 'home_address' => '1 High St, London'],
    ]);
    $this->actingAs($admin)->post(route('srrv.requests.store'), termination([
        'members' => 2, 'location' => 'philippines', 'withdraw_deposit' => 1,
        'bank_account_name' => 'John Smith', 'bank_account_number' => '0012-3456-78', 'bank_name' => 'HSBC UK', 'bank_currency' => 'usd', 'bank_swift' => 'HBUKGB4B',
    ]) + ['srrv_application_id' => $retiree->id])->assertSessionHasNoErrors();
    $file = SrrvServiceRequest::firstOrFail();

    $html = $this->actingAs($admin)->get(route('srrv.requests.request-form', $file))->assertOk()
        ->assertSee('SRRV CANCELLATION REQUEST FORM')->assertSee('PRA-SD-FORM-0001')->assertSee('EXIT SURVEY')
        ->assertSee('Jane Smith')->assertDontSee('Tom Smith') // two members: the principal and the spouse
        ->assertSee('0012-3456-78')->assertSee('HBUKGB4B')->assertSee('1 High St, London')->getContent();
    expect(substr_count($html, '&#10003;'))->toBeGreaterThanOrEqual(7); // 2 x (in the Philippines, cancel, downgrade) + the transfer + US$

    $this->actingAs($admin)->get(route('srrv.requests.show', $file))->assertSee('Cancellation Request Form');
});

test('the cashier, not the SRRV desk, takes the fees of a request once the admin has approved it', function () {
    User::factory()->create(['role' => 'admin']);
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'srrv']);
    $cashier = User::factory()->create(['role' => 'cashier']);

    $this->actingAs($agent)->post(route('srrv.requests.store'), termination());
    $file = SrrvServiceRequest::withoutGlobalScopes()->firstOrFail();

    // The desk page shows the fees but no payment form.
    $this->actingAs($agent)->get(route('srrv.requests.show', $file))->assertOk()
        ->assertSee('Paid at the cashier once the admin approves this request.')->assertDontSee('Record payment');

    // Waiting for approval: not on the cashier's list, and no payment.
    $this->actingAs($cashier)->get(route('cashier.srrv.index'))->assertOk()->assertDontSee($file->reference);
    $this->actingAs($cashier)->post(route('cashier.srrv.requests.store', $file->id), ['apply_to' => 'fee', 'amount' => 10, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'waiting for admin approval'));

    $this->actingAs($admin)->post(route('admin.srrv-approvals.approve', ['request', $file->id]), ['admin_acknowledged' => 1]);

    $this->actingAs($cashier)->get(route('cashier.srrv.index'))->assertOk()->assertSee($file->reference)->assertSee('SRRV Termination of Membership');
    $this->actingAs($cashier)->get(route('cashier.srrv.requests.show', $file->id))->assertOk()
        ->assertSee('PRA service fee (USD 40.00 due)')->assertSee('Bureau of Immigration fee (PHP 11,040.00 due)');

    $this->actingAs($cashier)->post(route('cashier.srrv.requests.store', $file->id), ['apply_to' => 'fee', 'amount' => 50, 'method' => 'cash', 'cashier_acknowledged' => 1])
        ->assertSessionHasErrors('amount');
    $this->actingAs($cashier)->post(route('cashier.srrv.requests.store', $file->id), ['apply_to' => 'fee', 'amount' => 40, 'method' => 'gcash', 'reference' => 'OR-77', 'cashier_acknowledged' => 1])
        ->assertSessionHas('success');

    expect((float) $file->fresh()->paid_usd)->toBe(40.0);
    $this->actingAs($cashier)->get(route('cashier.srrv.requests.soa', $file->id))->assertOk()->assertSee('OR-77')->assertSee('Bureau of Immigration fee');
});

test('a termination and a re-stamping take the AMEGA service fee with the BI fee, and the PRA forms show only the BI fee', function (string $type, array $details, float $bi) {
    $admin = User::factory()->create(['role' => 'admin']);
    $cashier = User::factory()->create(['role' => 'cashier']);

    $this->actingAs($admin)->get(route('srrv.requests.create', ['type' => $type]))->assertOk()->assertSee('AMEGA service fee (₱)')->assertSee('name="details[service_fee_php]"', false);
    $this->post(route('srrv.requests.store'), ['type' => $type, 'retiree_name' => 'John Smith', 'visa_class' => 'classic', 'details' => $details + ['members' => 1, 'service_fee_php' => 5000]])->assertSessionHasNoErrors();
    $file = SrrvServiceRequest::latest('id')->firstOrFail();

    $split = 'BI fee ₱'.number_format($bi, 2).' + AMEGA service fee ₱5,000.00';
    expect((float) $file->fee_php)->toBe($bi + 5000)->and($file->biFee())->toBe($bi)->and($file->phpBreakdown())->toBe($split);
    $this->get(route('srrv.requests.show', $file))->assertOk()->assertSee($split);
    $this->get(route('srrv.requests.print', $file))->assertOk()->assertSee(number_format($bi, 2))->assertDontSee(number_format($bi + 5000, 2));

    $this->actingAs($cashier)->get(route('cashier.srrv.requests.show', $file->id))->assertOk()->assertSee($split)->assertSee('PHP '.number_format($bi + 5000, 2));
    $this->get(route('cashier.srrv.requests.soa', $file->id))->assertOk()->assertSee($split);
})->with([
    'termination' => ['termination', ['reason' => 'voluntary'], 1000.0],
    're-stamping' => ['restamping', ['old_passport' => 'lost', 'new_passport_number' => 'TK2222222'], 1010.0],
]);
