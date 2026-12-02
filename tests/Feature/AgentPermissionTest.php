<?php

use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('agent can log in via dedicated agent portal login page', function () {
    $agent = User::factory()->create([
        'email' => 'agent.test@amegatravel.com',
        'role' => 'agent',
        'password' => bcrypt('password123'),
    ]);

    $response = $this->post('/agent/login', [
        'email' => 'agent.test@amegatravel.com',
        'password' => 'password123',
    ]);

    $response->assertRedirect('/admin/dashboard');
    $this->assertAuthenticatedAs($agent);
});

test('admin can update agent allowed page permissions', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['dashboard', 'bookings']]);

    $response = $this->actingAs($admin)->put("/admin/users/{$agent->id}", [
        'first_name' => $agent->first_name ?? 'Test',
        'last_name' => $agent->last_name ?? 'Agent',
        'email' => $agent->email,
        'phone' => '09171112222',
        'account_category' => 'Individual',
        'role' => 'agent',
        'allowed_pages' => ['bookings', 'inquiries', 'users'],
    ]);

    $response->assertRedirect('/admin/agents');
    $agent->refresh();

    expect($agent->canAccessPage('inquiries'))->toBeTrue();
    expect($agent->canAccessPage('services'))->toBeFalse();
});

test('non-admin agent cannot access staff agent management or audit logs', function () {
    $agent = User::factory()->create([
        'role' => 'agent',
        'allowed_pages' => ['dashboard', 'bookings', 'users'],
    ]);

    $this->actingAs($agent)->get('/admin/agents')->assertRedirect(route('admin.dashboard'));
    $this->actingAs($agent)->get('/admin/activity-logs')->assertRedirect(route('admin.dashboard'));
});

test('agent without package permission cannot access package management routes', function () {
    $agent = User::factory()->create([
        'role' => 'agent',
        'allowed_pages' => ['bookings'],
    ]);

    // Without the dashboard they are sent to the first page they do have.
    $this->actingAs($agent)->get('/admin/packages')->assertRedirect(route('admin.bookings.index'));
});

test('page permissions are shown only when editing a staff agent', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $client = User::factory()->create(['role' => 'client']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['bookings']]);

    // Hidden (and not submitted) for a client; admins can still switch the role to agent to reveal it.
    $this->actingAs($admin)->get(route('admin.users.edit', $client))
        ->assertOk()
        ->assertSee('style="display: none" disabled', false);

    // A staff agent is edited on the staff form, with its role and permissions.
    $this->actingAs($admin)->get(route('admin.users.edit', $agent))->assertRedirect(route('admin.agents.edit', $agent));
    $this->actingAs($admin)->get(route('admin.agents.edit', $agent))->assertOk()->assertSee('name="access_role"', false);
});

test('a staff account that cannot be saved says why on the form', function () {
    $admin = User::factory()->create(['role' => 'admin', 'email' => 'taken@example.com']);

    $this->actingAs($admin)->from(route('admin.agents.create'))
        ->post(route('admin.agents.store'), [
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'taken@example.com',
            'phone' => '0917 000 1111', 'password' => 'abc', 'password_confirmation' => 'abc',
        ])->assertRedirect(route('admin.agents.create'));

    $this->actingAs($admin)->get(route('admin.agents.create'))
        ->assertOk()
        ->assertSee('The account was not saved')
        ->assertSee('The email has already been taken.')
        ->assertSee('The password field must be at least 6 characters.');
});

test('an administrator account can be created straight from the staff form', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('admin.agents.store'), [
        'role' => 'admin', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'ana.admin@example.com',
        'phone' => '0917 000 1111', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'allowed_pages' => ['bookings'],
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.agents.index'));

    $created = User::where('email', 'ana.admin@example.com')->firstOrFail();

    expect($created->role)->toBe('admin')
        ->and($created->allowed_pages)->toBeNull();
});

test('each staff role can be chosen when creating, and a travel agent stays the default', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    foreach (['ticketing', 'visa_assistance', 'srrv'] as $i => $role) {
        $this->actingAs($admin)->post(route('admin.agents.store'), [
            'role' => $role, 'first_name' => 'Staff', 'last_name' => "N{$i}", 'email' => "{$role}@example.com",
            'phone' => "0917 000 10{$i}0", 'password' => 'secret12', 'password_confirmation' => 'secret12',
        ])->assertSessionHasNoErrors();

        expect(User::where('email', "{$role}@example.com")->value('role'))->toBe($role);
    }

    $this->actingAs($admin)->post(route('admin.agents.store'), [
        'first_name' => 'Def', 'last_name' => 'Ault', 'email' => 'default@example.com',
        'phone' => '0917 000 2222', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'allowed_pages' => ['bookings'],
    ])->assertSessionHasNoErrors();

    $agent = User::where('email', 'default@example.com')->firstOrFail();

    expect($agent->role)->toBe('agent')
        ->and($agent->allowed_pages)->toBe(['bookings']);
});

test('the staff form cannot be used to create a client account', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('admin.agents.store'), [
        'role' => 'client', 'first_name' => 'Not', 'last_name' => 'Staff', 'email' => 'notstaff@example.com',
        'phone' => '0917 000 3333', 'password' => 'secret12', 'password_confirmation' => 'secret12',
    ])->assertSessionHasErrors('role');

    expect(User::where('email', 'notstaff@example.com')->exists())->toBeFalse();
});

test('the staff form offers every role, and the list can edit an agent role', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent']);

    $html = $this->actingAs($admin)->get(route('admin.agents.create'))->assertOk()
        ->assertSee('<option value="admin"', false)
        ->assertSee('<option value="custom"', false)
        ->getContent();
    foreach (StaffRole::all() as $role) {
        expect($html)->toContain('<option value="role:'.$role->id.'"');
    }

    $this->actingAs($admin)->get(route('admin.agents.index'))
        ->assertOk()
        ->assertSee(route('admin.agents.edit', $agent), false);
});

test('an Immigration Agent can be chosen when registering staff, and works the immigration counter only', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    // The form offers the Immigration Agent role; the older preset still makes the same account.
    $this->actingAs($admin)->get(route('admin.agents.create'))->assertOk()->assertSee('Immigration Agent');

    $this->actingAs($admin)->post(route('admin.agents.store'), [
        'role' => 'immigration_agent', 'first_name' => 'Ira', 'last_name' => 'Mendoza', 'email' => 'ira.immigration@example.com',
        'phone' => '0917 000 3333', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'allowed_pages' => ['bookings', 'users'],
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.agents.index'))
        ->assertSessionHas('success', 'Immigration Agent account created successfully!');

    $agent = User::where('email', 'ira.immigration@example.com')->firstOrFail();

    // An agent with the immigration module alone: ticked pages are ignored, and they land on the counter.
    expect($agent->role)->toBe('agent')
        ->and($agent->allowed_pages)->toBe(['immigration'])
        ->and($agent->isImmigrationAgent())->toBeTrue()
        ->and($agent->staffHomeRoute())->toBe('admin.immigration.dashboard')
        ->and($agent->canAccessPage('immigration'))->toBeTrue()
        ->and($agent->canAccessPage('bookings'))->toBeFalse();

    $this->actingAs($agent)->get(route('admin.immigration.dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('admin.agents.index'))->assertOk()->assertSee('Immigration Agent');

    // A plain Travel Agent is still the default, and a made-up role is refused.
    $this->actingAs($admin)->post(route('admin.agents.store'), [
        'role' => 'wizard', 'first_name' => 'No', 'last_name' => 'Role', 'email' => 'norole@example.com', 'phone' => '0917 000 4444', 'password' => 'secret12', 'password_confirmation' => 'secret12',
    ])->assertSessionHasErrors('role');
});

test('the staff form takes only the name and adds @amegatravel.com to the login email', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $staff = fn (array $extra) => $this->actingAs($admin)->post(route('admin.agents.store'), $extra + [
        'role' => 'agent', 'first_name' => 'Test', 'last_name' => 'Agent', 'phone' => '0917 000 5555', 'password' => 'secret12', 'password_confirmation' => 'secret12',
    ]);

    $this->actingAs($admin)->get(route('admin.agents.create'))->assertOk()
        ->assertSee('Agent Login Email')->assertSee('name="email_name"', false)->assertSee('&#64;amegatravel.com', false)
        ->assertDontSee('name="email"', false);

    $staff(['email_name' => 'test'])->assertSessionHasNoErrors()->assertRedirect(route('admin.agents.index'));
    expect(User::where('email', 'test@amegatravel.com')->exists())->toBeTrue();

    // Capitals are lowered, and anything typed from the @ on is dropped.
    $staff(['email_name' => ' Maria.Cruz@gmail.com ', 'phone' => '0917 000 5556'])->assertSessionHasNoErrors();
    expect(User::where('email', 'maria.cruz@amegatravel.com')->exists())->toBeTrue();

    // The same name twice, or a name with spaces, is refused with the reason.
    $staff(['email_name' => 'TEST', 'phone' => '0917 000 5557'])->assertSessionHasErrors('email');
    $staff(['email_name' => 'two words', 'phone' => '0917 000 5558'])->assertSessionHasErrors('email_name');
    expect(User::where('email', 'like', '%@amegatravel.com')->count())->toBe(2);
});

test('creating a staff account needs the password typed twice, the same both times', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $form = ['role' => 'agent', 'first_name' => 'Pat', 'last_name' => 'Reyes', 'email' => 'pat@example.com', 'phone' => '0917 000 6666', 'password' => 'secret12'];

    $this->actingAs($admin)->get(route('admin.agents.create'))->assertOk()->assertSee('Confirm Password');

    $this->post(route('admin.agents.store'), $form + ['password_confirmation' => 'secret13'])
        ->assertSessionHasErrors(['password' => 'The two passwords do not match. Type the same password in both boxes.']);
    expect(User::where('email', 'pat@example.com')->exists())->toBeFalse();

    $this->post(route('admin.agents.store'), $form + ['password_confirmation' => 'secret12'])->assertSessionHasNoErrors();
    expect(User::where('email', 'pat@example.com')->exists())->toBeTrue();
});
