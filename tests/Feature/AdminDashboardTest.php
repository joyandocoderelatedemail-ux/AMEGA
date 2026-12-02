<?php

use App\Models\Booking;
use App\Models\TicketBooking;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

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
    $response->assertSee('Total Bookings', false);
    $response->assertSee('Booking Volume', false);
    $response->assertSee('Booking Pipeline', false);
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
    $response->assertSee('No bookings in the last six months', false);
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

test('admin dashboard compares each key figure with the previous period of the same length', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $book = function (string $reference, Carbon $at) use ($admin): void {
        $booking = TicketBooking::create([
            'booking_reference' => $reference, 'created_by' => $admin->id, 'travel_type' => 'domestic', 'trip_type' => 'one_way',
            'origin' => 'Manila (MNL)', 'destination' => 'Boracay', 'departure_date' => now()->addMonth()->toDateString(),
            'total_passengers' => 2, 'adults_count' => 2, 'contact_name' => 'Maria Reyes',
            'total_amount' => 10000, 'amount_paid' => 2000, 'status' => 'confirmed', 'payment_status' => 'partially_paid',
        ]);
        $booking->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    };

    // Two bookings in the last 7 days, one in the 7 days before that.
    $book('AMG-BK-CUR001', now()->subDays(1));
    $book('AMG-BK-CUR002', now()->subDays(2));
    $book('AMG-BK-PRE001', now()->subDays(10));

    $this->actingAs($admin)->get(route('admin.dashboard', ['range' => '7d']))->assertOk()
        ->assertSee('+100%')
        ->assertSee('vs the previous 7 days')
        ->assertSee('Deposit paid')
        ->assertSee('₱10,000');

    // All time has nothing before it to compare with.
    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
        ->assertDontSee('vs the previous');
});

test('the dashboard payments count ticket bookings, but not quotations or cancelled tickets', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $ticket = fn (array $attributes) => TicketBooking::create(array_merge([
        'booking_reference' => 'TKT-DOM-'.fake()->unique()->numerify('########'),
        'created_by' => $admin->id, 'travel_type' => 'domestic', 'trip_type' => 'one_way',
        'origin' => 'Manila (MNL)', 'destination' => 'Cebu (CEB)', 'departure_date' => now()->addMonth()->toDateString(),
        'total_passengers' => 1, 'adults_count' => 1, 'contact_name' => 'Juan Dela Cruz', 'total_amount' => 3950,
    ], $attributes));

    $ticket(['payment_status' => 'fully_paid', 'amount_paid' => 3950, 'status' => 'issued']);
    $ticket(['payment_status' => 'partially_paid', 'amount_paid' => 1000]);
    $ticket(['payment_status' => 'unpaid']);
    $ticket(['payment_status' => 'unpaid', 'is_quotation' => true]);
    $ticket(['payment_status' => 'fully_paid', 'amount_paid' => 3950, 'status' => 'cancelled']);

    $statuses = $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->viewData('analytics')['payment_statuses'];

    expect($statuses)->toBe(['fully_paid' => 1, 'deposit_paid' => 1, 'unpaid' => 1]);
});

test('a booking request from the website is an inquiry, not an unpaid booking, until the desk tickets it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $package = TravelPackage::create([
        'title' => 'Manila to Japan (Miyakojima) Cruise', 'duration' => '5 Days', 'price' => '₱957', 'rating' => 5,
        'image' => 'sample.jpg', 'description' => 'Test', 'category' => 'cruise',
    ]);
    $request = Booking::create([
        'booking_reference' => 'AMG-2026-B5TLN5H3', 'travel_package_id' => $package->id,
        'customer_name' => 'sally aguete', 'customer_email' => 'sally@example.com', 'customer_phone' => '09171234567',
        'travel_date' => now()->addMonth()->toDateString(), 'number_of_passengers' => 3,
        'amount_due' => 957, 'status' => 'pending', 'payment_status' => 'unpaid',
    ]);

    $response = $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
    $stats = $response->viewData('stats');
    $analytics = $response->viewData('analytics');

    expect($stats['total_bookings'])->toBe(0)
        ->and($stats['total_inquiries'])->toBe(1)
        ->and($stats['website_requests'])->toBe(1)
        ->and($analytics['payment_statuses'])->toBe(['fully_paid' => 0, 'deposit_paid' => 0, 'unpaid' => 0])
        ->and($analytics['revenue_total'])->toBe(0.0)
        ->and($analytics['total_passengers'])->toBe(0);
    $response->assertDontSee('AMG-2026-B5TLN5H3')->assertSee('1 website request');

    // Booked by the desk, it counts once, as the ticket, and the inquiry has converted.
    $ticket = TicketBooking::create([
        'booking_reference' => 'TKT-DOM-00000001', 'created_by' => $admin->id, 'travel_type' => 'international', 'trip_type' => 'round_trip',
        'package_type' => 'with_package', 'origin' => 'Manila (MNL)', 'destination' => 'Miyakojima, Japan', 'departure_date' => now()->addMonth()->toDateString(),
        'total_passengers' => 3, 'adults_count' => 3, 'contact_name' => 'sally aguete', 'total_amount' => 2871,
    ]);
    $request->update(['ticket_booking_id' => $ticket->id]);

    $response = $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
    expect($response->viewData('stats')['total_bookings'])->toBe(1)
        ->and($response->viewData('stats')['package_bookings'])->toBe(1)
        ->and($response->viewData('stats')['total_inquiries'])->toBe(0)
        ->and($response->viewData('analytics')['conversion_rate'])->toBe(100.0)
        ->and($response->viewData('analytics')['payment_statuses']['unpaid'])->toBe(1);
});
