<?php

use App\Models\StaffRole;
use App\Models\User;
use App\Support\AdminNavigation;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function immigrationOfficerWithClients(): User
{
    return User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration', 'users']]);
}

test('giving an immigration agent the client directory adds only that page: no analytics, no guest chats', function () {
    $agent = immigrationOfficerWithClients();

    expect($agent->canAccessPage('immigration'))->toBeTrue()
        ->and($agent->canAccessPage('users'))->toBeTrue()
        ->and($agent->canAccessPage('dashboard'))->toBeFalse()
        ->and($agent->canAccessPage('chats'))->toBeFalse()
        ->and($agent->canAccessPage('bookings'))->toBeFalse()
        ->and($agent->staffHomeRoute())->toBe('admin.immigration.dashboard');

    $this->actingAs($agent);
    $labels = collect(AdminNavigation::for($agent))->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))->all();
    expect($labels)->toContain('Immigration Counter', 'Clients')
        ->not->toContain('Dashboard & Analytics', 'Live Guest Chats', 'Bookings');
});

test('typing the address of a page that was not given sends the agent back to their own pages', function () {
    $agent = immigrationOfficerWithClients();

    foreach (['/admin', '/admin/dashboard', '/admin/chats', '/admin/bookings', '/admin/packages', '/admin/inquiries', '/admin/agents', '/admin/activity-logs'] as $url) {
        $this->actingAs($agent)->get($url)->assertRedirect();
    }
    // The approvals pages need the desk's Approve permission.
    foreach (['/admin/immigration-approvals', '/admin/ticket-approvals'] as $url) {
        $this->actingAs($agent)->get($url)->assertForbidden();
    }
    $this->actingAs($agent)->get('/admin/dashboard')->assertRedirect(route('admin.immigration.dashboard'));
    $this->actingAs($agent)->getJson('/admin/chats')->assertForbidden();

    // What was given opens.
    $this->actingAs($agent)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($agent)->get(route('admin.immigration.dashboard'))->assertOk();
});

test('the client directory opens clients only: a staff or admin account number in the address is not found', function () {
    $agent = immigrationOfficerWithClients();
    $client = User::factory()->create(['role' => 'client']);
    $admin = User::factory()->create(['role' => 'admin']);
    $colleague = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['bookings']]);

    $this->actingAs($agent)->get(route('admin.users.show', $client))->assertOk();
    $this->actingAs($agent)->get(route('admin.users.edit', $client))->assertOk();

    foreach ([$admin, $colleague] as $staff) {
        $this->actingAs($agent)->get(route('admin.users.show', $staff))->assertNotFound();
        $this->actingAs($agent)->get(route('admin.users.edit', $staff))->assertNotFound();
        $this->actingAs($agent)->put(route('admin.users.update', $staff), ['first_name' => 'Hacked', 'last_name' => 'Name', 'email' => 'x@example.com', 'role' => 'client', 'account_category' => 'Individual'])->assertNotFound();
        $this->actingAs($agent)->delete(route('admin.users.destroy', $staff))->assertSessionHas('error', 'Only an admin can delete this. Cancel it instead, or ask an admin.');
        expect(User::find($staff->id))->not->toBeNull();
        $this->actingAs($agent)->get(route('users.passport', $staff))->assertForbidden();
    }

    expect(User::find($admin->id))->not->toBeNull()->and(User::find($colleague->id)->first_name)->not->toBe('Hacked');

    // An admin still manages every account (a staff account on the staff form).
    $this->actingAs($admin)->get(route('admin.users.edit', $colleague))->assertRedirect(route('admin.agents.edit', $colleague));
    $this->actingAs($admin)->get(route('admin.agents.edit', $colleague))->assertOk();
});

test('the dashboard and guest chats are granted only when ticked, like any other page', function () {
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['users', 'dashboard', 'chats']]);

    expect($agent->canAccessPage('dashboard'))->toBeTrue()->and($agent->canAccessPage('chats'))->toBeTrue()
        ->and($agent->staffHomeRoute())->toBe('admin.dashboard');
    $this->actingAs($agent)->get(route('admin.dashboard'))->assertOk();
    $this->actingAs($agent)->get(route('admin.chats.index'))->assertOk();
});

test('the staff forms list every page once, and only known pages can be granted', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['bookings']]);

    // The staff form offers a role and every permission (Roles & Permissions), each once.
    $html = $this->actingAs($admin)->get(route('admin.agents.create'))->assertOk()
        ->assertSee('Dashboard &amp; Analytics', false)->assertSee('Live Guest Chats')->assertSee('name="access_role"', false)->getContent();
    foreach (Permissions::all() as $permission) {
        expect(substr_count($html, 'value="'.$permission.'"'))->toBe(1);
    }
    $this->actingAs($admin)->get(route('admin.agents.edit', $agent))->assertOk()->assertSee('value="chats.view"', false);

    $this->actingAs($admin)->put(route('admin.agents.update', $agent), [
        'first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => $agent->email, 'phone' => '0917 000 1111', 'allowed_pages' => ['bookings', 'admin'],
    ])->assertSessionHasErrors('allowed_pages.1');
    expect($agent->fresh()->allowed_pages)->toBe(['bookings']);

    // Unticking everything leaves nothing granted.
    $this->actingAs($admin)->put(route('admin.agents.update', $agent), [
        'first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => $agent->email, 'phone' => '0917 000 1111',
    ])->assertSessionHasNoErrors();
    expect($agent->fresh()->allowed_pages)->toBe([])->and($agent->fresh()->canAccessPage('bookings'))->toBeFalse();
});

test('the client directory and the staff directory are separate permissions', function () {
    $clientsOnly = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['users']]);
    $staffOnly = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['staff']]);
    $colleague = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['bookings']]);

    // Clients only: the client list opens, the staff list does not.
    $this->actingAs($clientsOnly)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($clientsOnly)->get(route('admin.agents.index'))->assertRedirect();
    $this->actingAs($clientsOnly)->get(route('admin.agents.show', $colleague))->assertRedirect();

    // Staff only: the staff list opens (what each person did is for admins), the client list does not.
    $this->actingAs($staffOnly)->get(route('admin.agents.index'))->assertOk()->assertSee($colleague->name);
    $this->actingAs($staffOnly)->get(route('admin.agents.show', $colleague))->assertForbidden();
    $this->actingAs($staffOnly)->get(route('admin.users.index'))->assertRedirect();
    expect($staffOnly->staffHomeRoute())->toBe('admin.agents.index');

    $this->actingAs($staffOnly);
    $labels = collect(AdminNavigation::for($staffOnly))->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))->all();
    expect($labels)->toContain('Staff Accounts')->not->toContain('Clients');
});

test('the staff directory is read-only: adding, editing, permissions and deleting stay with admins', function () {
    $viewer = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['staff']]);
    $colleague = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['bookings']]);

    $html = $this->actingAs($viewer)->get(route('admin.agents.index'))->assertOk()->getContent();
    expect($html)->not->toContain(route('admin.agents.create'))
        ->and($html)->not->toContain(route('admin.agents.edit', $colleague))
        ->and($html)->not->toContain('action="'.route('admin.agents.destroy', $colleague).'"');
    // A colleague's files, money and activity are for admins; admin accounts are not listed.
    $this->actingAs($viewer)->get(route('admin.agents.show', $colleague))->assertForbidden();
    expect($html)->not->toContain(route('admin.agents.show', $colleague));
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Head Admin Person']);
    $this->actingAs($viewer)->get(route('admin.agents.index'))->assertDontSee('Head Admin Person');
    $this->actingAs($admin)->get(route('admin.agents.show', $colleague))->assertOk();

    // Typing the addresses does nothing either.
    $this->actingAs($viewer)->get(route('admin.agents.create'))->assertRedirect();
    $this->actingAs($viewer)->get(route('admin.agents.edit', $colleague))->assertRedirect();
    $this->actingAs($viewer)->post(route('admin.agents.store'), ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.com', 'phone' => '0917', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'role' => 'admin'])->assertRedirect();
    $this->actingAs($viewer)->put(route('admin.agents.update', $viewer), ['first_name' => 'Me', 'last_name' => 'Me', 'email' => $viewer->email, 'phone' => '0917', 'allowed_pages' => ['staff', 'dashboard', 'chats']])->assertRedirect();
    $this->actingAs($viewer)->delete(route('admin.agents.destroy', $colleague))->assertRedirect();

    expect(User::where('email', 'x@example.com')->exists())->toBeFalse()
        ->and($viewer->fresh()->allowed_pages)->toBe(['staff'])
        ->and(User::find($colleague->id))->not->toBeNull();

    // The staff form offers the permission.
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.agents.create'))->assertOk()
        ->assertSee('Staff Directory')->assertSee('value="staff.view"', false);
});

test('an immigration agent given Clients and Staff reaches them from the counter through Main Admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    // An older account saved with only a full name.
    $agent = User::factory()->create(['role' => 'agent', 'name' => 'Ira Mendoza', 'first_name' => null, 'last_name' => null, 'phone' => '09171234567', 'allowed_pages' => ['immigration']]);

    // The permissions form prefills the name, so ticking pages saves.
    $this->actingAs($admin)->get(route('admin.agents.edit', $agent))->assertOk()->assertSee('value="Ira"', false)->assertSee('value="Mendoza"', false);
    $this->actingAs($admin)->put(route('admin.agents.update', $agent), [
        'first_name' => 'Ira', 'last_name' => 'Mendoza', 'email' => $agent->email, 'phone' => '09171234567', 'allowed_pages' => ['immigration', 'users', 'staff'],
    ])->assertSessionHasNoErrors();
    $agent = $agent->fresh();
    expect($agent->allowed_pages)->toBe(['immigration', 'users', 'staff'])->and($agent->adminPanelRoute())->toBe('admin.users.index');

    // Signing in lands on the counter, which now has the way to the admin pages.
    $this->actingAs($agent)->get(route('admin.immigration.dashboard'))->assertOk()
        ->assertSee('Main Admin')->assertSee('href="'.route('admin.users.index').'"', false);

    // There the menu holds exactly what was given.
    $this->actingAs($agent)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($agent)->get(route('admin.agents.index'))->assertOk();
    $labels = collect(AdminNavigation::for($agent))->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))->all();
    expect($labels)->toContain('Immigration Counter', 'Clients', 'Staff Accounts')->not->toContain('Dashboard & Analytics', 'Live Guest Chats');

    // A desk-only agent still has no Main Admin button.
    $deskOnly = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration']]);
    expect($deskOnly->adminPanelRoute())->toBeNull();
    $this->actingAs($deskOnly)->get(route('admin.immigration.dashboard'))->assertOk()->assertDontSee('Main Admin');
});

test('the staff form groups every page under one category', function () {
    $grouped = collect(User::PAGE_GROUPS)->flatMap(fn ($group) => $group[1]);

    expect($grouped->duplicates())->toBeEmpty()
        ->and($grouped->sort()->values()->all())->toBe(collect(array_keys(User::PAGE_PERMISSIONS))->sort()->values()->all());

    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['immigration', 'users']]);

    foreach ([route('admin.agents.create'), route('admin.agents.edit', $agent)] as $url) {
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSeeInOrder(['Services', 'Clients', 'Staff / Users', 'Reports &amp; Analytics', 'Contents'], false)
            ->assertDontSee('>Settings<', false)
            ->assertSee('name="permissions[]" value="srrv.view"', false);
    }

    // An account set up the old way opens with what it has ticked, so saving keeps it.
    $this->actingAs($admin)->get(route('admin.agents.edit', $agent))->assertSee('set up before roles');
    $this->actingAs($admin)->put(route('admin.agents.update', $agent), [
        'first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => $agent->email, 'phone' => '0917 000 1111',
        'access_form' => 1, 'staff_role_id' => '', 'permissions' => $agent->effectivePermissions(),
    ])->assertSessionHasNoErrors();
    expect($agent->fresh()->canAccessPage('immigration'))->toBeTrue()->and($agent->fresh()->canAccessPage('users'))->toBeTrue()
        ->and($agent->fresh()->canAccessPage('dashboard'))->toBeFalse();
});

test('editing a staff account shows no profile picture; a client keeps it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = User::factory()->create(['role' => 'ticketing']);
    $client = User::factory()->create(['role' => 'client']);

    $this->actingAs($admin)->get(route('admin.agents.edit', $staff))->assertOk()
        ->assertDontSee('Profile Picture')->assertDontSee('Change picture');
    $this->actingAs($admin)->get(route('admin.users.edit', $client))->assertOk()
        ->assertSee('Profile Picture');
});

test('the Prices & Catalogs tick sits on the Ticketing row with its own box, and no Settings group is left', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['ticketing']]);

    foreach ([route('admin.roles.create'), route('admin.agents.edit', $agent)] as $url) {
        $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

        // One box, submitted like every other permission, on the Ticketing line (after its own ticks).
        expect(substr_count($html, 'value="prices.manage"'))->toBe(1)
            ->and(strpos($html, 'value="prices.manage"'))->toBeGreaterThan(strpos($html, 'value="ticketing.refund"'))
            ->and(strpos($html, 'value="prices.manage"'))->toBeLessThan(strpos($html, 'value="immigration.view"'))
            ->and($html)->toContain('Packages, airlines &amp; prices')
            ->and($html)->not->toContain('>Settings<');
    }

    // The Services group's own box and count leave it out: Ticketing (6) + Immigration (5) + Visa (5) + SRRV (5)
    // + Local Tours (5) + Cruise Services (4) + Cashier (2) + Online Bookings (3) = 35 keys, and prices.manage is not one of them.
    $html = $this->actingAs($admin)->get(route('admin.roles.create'))->getContent();
    preg_match("/keys: JSON\.parse\('(\[.*?\])'\)/", $html, $found);
    $keys = json_decode(str_replace('\u0022', '"', $found[1]), true);
    expect($keys)->toHaveCount(35)->not->toContain('prices.manage')->toContain('ticketing.refund');

    // Ticked, it stays ticked when the form comes back, and it is still a valid permission.
    $role = StaffRole::create(['name' => 'Catalog Keeper', 'permissions' => ['ticketing.view', 'prices.manage']]);
    $this->actingAs($admin)->get(route('admin.roles.edit', $role))->assertSee("extra: JSON.parse('[\\u0022prices.manage\\u0022]')", false);
    expect(Permissions::all())->toContain('prices.manage');
});
