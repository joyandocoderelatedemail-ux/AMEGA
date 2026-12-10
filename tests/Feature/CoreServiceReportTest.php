<?php

use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientExtension;
use App\Models\LocalTourBooking;
use App\Models\SrrvApplication;
use App\Models\SrrvRenewal;
use App\Models\TicketBooking;
use App\Models\TravelPackage;
use App\Models\User;
use App\Models\VisaApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 */
function reportTicket(User $owner, array $overrides = []): TicketBooking
{
    return TicketBooking::create(array_merge([
        'booking_reference' => 'TKT-'.fake()->unique()->numerify('########'),
        'travel_type' => 'domestic',
        'destination' => 'Cebu (CEB)',
        'departure_date' => now()->addDays(30),
        'total_passengers' => 1,
        'contact_name' => 'Test Contact',
        'contact_email' => 'contact@example.com',
        'contact_phone' => '+63 900 000 0000',
        'total_amount' => 5000,
        'status' => 'pending',
        'created_by' => $owner->id,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function reportVisa(User $owner, array $overrides = []): VisaApplication
{
    return VisaApplication::create(array_merge([
        'reference' => 'VISA-'.fake()->unique()->numerify('######'),
        'client_name' => 'Ana Santos',
        'service_type' => 'visit_visa',
        'processing_speed' => 'regular',
        'status' => 'pending',
        'total_amount' => 8000,
        'amount_paid' => 0,
        'currency' => 'PHP',
        'created_by' => $owner->id,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function reportRetiree(User $owner, array $overrides = []): SrrvApplication
{
    return SrrvApplication::create(array_merge([
        'reference' => 'SRRV-'.fake()->unique()->numerify('######'),
        'retiree_name' => 'Ramon Dela Cruz',
        'service_type' => 'renewal_application',
        'visa_class' => 'classic',
        'status' => 'pending',
        'service_fee' => 1000,
        'amount_paid' => 0,
        'currency' => 'USD',
        'created_by' => $owner->id,
    ], $overrides));
}

/** @return array<string, mixed> a service's card on the dashboard */
function serviceCard(User $user, string $key, array $query = []): array
{
    return collect(test()->actingAs($user)->get(route('admin.dashboard', $query))->assertOk()->viewData('services'))->firstWhere('key', $key);
}

test('the dashboard shows the eight core services, each opening its own analytics', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $page = $this->actingAs($admin)->get('/admin/dashboard')->assertOk()
        ->assertSee('Service Desks')
        ->assertSeeInOrder(['Ticketing System', 'Immigration Counter', 'Visa Assistance', 'SRRV Desk', 'Local Tours', 'Cruise Services'])
        ->assertDontSee('Passport Assistance')->assertDontSee('Documentation Services')
        // The old figures and sections are gone.
        ->assertDontSee('Department Reports')->assertDontSee('Booking Volume')->assertDontSee('Booking Pipeline')->assertDontSee('Booked Value')->assertDontSee('Total Bookings')
        ->assertSee('Recent Bookings')->assertSee('Expiring Client Documents');
    expect($page->viewData('services'))->toHaveCount(6)->and($page->viewData('service'))->toBeNull();

    // Each opens with no data, and shows only that service.
    foreach (array_column($page->viewData('services'), 'key') as $key) {
        $this->get(route('admin.dashboard', ['service' => $key]))->assertOk()
            ->assertSee('data-service-analytics="'.$key.'"', false)->assertSee('Still to collect')->assertDontSee('Recent Bookings')->assertDontSee('Expiring Client Documents');
    }
    $this->get(route('admin.dashboard', ['service' => 'nope']))->assertOk()->assertSee('Recent Bookings');
});

test('travel revenue is what clients paid, without quotations, cancelled tickets or cruises', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $cruise = TravelPackage::create(['title' => 'Fly & Cruise', 'duration' => '5 Days', 'price' => '₱957', 'rating' => 5, 'image' => 'x.jpg', 'description' => 'Test', 'category' => 'cruise']);

    reportTicket($admin, ['package_type' => 'without_package', 'amount_paid' => 1000]);
    reportTicket($admin, ['package_type' => 'with_package', 'status' => 'issued', 'amount_paid' => 5000]);
    reportTicket($admin, ['status' => 'cancelled', 'amount_paid' => 4000]);
    reportTicket($admin, ['is_quotation' => true, 'total_amount' => 99000]);
    reportTicket($admin, ['package_type' => 'with_package', 'travel_package_id' => $cruise->id, 'amount_paid' => 2500]);

    expect(serviceCard($admin, 'ticketing'))->revenue->toBe(['PHP' => 6000.0])->files->toBe(3)
        ->and(serviceCard($admin, 'cruise'))->revenue->toBe(['PHP' => 2500.0])->files->toBe(1);

    $travel = $this->get(route('admin.dashboard', ['service' => 'ticketing']))->assertOk()->assertSee('₱6,000')->viewData('service');
    expect($travel['outstanding'])->toBe(['PHP' => 4000.0])
        ->and($travel['states'])->toBe(['open' => 1, 'done' => 1, 'cancelled' => 1])
        ->and($travel['payments'])->toBe(['paid' => 1, 'partial' => 1, 'unpaid' => 0])
        ->and(collect($travel['breakdown'])->pluck('revenue', 'label')->all())->toBe(['Tour packages' => ['PHP' => 5000.0], 'Domestic flights' => ['PHP' => 1000.0]]);
});

test('money counts on the day it was received, and once', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    // Opened in October, paid in October and today: 500 of it was on the file before payments were recorded.
    $file = reportVisa($admin, ['total_amount' => 8000, 'amount_paid' => 3500]);
    $file->forceFill(['created_at' => now()->subDays(60)])->saveQuietly();
    $file->payments()->create(['amount' => 1000, 'method' => 'cash', 'received_at' => now()->subDays(59)]);
    $file->payments()->create(['amount' => 2000, 'method' => 'cash', 'received_at' => now()]);

    expect(serviceCard($admin, 'visa')['revenue'])->toBe(['PHP' => 3500.0])
        ->and(serviceCard($admin, 'visa', ['range' => 'today']))->revenue->toBe(['PHP' => 2000.0])->files->toBe(0)
        ->and(serviceCard($admin, 'visa', ['from' => now()->subDays(60)->toDateString(), 'to' => now()->subDays(59)->toDateString()]))->revenue->toBe(['PHP' => 1500.0])->files->toBe(1)->change->toBeNull();

    // Against the seven days before: 2,000 from 1,000.
    $file->payments()->create(['amount' => 1000, 'method' => 'cash', 'received_at' => now()->subDays(9)]);
    $file->update(['amount_paid' => 4500]);
    expect(serviceCard($admin, 'visa', ['range' => '7d'])['change'])->toBe(100);

    $trend = $this->get(route('admin.dashboard', ['service' => 'visa', 'range' => '7d']))->viewData('service')['trend'];
    expect($trend)->toHaveCount(7)->and(array_sum(array_column($trend, 'PHP')))->toBe(2000.0);
});

test('the Visa Assistance desk adds its passport and citizenship files, and dollars are kept apart from pesos', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    reportVisa($admin, ['status' => 'released', 'amount_paid' => 8000]);
    reportVisa($admin, ['service_type' => 'e_visa', 'destination_country' => 'Vietnam', 'amount_paid' => 3000]);
    reportVisa($admin, ['currency' => 'USD', 'total_amount' => 200, 'amount_paid' => 50]);
    reportVisa($admin, ['status' => 'cancelled', 'amount_paid' => 500]);
    reportVisa($admin, ['service_type' => 'passporting', 'passport_type' => 'foreign', 'amount_paid' => 1200]);
    reportVisa($admin, ['service_type' => 'citizenship', 'purpose' => 'crba', 'amount_paid' => 700]);

    expect(serviceCard($admin, 'visa'))->revenue->toBe(['PHP' => 12900.0, 'USD' => 50.0])->files->toBe(6);
    $this->get(route('admin.dashboard'))->assertSee('+ US$50');
    $visa = $this->get(route('admin.dashboard', ['service' => 'visa']))->assertSee('₱12,900 + US$50')
        ->assertSee('E-Visa · Vietnam')->assertSee('Foreign passport')->viewData('service');
    expect(collect($visa['breakdown'])->pluck('revenue', 'label')->get('Foreign passport'))->toBe(['PHP' => 1200.0]);
});

test('srrv adds applications and renewals, each payment once in its own currency', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    reportRetiree($admin, ['amount_paid' => 400]);
    reportRetiree($admin, ['status' => 'cancelled', 'amount_paid' => 900]);
    $renewal = SrrvRenewal::create(['reference' => 'REN-000001', 'retiree_name' => 'Ramon Dela Cruz', 'visa_class' => 'classic', 'status' => 'pending', 'fee_amount' => 360, 'fee_paid' => 360,
        'service_fee' => 2000, 'service_currency' => 'PHP', 'amount_paid' => 1500, 'currency' => 'USD', 'created_by' => $admin->id]);
    $renewal->payments()->create(['amount' => 360, 'currency' => 'USD', 'method' => 'cash', 'received_at' => now()]);
    $renewal->payments()->create(['amount' => 1500, 'currency' => 'PHP', 'method' => 'cash', 'received_at' => now()]);

    expect(serviceCard($admin, 'srrv')['revenue'])->toBe(['PHP' => 1500.0, 'USD' => 760.0]);
    $srrv = $this->get(route('admin.dashboard', ['service' => 'srrv']))->assertOk()->viewData('service');
    expect($srrv['outstanding'])->toBe(['PHP' => 500.0, 'USD' => 600.0]);
});

test('immigration counts extensions less refunds, and local tours their own payments', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $client = ImmigrationClient::factory()->create();
    ImmigrationClientExtension::factory()->create(['immigration_client_id' => $client->id, 'extension_date' => now()->toDateString(), 'estimated_cost' => 5000, 'amount_paid' => 4500, 'refund' => 500]);
    $tour = LocalTourBooking::create(['reference' => 'LT-1', 'tour' => 'puning', 'status' => 'supplier', 'lead_guest_name' => 'Ana Cruz', 'created_by' => $admin->id]);
    $tour->forceFill(['total_amount' => 9000, 'amount_paid' => 4000])->save();
    $tour->payments()->create(['amount' => 4000, 'method' => 'cash', 'received_at' => now()]);

    expect(serviceCard($admin, 'immigration'))->revenue->toBe(['PHP' => 4000.0])->files->toBe(1)
        ->and(serviceCard($admin, 'local_tours'))->revenue->toBe(['PHP' => 4000.0])->files->toBe(1);
    $this->get(route('admin.dashboard', ['service' => 'local_tours']))->assertSee('Puning Hot Spring')->assertSee('Ana Cruz');
    $this->get(route('admin.dashboard', ['service' => 'immigration']))->assertOk()->assertSee($client->full_name);
});

test('agents only see the services they can open, counting their own files', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $agent = User::factory()->create(['role' => 'agent', 'allowed_pages' => ['dashboard', 'bookings', 'ticketing']]);

    reportTicket($admin, ['amount_paid' => 5000]);
    reportTicket($agent, ['amount_paid' => 700]);
    reportTicket($agent);
    reportVisa($admin, ['amount_paid' => 8000]);

    $page = $this->actingAs($agent)->get('/admin/dashboard')->assertOk();
    expect(array_column($page->viewData('services'), 'key'))->toBe(['ticketing', 'cruise'])
        ->and(serviceCard($agent, 'ticketing'))->revenue->toBe(['PHP' => 700.0])->files->toBe(2);
    // A service they cannot open stays closed.
    $this->get(route('admin.dashboard', ['service' => 'visa']))->assertOk()->assertDontSee('data-service-analytics', false);
});

test('the dashboard amounts start blurred, with a button to unhide them', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    reportVisa($admin, ['amount_paid' => 8000]);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
        ->assertSee('class="money-hidden', false)->assertSee('data-money-toggle', false)->assertSee('Unhide amounts')->assertSee('Hide amounts')
        ->assertSee('<span class="money-blur block text-[28px]', false)
        // Unhide must remove the class the page starts with: the object form of :class does, a string does not.
        ->assertSee(":class=\"{ 'money-hidden': ! shown }\"", false)
        // Hidden first every time: nothing remembers an earlier Unhide.
        ->assertSee('shown: false', false)->assertDontSee("localStorage.getItem('amega.dashboard.amounts')", false);

    // The analytics page blurs its money too, but not its counts.
    $page = $this->get(route('admin.dashboard', ['service' => 'visa']))->assertOk()->getContent();
    expect(substr_count($page, 'money-blur'))->toBeGreaterThan(4)
        ->and($page)->toMatch('/money-blur mt-2 text-2xl[^>]*>₱8,000/');
});
