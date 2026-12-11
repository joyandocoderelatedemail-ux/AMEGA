<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\TravelPackage;
use App\Support\SpamTrap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BookingController extends Controller
{
    /**
     * Store a new booking request in the database.
     */
    public function store(Request $request)
    {
        // Online booking is not open yet (config website.online_booking): nothing is booked.
        if (! config('website.online_booking')) {
            return back()->with('error', 'Online booking is coming soon. To book now, call or email us: '.config('website.booking_contact'));
        }

        $validated = $request->validate([
            'travel_package_id' => 'required|exists:travel_packages,id',
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'required|string|max:255',
            'travel_date' => 'required|date|after_or_equal:today',
            'number_of_passengers' => 'required|integer|min:1|max:50',
            'special_requests' => 'nullable|string|max:5000',
        ]);

        // A bot is told it worked, so it has no reason to try again differently; nothing is booked.
        if (SpamTrap::caught($request)) {
            return back()->with('success', 'Your booking request has been submitted successfully!');
        }

        $package = TravelPackage::findOrFail($validated['travel_package_id']);

        $passengers = (int) $validated['number_of_passengers'];

        // A package with scheduled departures only sells those dates, while slots last.
        if ($package->upcomingDepartures()->exists()) {
            $departure = $package->upcomingDepartures()
                ->whereDate('departure_date', $validated['travel_date'])->first();

            if (! $departure) {
                return back()->withInput()->withErrors(['travel_date' => 'Please choose one of the available departure dates.']);
            }

            if ($passengers > $departure->slotsLeft()) {
                return back()->withInput()->withErrors([
                    'number_of_passengers' => $departure->slotsLeft() > 0
                        ? "Only {$departure->slotsLeft()} slot(s) left on that date."
                        : 'That departure is fully booked.',
                ]);
            }
        }

        $reference = Booking::generateReference();

        // The package price is per person, so the amount owed is the price
        // multiplied by the party size. Previously the total was simply a copy
        // of the package's display price, so fifty passengers billed as one.
        $amountDue = $package->hasNumericPrice()
            ? round((float) $package->price_amount * $passengers, 2)
            : null;

        $booking = Booking::create([
            'booking_reference' => $reference,
            'user_id' => Auth::id(),
            'travel_package_id' => $package->id,
            'customer_name' => $validated['customer_name'],
            'customer_email' => $validated['customer_email'],
            'customer_phone' => $validated['customer_phone'],
            'travel_date' => $validated['travel_date'],
            'number_of_passengers' => $passengers,
            'special_requests' => $validated['special_requests'] ?? null,
            'amount_due' => $amountDue,
            'currency' => $package->price_currency ?: 'PHP',
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        return redirect()->route('bookings.confirmation', $booking->booking_reference)
            ->with('success', 'Your booking request has been submitted successfully!');
    }

    /**
     * Display official booking confirmation and printable receipt.
     */
    public function confirmation($reference)
    {
        $booking = Booking::with('travelPackage')->where('booking_reference', $reference)->firstOrFail();

        return view('bookings.confirmation', compact('booking'));
    }
}
