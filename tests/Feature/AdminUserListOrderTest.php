<?php

use App\Models\User;

test('Registered Client Accounts are listed A to Z by last name, then first name', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create(['role' => 'client', 'first_name' => 'Ana', 'last_name' => 'Santos', 'name' => 'Ana Santos']);
    User::factory()->create(['role' => 'client', 'first_name' => 'Ben', 'last_name' => 'Abad', 'name' => 'Ben Abad']);
    User::factory()->create(['role' => 'client', 'first_name' => 'Carla', 'last_name' => 'Mendoza', 'name' => 'Carla Mendoza']);
    User::factory()->create(['role' => 'client', 'first_name' => 'Aldo', 'last_name' => 'Mendoza', 'name' => 'Aldo Mendoza']);
    // An older account with only a full name sorts by that name.
    User::factory()->create(['role' => 'client', 'first_name' => null, 'last_name' => null, 'name' => 'Lopez Family']);

    $names = $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
        ->viewData('users')->getCollection()->pluck('name')->all();

    expect($names)->toBe(['Ben Abad', 'Lopez Family', 'Aldo Mendoza', 'Carla Mendoza', 'Ana Santos']);
});
