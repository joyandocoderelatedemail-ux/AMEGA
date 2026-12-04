<?php

use App\Models\Airline;
use App\Models\TicketBooking;
use App\Models\User;
use App\Notifications\TicketBookedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

function multiCityTicket(User $agent, array $legs): TicketBooking
{
    return TicketBooking::create([
        'booking_reference' => 'TKT-INT-'.fake()->unique()->numerify('########'),
        'created_by' => $agent->id,
        'travel_type' => 'international',
        'trip_type' => 'multi_city',
        'origin' => 'Manila (MNL)',
        'destination' => 'Tokyo (NRT)',
        'departure_date' => now()->addDays(20)->toDateString(),
        'multi_city_segments' => $legs,
        'total_passengers' => 1,
        'adults_count' => 1,
        'contact_name' => 'Maria Santos',
        'contact_email' => 'maria@example.com',
        'contact_phone' => '09171234567',
        'total_amount' => 30000,
    ]);
}

test('multi-city legs come out in travel order, with a chained route', function () {
    $ticket = multiCityTicket(User::factory()->create(['role' => 'ticketing']), [
        ['from' => 'KIX', 'to' => 'MNL', 'date' => now()->addDays(30)->toDateString()],
        ['from' => 'MNL', 'to' => 'NRT', 'date' => now()->addDays(20)->toDateString()],
        ['from' => 'NRT', 'to' => 'KIX', 'date' => now()->addDays(25)->toDateString()],
        ['from' => '', 'to' => ''],
    ]);

    expect(array_column($ticket->multiCityLegs(), 'from'))->toBe(['MNL', 'NRT', 'KIX'])
        ->and($ticket->routeSummary())->toBe('MNL → NRT → KIX → MNL')
        ->and($ticket->itineraryLines()[0])->toStartWith('1. MNL → NRT · ');

    // Without a date on every leg, the order entered is kept.
    $undated = multiCityTicket(User::factory()->create(['role' => 'ticketing']), [
        ['from' => 'CEB', 'to' => 'DVO', 'date' => null],
        ['from' => 'MNL', 'to' => 'CEB', 'date' => now()->addDays(20)->toDateString()],
    ]);
    expect(array_column($undated->multiCityLegs(), 'from'))->toBe(['CEB', 'MNL'])
        ->and($undated->routeSummary())->toBe('CEB → DVO, MNL → CEB');
});

test('the booking email and the ticket page list every leg in order', function () {
    $agent = User::factory()->create(['role' => 'ticketing']);
    $ticket = multiCityTicket($agent, [
        ['from' => 'NRT', 'to' => 'KIX', 'date' => now()->addDays(25)->toDateString()],
        ['from' => 'MNL', 'to' => 'NRT', 'date' => now()->addDays(20)->toDateString()],
    ]);

    $mail = (new TicketBookedNotification($ticket))->toMail($ticket);
    $text = implode("\n", $mail->introLines);
    expect($text)->toContain('**Itinerary:**')
        ->and(strpos($text, '1. MNL → NRT'))->toBeLessThan(strpos($text, '2. NRT → KIX'));

    $this->actingAs($agent)->get(route('ticketing.tickets.show', $ticket))
        ->assertOk()
        ->assertSeeInOrder(['1. MNL &rarr; NRT', '2. NRT &rarr; KIX'], false);
});

test('the review step lists the multi-city legs', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'ticketing']))->get(route('ticketing.tickets.create'))->getContent();

    expect($html)->toContain('get orderedLegs()')
        ->toContain('x-for="(leg, i) in orderedLegs"');
});

/** A multi-city booking as the wizard sends it: two segments, each with its own flight. */
function multiCityBookingPayload(array $segmentOverrides = []): array
{
    $segments = array_replace_recursive([
        ['from' => 'MNL', 'to' => 'NRT', 'date' => now()->addDays(20)->toDateString(), 'flight_number' => '5j 5054', 'departure_time' => '08:00', 'arrival_time' => '13:30'],
        ['from' => 'NRT', 'to' => 'KIX', 'date' => now()->addDays(25)->toDateString(), 'flight_number' => 'JL 123', 'departure_time' => '17:10', 'arrival_time' => '18:25'],
    ], $segmentOverrides);

    return [
        ...bookingFlight(),
        'flight_number' => '', 'departure_time' => '', 'arrival_time' => '',
        'travel_type' => 'domestic', 'package_type' => 'without_package', 'origin' => 'MNL', 'destination' => 'KIX',
        'trip_type' => 'multi_city', 'travel_class' => 'economy', 'departure_date' => now()->addDays(20)->toDateString(),
        'multi_city_segments' => $segments,
        'total_passengers' => 1, 'adults_count' => 1, 'children_count' => 0, 'infants_count' => 0,
        'contact_name' => 'Arthur Dent', 'contact_email' => 'arthur@example.com', 'contact_phone' => '+63 920 444 5555',
        'passengers' => [['passport_expiry_date' => now()->addYears(3)->toDateString(), 'passenger_type' => 'adult', 'first_name' => 'Arthur', 'last_name' => 'Dent', 'gender' => 'male',
            'government_id_file' => UploadedFile::fake()->image('id.jpg')]],
    ];
}

test('each multi-city segment is booked with its own flight no. and times; the booking keeps the first', function () {
    Notification::fake();
    $agent = User::factory()->create(['role' => 'ticketing']);

    $this->actingAs($agent)->post(route('ticketing.tickets.store'), multiCityBookingPayload())->assertSessionHasNoErrors();

    $ticket = TicketBooking::latest('id')->first();
    expect($ticket->multi_city_segments[1])->toMatchArray(['flight_number' => 'JL123', 'departure_time' => '17:10', 'arrival_time' => '18:25'])
        ->and($ticket->flight_number)->toBe('5J5054')->and(substr((string) $ticket->departure_time, 0, 5))->toBe('08:00');

    $legs = $ticket->itineraryLegs();
    expect($legs[0])->toMatchArray(['flight' => '5J5054', 'departs' => '8:00 AM', 'arrives' => '1:30 PM'])
        ->and($legs[1])->toMatchArray(['flight' => 'JL123', 'departs' => '5:10 PM', 'arrives' => '6:25 PM'])
        ->and($ticket->itineraryLines()[1])->toContain('JL123 5:10 PM – 6:25 PM');

    $this->actingAs($agent)->get(route('ticketing.tickets.voucher', $ticket))->assertOk()
        ->assertSeeInOrder(['5J5054', '8:00 AM', 'JL123', '5:10 PM']);

    // A segment without its flight is refused.
    $this->actingAs($agent)->post(route('ticketing.tickets.store'), multiCityBookingPayload([1 => ['flight_number' => '', 'arrival_time' => '']]))
        ->assertSessionHasErrors(['multi_city_segments.1.flight_number', 'multi_city_segments.1.arrival_time']);
});

test('a multi-city ticket is issued with a flight for every segment and one booking code', function () {
    Notification::fake();
    $agent = User::factory()->create(['role' => 'ticketing']);
    $ticket = multiCityTicket($agent, [
        ['from' => 'MNL', 'to' => 'NRT', 'date' => now()->addDays(20)->toDateString(), 'flight_number' => '5J5054', 'departure_time' => '08:00', 'arrival_time' => '13:30'],
        ['from' => 'NRT', 'to' => 'KIX', 'date' => now()->addDays(25)->toDateString(), 'flight_number' => 'JL123', 'departure_time' => '17:10', 'arrival_time' => '18:25'],
    ]);
    $ticket->forceFill(['approval_status' => 'approved', 'total_amount' => 10000])->save();
    $ticket->recordPayment(10000);

    $page = $this->actingAs($agent)->get(route('ticketing.tickets.show', $ticket))->assertOk();
    $page->assertSee('Flight 1: MNL → NRT', false)->assertSee('name="multi_city_segments[1][flight_number]"', false)->assertSee('value="JL123"', false)
        ->assertDontSee('id="issue_flight_number"', false);

    $flight = ['data_privacy_consent' => '1', 'airline_id' => Airline::factory()->create()->id, 'airline_pnr' => 'QWE4RT'];
    $this->actingAs($agent)->post(route('ticketing.tickets.issue', $ticket), $flight + ['multi_city_segments' => [['flight_number' => '5J 5054', 'departure_time' => '08:00', 'arrival_time' => '13:30'], ['flight_number' => '']]])
        ->assertSessionHasErrors(['multi_city_segments.1.flight_number', 'multi_city_segments.1.departure_time']);

    $this->actingAs($agent)->post(route('ticketing.tickets.issue', $ticket), $flight + ['multi_city_segments' => [
        ['flight_number' => '5J 5054', 'departure_time' => '08:05', 'arrival_time' => '13:30'],
        ['flight_number' => 'JL 124', 'departure_time' => '19:00', 'arrival_time' => '20:15'],
    ]])->assertSessionHasNoErrors();

    $ticket->refresh();
    expect($ticket->isIssued())->toBeTrue()->and($ticket->airline_pnr)->toBe('QWE4RT')
        ->and($ticket->multi_city_segments[1])->toMatchArray(['from' => 'NRT', 'to' => 'KIX', 'flight_number' => 'JL124', 'departure_time' => '19:00'])
        ->and($ticket->flight_number)->toBe('5J5054')->and(substr((string) $ticket->departure_time, 0, 5))->toBe('08:05');
});

test('a multi-city file saved before segments had flights keeps its one flight on the first segment', function () {
    $ticket = multiCityTicket(User::factory()->create(['role' => 'ticketing']), [
        ['from' => 'MNL', 'to' => 'NRT', 'date' => now()->addDays(20)->toDateString()],
        ['from' => 'NRT', 'to' => 'KIX', 'date' => now()->addDays(25)->toDateString()],
    ]);
    $ticket->forceFill(['flight_number' => '5J5054', 'departure_time' => '08:00', 'arrival_time' => '13:30'])->save();

    $legs = $ticket->fresh()->itineraryLegs();
    expect($legs[0])->toMatchArray(['flight' => '5J5054', 'departs' => '8:00 AM'])
        ->and($legs[1])->toMatchArray(['flight' => null, 'departs' => null]);
});

test('the wizard asks for a flight no. and times on every multi-city segment', function () {
    $html = $this->actingAs(User::factory()->create(['role' => 'ticketing']))->get(route('ticketing.tickets.create'))->getContent();

    expect($html)->toContain("'multi_city_segments[' + sidx + '][flight_number]'")
        ->toContain("'multi_city_segments[' + sidx + '][departure_time]'")
        ->toContain("'multi_city_segments[' + sidx + '][arrival_time]'")
        ->toContain("errors[key + 'flight_number']");
});

test('each multi-city segment can fly its own airline, falling back to the main one', function () {
    Notification::fake();
    $agent = User::factory()->create(['role' => 'ticketing']);
    $korean = Airline::factory()->create(['name' => 'Korean Air']);

    $payload = multiCityBookingPayload([1 => ['airline_id' => $korean->id]]);
    $this->actingAs($agent)->post(route('ticketing.tickets.store'), $payload)->assertSessionHasNoErrors();

    $ticket = TicketBooking::latest('id')->first();
    $main = $ticket->airline->name;
    expect($ticket->multi_city_segments[0]['airline_id'])->toBeNull()
        ->and($ticket->multi_city_segments[1]['airline_id'])->toBe($korean->id)
        ->and(array_column($ticket->itineraryLegs(), 'airline'))->toBe([$main, 'Korean Air']);

    $this->actingAs($agent)->get(route('ticketing.tickets.voucher', $ticket))->assertOk()->assertSee('Korean Air');

    // An airline that does not exist is refused.
    $this->actingAs($agent)->post(route('ticketing.tickets.store'), multiCityBookingPayload([1 => ['airline_id' => 999999]]))
        ->assertSessionHasErrors('multi_city_segments.1.airline_id');

    $html = $this->actingAs($agent)->get(route('ticketing.tickets.create'))->getContent();
    expect($html)->toContain("'multi_city_segments[' + sidx + '][airline_id]'");
});
