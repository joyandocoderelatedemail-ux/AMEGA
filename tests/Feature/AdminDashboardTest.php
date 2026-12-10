<?php

use App\Models\Booking;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests cannot access admin dashboard', function () {
    $response = $this->get('/admin/dashboard');

    $response->assertRedirect('/admin/login');
});

test('non-admin client users cannot access admin dashboard', function () {
    $client = User::factory()->create(['role' => 'client']);

    $response = $this->actingAs($client)->get('/admin/dashboard');

    $response->assertRedirect(route('admin.login'));
});

test('authenticated admin users can access admin dashboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->get('/admin/dashboard');

    $response->assertStatus(200);
    $response->assertSee('Dashboard Overview');
});

test('admin dashboard renders the analytics suite without legacy tables or quick links', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->get('/admin/dashboard');

    $response->assertStatus(200);
    $response->assertDontSee('Quick Management');
    $response->assertSee('Service Desks', false);
    $response->assertSee('Recent Bookings', false);
    // Inquiries and notifications are not repeated on the dashboard: the bell and Contents > Inquiries have them.
    $response->assertDontSee('Recent Inquiries', false);
    $response->assertDontSee('id="notifications-heading"', false);
});

test('admin dashboard shows empty states rather than invented figures when there is no data', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->get('/admin/dashboard');

    $response->assertStatus(200);

    // These were hardcoded into the old dashboard and were never backed by a
    // query. If any of them reappears, a placeholder has crept back in.
    foreach (['+14.8%', '+24.8% YoY', '94.2%', '88.5%', '21.4 Pax', '99.98', '42ms', '2.6 Pax'] as $invented) {
        $response->assertDontSee($invented, false);
    }

    $response->assertSee('No bookings yet', false);
    $this->get(route('admin.dashboard', ['service' => 'ticketing']))->assertSee('Nothing in the last six months', false);
});

test('authenticated agent staff can access admin dashboard', function () {
    $agent = User::factory()->create(['role' => 'agent']);

    $response = $this->actingAs($agent)->get('/admin/dashboard');

    $response->assertStatus(200);
    $response->assertSee('Dashboard Overview');
});

test('admin can access package management index', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->get('/admin/packages');

    $response->assertStatus(200);
    $response->assertSee('Travel Packages Directory');
});

test('staff can create client record manually', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->post('/admin/users', [
        'first_name' => 'Maria',
        'last_name' => 'Clara',
        'email' => 'maria.clara@example.com',
        'phone' => '+63 999 888 7777',
        'address' => '45 Taft Ave',
        'province' => 'Metro Manila',
        'city' => 'Manila City',
        'nationality' => 'Filipino',
        'account_category' => 'Individual',
        'date_of_birth' => '1991-06-19',
        'gender' => 'female',
        'role' => 'client',
    ]);

    $response->assertRedirect('/admin/users');
    $this->assertDatabaseHas('users', [
        'email' => 'maria.clara@example.com',
        'account_category' => 'Individual',
        'role' => 'client',
    ]);
});

test('a booking request from the website is not a booking until the desk tickets it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $package = TravelPackage::create([
        'title' => 'Manila to Japan (Miyakojima) Cruise', 'duration' => '5 Days', 'price' => '₱957', 'rating' => 5,
        'image' => 'sample.jpg', 'description' => 'Test', 'category' => 'cruise',
    ]);
    Booking::create([
        'booking_reference' => 'AMG-2026-B5TLN5H3', 'travel_package_id' => $package->id,
        'customer_name' => 'sally aguete', 'customer_email' => 'sally@example.com', 'customer_phone' => '09171234567',
        'travel_date' => now()->addMonth()->toDateString(), 'number_of_passengers' => 3,
        'amount_due' => 957, 'status' => 'pending', 'payment_status' => 'unpaid',
    ]);

    $response = $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertDontSee('AMG-2026-B5TLN5H3');
    expect($response->viewData('totalBookings'))->toBe(0)
        ->and(array_sum(array_column($response->viewData('services'), 'files')))->toBe(0);
});
