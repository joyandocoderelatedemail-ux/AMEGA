<?php

use App\Models\AgentCommission;
use App\Models\ImmigrationClient;
use App\Models\ImmigrationPetition;
use App\Models\LocalTourBooking;
use App\Models\SrrvApplication;
use App\Models\StaffRole;
use App\Models\TicketBooking;
use App\Models\User;
use App\Models\VisaApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function commissionPendingTicket(User $agent): TicketBooking
{
    return TicketBooking::create([
        'booking_reference' => 'TKT-DOM-'.fake()->unique()->numerify('########'),
        'created_by' => $agent->id,
        'approval_status' => TicketBooking::APPROVAL_PENDING,
        'travel_type' => 'domestic',
        'origin' => 'Manila (MNL)',
        'destination' => 'Cebu (CEB)',
        'departure_date' => now()->addDays(30),
        'total_passengers' => 1,
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => 'juan@example.com',
        'contact_phone' => '09171234567',
        'total_amount' => 10000,
        'status' => TicketBooking::STATUS_PENDING,
    ]);
}

function commissionPendingVisa(User $officer): VisaApplication
{
    return VisaApplication::create([
        'reference' => 'VSA-'.fake()->unique()->numerify('####'),
        'client_name' => 'Jane Tan',
        'client_email' => 'jane@example.com',
        'service_type' => 'visit_visa',
        'status' => 'pending',
        'approval_status' => 'pending',
        'total_amount' => 3500,
        'currency' => 'PHP',
        'created_by' => $officer->id,
    ]);
}

function commissionPendingSrrv(User $officer): SrrvApplication
{
    return SrrvApplication::create([
        'reference' => 'SRRV-'.fake()->unique()->numerify('####'),
        'retiree_name' => 'Ramon Cruz',
        'retiree_email' => 'ramon@example.com',
        'service_type' => 'restamping',
        'visa_class' => 'classic',
        'status' => 'pending',
        'approval_status' => 'pending',
        'service_fee' => 1000,
        'currency' => 'USD',
        'created_by' => $officer->id,
    ]);
}

function commissionSupervisor(): User
{
    $user = User::factory()->create(['role' => 'agent', 'name' => 'Sam Supervisor']);
    $user->forceFill(['staff_role_id' => StaffRole::where('name', 'Supervisor')->value('id')])->save();

    return $user->refresh();
}

/** One approved transaction of each desk, sent by $agent. */
function commissionApproved(User $agent): array
{
    $approved = ['approval_status' => 'approved', 'reviewed_at' => now()];
    $tour = LocalTourBooking::create(['reference' => 'LT-77', 'tour' => 'puning', 'status' => 'supplier', 'lead_guest_name' => 'Ana Cruz', 'created_by' => $agent->id]);
    $case = ImmigrationPetition::create(['immigration_client_id' => commissionImmigrationSheet()->id, 'type' => 'ecc', 'details' => ['ecc_kind' => 'ecc'], 'created_by' => $agent->id]);
    $files = [
        'ticketing' => commissionPendingTicket($agent), 'visa_assistance' => commissionPendingVisa($agent), 'srrv' => commissionPendingSrrv($agent),
        'immigration' => $case, 'local_tours' => $tour,
    ];

    return array_map(function ($file) use ($approved) {
        $file->forceFill($approved)->save();

        return $file->fresh();
    }, $files);
}

function commissionImmigrationSheet(): ImmigrationClient
{
    return ImmigrationClient::create(['last_name' => 'Kim', 'given_name' => 'Minjun', 'passport_number' => 'M'.fake()->unique()->numerify('######'), 'nationality' => 'Korean', 'visa_expiry_date' => '2026-10-21']);
}

test('approving never asks an admin for a commission, and ignores one that is sent', function () {
    $agent = User::factory()->create(['role' => 'ticketing']);
    $admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'admin']);   // a second approver, so nobody self-approves
    $ticket = commissionPendingTicket($agent);
    $visa = commissionPendingVisa($agent);
    $srrv = commissionPendingSrrv($agent);

    $this->actingAs($admin);
    foreach ([route('admin.ticket-approvals.show', $ticket), route('admin.visa-approvals.index'), route('admin.srrv-approvals.index'),
        route('srrv.applications.edit', [$srrv, 'preview' => 1]), route('admin.immigration-approvals.index'), route('admin.local-tour-approvals.index')] as $url) {
        $this->get($url)->assertOk()->assertDontSee('name="commission"', false)->assertDontSee('Agent commission (₱)', false);
    }

    $this->post(route('admin.ticket-approvals.approve', $ticket), ['admin_acknowledged' => 1, 'commission' => '500'])->assertSessionHas('success');
    $this->post(route('admin.visa-approvals.approve', ['file', $visa->id]), ['admin_acknowledged' => 1, 'commission' => '500'])->assertSessionHas('success');
    $this->post(route('admin.srrv-approvals.approve', ['application', $srrv->id]), ['admin_acknowledged' => 1, 'commission' => '500'])->assertSessionHas('success');

    expect($ticket->fresh()->approval_status)->toBe('approved')->and($visa->fresh()->approval_status)->toBe('approved')
        ->and($srrv->fresh()->approval_status)->toBe('approved')->and(AgentCommission::count())->toBe(0);
});

test('a transaction a supervisor approved is listed for the admin, who adds the commission of the agent who sent it', function () {
    $agent = User::factory()->create(['role' => 'ticketing', 'name' => 'Ana Agent']);
    $admin = User::factory()->create(['role' => 'admin']);
    $boss = commissionSupervisor();
    $ticket = commissionPendingTicket($agent);
    $url = route('admin.commissions.transactions');

    $listed = "data-transaction=\"ticketing-ticket-{$ticket->id}\"";

    // Still waiting for approval: not listed.
    $this->actingAs($admin)->get($url)->assertOk()->assertDontSee($listed, false);
    $this->actingAs($boss)->post(route('admin.ticket-approvals.approve', $ticket), ['admin_acknowledged' => 1])->assertSessionHas('success');

    $this->actingAs($admin)->get($url)->assertOk()->assertSee($ticket->booking_reference)->assertSee('Ana Agent')->assertSee('by Sam Supervisor')->assertSee('Add commission');
    $this->post(route('admin.commissions.store', ['ticketing', 'ticket', $ticket->id]), ['commission' => '750.50'])->assertSessionHasNoErrors()->assertSessionHas('success');

    $commission = AgentCommission::sole();
    expect($commission->agent_id)->toBe($agent->id)->and((float) $commission->amount)->toBe(750.5)->and($commission->set_by)->toBe($admin->id)
        ->and($commission->reference)->toBe($ticket->booking_reference)->and($commission->client_name)->toBe('Juan Dela Cruz');

    // It leaves the list of those still without one, and can be changed where it is listed.
    $this->get($url)->assertOk()->assertDontSee($listed, false);
    $this->get($url.'?status=with')->assertOk()->assertSee($ticket->booking_reference)->assertSee('₱750.50', false);
    $this->post(route('admin.commissions.store', ['ticketing', 'ticket', $ticket->id]), ['commission' => '900'])->assertSessionHasNoErrors();
    expect((float) AgentCommission::sole()->amount)->toBe(900.0);

    // The admin still sees it on the approved booking.
    $this->get(route('admin.ticket-approvals.show', $ticket))->assertOk()->assertSee('Agent commission:')->assertSee('₱900.00', false);
});

test('the transactions are filtered by service, and each service takes a commission', function () {
    $agent = User::factory()->create(['role' => 'agent', 'name' => 'Ana Agent']);
    $admin = User::factory()->create(['role' => 'admin']);
    $files = commissionApproved($agent);
    $reference = fn ($file) => $file instanceof TicketBooking ? $file->booking_reference : ($file instanceof ImmigrationPetition ? $file->reference() : $file->reference);
    $kinds = ['ticketing' => 'ticket', 'visa_assistance' => 'file', 'srrv' => 'application', 'immigration' => 'ecc', 'local_tours' => 'booking'];

    $this->actingAs($admin);
    $all = $this->get(route('admin.commissions.transactions'))->assertOk();
    foreach ($files as $desk => $file) {
        $all->assertSee($reference($file));
        $page = $this->get(route('admin.commissions.transactions', ['desk' => $desk]))->assertOk()->assertSee("data-transaction=\"{$desk}-{$kinds[$desk]}-{$file->id}\"", false);
        expect(substr_count($page->getContent(), 'data-transaction='))->toBe(1);

        $this->post(route('admin.commissions.store', [$desk, $kinds[$desk], $file->id]), ['commission' => 100])->assertSessionHasNoErrors();
        $saved = AgentCommission::where('desk', $desk)->sole();
        expect($saved->kind)->toBe($kinds[$desk])->and($saved->file_id)->toBe($file->id)->and($saved->agent_id)->toBe($agent->id)->and($saved->reference)->toBe($reference($file));
    }

    $this->get(route('admin.commissions.transactions'))->assertOk()->assertSee('Every approved transaction has a commission.');
    $this->get(route('admin.commissions.index'))->assertOk()->assertSee('₱500.00', false);
});

test('the transactions are filtered by agent, client and approval date, and a cancelled one is not waiting for a commission', function () {
    $ana = User::factory()->create(['role' => 'ticketing', 'name' => 'Ana Agent']);
    $ben = User::factory()->create(['role' => 'ticketing', 'name' => 'Ben Agent']);
    $admin = User::factory()->create(['role' => 'admin']);
    $make = function (User $agent, string $client, string $on, string $status = 'pending') {
        $ticket = commissionPendingTicket($agent);
        $ticket->forceFill(['approval_status' => 'approved', 'reviewed_at' => $on, 'contact_name' => $client, 'status' => $status])->save();

        return $ticket->booking_reference;
    };
    $first = $make($ana, 'Maria Santos', '2026-10-05 10:00');
    $second = $make($ben, 'Jose Rizal', '2026-11-05 10:00');
    $cancelled = $make($ben, 'Gone Guest', '2026-11-06 10:00', 'cancelled');
    $url = fn (array $query) => route('admin.commissions.transactions', $query);

    $this->actingAs($admin);
    $this->get($url([]))->assertOk()->assertSee($first)->assertSee($second)->assertDontSee($cancelled);
    $this->get($url(['status' => 'all']))->assertOk()->assertSee($cancelled)->assertSee('Cancelled');
    $this->get($url(['agent' => $ana->id]))->assertOk()->assertSee($first)->assertDontSee($second);
    $this->get($url(['search' => 'rizal']))->assertOk()->assertSee($second)->assertDontSee($first);
    $this->get($url(['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->assertSee($first)->assertDontSee($second);
});

test('a commission is an amount only, and only for an approved transaction', function () {
    $agent = User::factory()->create(['role' => 'ticketing']);
    $admin = User::factory()->create(['role' => 'admin']);
    $ticket = commissionPendingTicket($agent);
    $store = route('admin.commissions.store', ['ticketing', 'ticket', $ticket->id]);

    $this->actingAs($admin)->post($store, ['commission' => 100])->assertNotFound();
    $ticket->forceFill(['approval_status' => 'approved', 'reviewed_at' => now()])->save();

    foreach (['', 'abc', '-50', '1e999'] as $bad) {
        $this->post($store, ['commission' => $bad])->assertSessionHasErrors('commission');
    }
    $this->post(route('admin.commissions.store', ['ticketing', 'file', $ticket->id]), ['commission' => 100])->assertNotFound();
    $this->post(route('admin.commissions.store', ['nothing', 'ticket', $ticket->id]), ['commission' => 100])->assertNotFound();
    expect(AgentCommission::count())->toBe(0);
});

test('only an admin opens the page or adds a commission, and a supervisor sees none on the approvals', function () {
    $agent = User::factory()->create(['role' => 'ticketing']);
    $boss = commissionSupervisor();
    $admin = User::factory()->create(['role' => 'admin']);
    $ticket = commissionPendingTicket($agent);
    $ticket->forceFill(['approval_status' => 'approved', 'reviewed_at' => now()])->save();
    $store = route('admin.commissions.store', ['ticketing', 'ticket', $ticket->id]);

    foreach ([$boss, $agent] as $user) {
        expect($this->actingAs($user)->get(route('admin.commissions.transactions'))->status())->not->toBe(200);
        $this->post($store, ['commission' => 999]);
    }
    expect(AgentCommission::count())->toBe(0);

    $this->actingAs($admin)->post($store, ['commission' => 1234])->assertSessionHasNoErrors();
    $this->get(route('admin.commissions.index'))->assertOk()->assertSee('₱1,234.00', false);
    $this->actingAs($boss)->get(route('admin.ticket-approvals.show', $ticket))->assertOk()->assertDontSee('1,234.00', false)->assertDontSee('Agent commission', false);
});

test('each Visa Extension of a client keeps its own commission', function () {
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    $admin = User::factory()->create(['role' => 'admin']);
    $folder = commissionImmigrationSheet();
    $row = fn (int $sequence, string $on) => tap($folder->extensions()->create(['sequence' => $sequence, 'extension_date' => $on, 'estimated_cost' => 2930]))
        ->forceFill(['approval_status' => 'approved', 'reviewed_at' => $on, 'acknowledged_by' => $agent->id])->save();
    $row(1, '2026-10-15');
    $row(2, '2026-11-15');
    [$first, $second] = $folder->extensions()->orderBy('sequence')->get()->all();

    $this->actingAs($admin)->get(route('admin.commissions.transactions', ['desk' => 'immigration']))->assertOk()->assertSee($first->reference())->assertSee($second->reference());
    $this->post(route('admin.commissions.store', ['immigration', 'extension', $first->id]), ['commission' => 100])->assertSessionHasNoErrors();
    $this->post(route('admin.commissions.store', ['immigration', 'extension', $second->id]), ['commission' => 150.25])->assertSessionHasNoErrors();

    expect(AgentCommission::orderBy('file_id')->pluck('amount')->map(fn ($a) => (float) $a)->all())->toBe([100.0, 150.25])->and(AgentCommission::first()->agent_id)->toBe($agent->id);
    $this->get(route('admin.immigration-approvals.index', ['tab' => 'approved']))->assertOk()->assertSee('Agent commission ₱250.25', false);
});

test('an extension commission saved on the folder moves to the row it was earned on, and can move back', function () {
    $folder = commissionImmigrationSheet();
    foreach ([1 => '2026-10-15 09:00:00', 2 => '2026-11-15 09:00:00'] as $sequence => $on) {
        $folder->extensions()->create(['sequence' => $sequence, 'extension_date' => substr($on, 0, 10)])->forceFill(['approval_status' => 'approved', 'reviewed_at' => $on])->save();
    }
    $saved = AgentCommission::create(['desk' => 'immigration', 'kind' => 'extensions', 'file_id' => $folder->id, 'amount' => 80, 'reference' => 'Visa Extension']);
    DB::table('agent_commissions')->where('id', $saved->id)->update(['created_at' => '2026-10-15 09:00:01', 'updated_at' => '2026-11-15 09:00:01']);
    $migration = require database_path('migrations/2026_12_12_120000_keep_extension_commissions_per_ledger_row.php');

    $migration->up();
    expect($saved->fresh()->kind)->toBe('extension')->and($saved->fresh()->file_id)->toBe($folder->extensions()->where('sequence', 2)->value('id'));

    $migration->down();
    expect($saved->fresh()->kind)->toBe('extensions')->and($saved->fresh()->file_id)->toBe($folder->id);
});
