<?php

use App\Models\Booking;
use App\Models\TravelPackage;

/**
 * While online booking is closed (config website.online_booking, off unless ONLINE_BOOKING=true), the package cards and
 * the package page read "Coming soon", the booking form is gone, and a booking posted anyway is refused.
 */
beforeEach(fn () => config(['website.online_booking' => false]));

function comingSoonPackage(string $category = 'short_haul'): TravelPackage
{
    return TravelPackage::create([
        'title' => 'China Beijing and Shanghai via Philippine Airlines', 'duration' => '6 Days / 5 Nights', 'price_amount' => 799, 'price_currency' => 'USD',
        'description' => 'Great Wall and the Bund.', 'category' => $category, 'package_type' => 'ready_made', 'status' => 'active', 'rating' => 5, 'image' => 'images/services/travel.jpg',
    ]);
}

test('the tour and cruise cards say Coming soon, and the title still opens the package', function () {
    $tour = comingSoonPackage();
    $cruise = comingSoonPackage('cruise');
    $cruise->update(['title' => 'Disney Adventure Singapore']);

    foreach (['/tours', '/cruises'] as $page) {
        $this->get($page)->assertOk()->assertSee('title="Online booking is coming soon"', false)->assertDontSee('Book / Inquire');
    }
    $this->get('/tours')->assertSee('href="'.route('packages.show', $tour).'"', false);
});

test('the package page shows Coming soon with the phone numbers instead of the booking form', function () {
    $package = comingSoonPackage();

    $this->get(route('packages.show', $package))->assertOk()
        ->assertSee('Online booking for this tour is coming soon.')->assertSee('0949 999 0063')
        ->assertDontSee('Confirm &amp; Request Booking', false)->assertDontSee('action="'.route('bookings.store').'"', false);
});

test('a booking posted while online booking is closed is refused and saves nothing', function () {
    $package = comingSoonPackage();

    $this->post(route('bookings.store'), [
        'travel_package_id' => $package->id, 'customer_name' => 'Ana Reyes', 'customer_email' => 'ana@example.com', 'customer_phone' => '09170000000',
        'travel_date' => now()->addMonth()->toDateString(), 'number_of_passengers' => 2,
    ])->assertSessionHas('error', fn (string $m) => str_contains($m, 'coming soon'));

    expect(Booking::count())->toBe(0);
});

test('turned on, the cards and the form are back', function () {
    config(['website.online_booking' => true]);
    $package = comingSoonPackage();

    $this->get('/tours')->assertSee('Book / Inquire')->assertDontSee('title="Online booking is coming soon"', false);
    $this->get(route('packages.show', $package))->assertSee('Confirm &amp; Request Booking', false);
});
