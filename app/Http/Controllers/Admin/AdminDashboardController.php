<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\Testimonial;
use App\Models\TicketBooking;
use App\Models\TravelPackage;
use App\Models\User;
use App\Services\DepartmentReportService;
use App\Services\StaffActivityService;
use App\Support\ClientExpiries;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * A range up to this many days is charted day by day; longer ones by month.
     */
    private const DAILY_CHART_MAX_DAYS = 62;

    /**
     * The most months a long range charts, counting back from its end.
     */
    private const CHART_MAX_MONTHS = 24;

    /**
     * Display the main administrator dashboard overview.
     *
     * Every figure handed to the view is derived from the database and limited
     * to the date range picked at the top of the page (all time by default).
     * Where there is no data the honest answer is zero — the dashboard renders
     * an empty state rather than a plausible-looking placeholder, because an
     * operations screen that invents numbers is worse than one that admits it
     * has none.
     */
    public function index(Request $request, DepartmentReportService $departmentReports, StaffActivityService $staffActivity): View
    {
        $range = DateRange::fromRequest($request);

        // A booking request sent from the website is an inquiry, not a booking: nothing is held or paid
        // until the desk books it as a ticket, and from then on it counts once, as that ticket.
        $websiteRequests = fn () => $range->apply(Booking::query()->notTicketed());
        $tickets = fn () => $range->apply(TicketBooking::query());
        // Package tickets (a ready-made or customized package) and flight-only tickets.
        $packageTickets = fn () => $tickets()->where('package_type', '!=', 'without_package');

        $stats = [
            'total_bookings' => $tickets()->count(),
            'package_bookings' => $packageTickets()->count(),
            'website_requests' => $websiteRequests()->count(),
            'total_inquiries' => $range->apply(Inquiry::query())->count() + $websiteRequests()->count(),
            'total_packages' => TravelPackage::count(),
            'total_destinations' => Destination::count(),
            'total_users' => User::count(),
            'total_services' => Service::count(),
            'total_testimonials' => Testimonial::count(),
        ];

        // Quotations (nothing booked yet) are left out of where the bookings stand and of the payments.
        $payingTickets = fn () => $tickets()->where('is_quotation', false);
        $bookingStatusCounts = [
            'pending' => $payingTickets()->where('status', TicketBooking::STATUS_PENDING)->count(),
            'confirmed' => $payingTickets()->where('status', TicketBooking::STATUS_CONFIRMED)->count(),
            'issued' => $payingTickets()->where('status', TicketBooking::STATUS_ISSUED)->count(),
            'cancelled' => $payingTickets()->where('status', TicketBooking::STATUS_CANCELLED)->count(),
        ];

        // A ticket that is partly paid counts as a deposit; cancelled tickets owe nothing.
        $owingTickets = fn () => $payingTickets()->where('status', '!=', TicketBooking::STATUS_CANCELLED);
        $paymentStatusCounts = [
            'fully_paid' => $owingTickets()->where('payment_status', TicketBooking::PAYMENT_FULL)->count(),
            'deposit_paid' => $owingTickets()->where('payment_status', TicketBooking::PAYMENT_PARTIAL)->count(),
            'unpaid' => $owingTickets()->where('payment_status', TicketBooking::PAYMENT_UNPAID)->count(),
        ];

        $ticketBookingsCount = $stats['total_bookings'] - $stats['package_bookings'];
        $totalBookingsCount = $stats['total_bookings'];
        $totalPassengers = (int) $tickets()->sum('total_passengers');

        // Share of the inquiries (contact messages and website booking requests) that became a booking:
        // the website requests the desk booked as tickets.
        $converted = $range->apply(Booking::query()->whereNotNull('ticket_booking_id'))->count();
        $funnelTotal = $stats['total_inquiries'] + $converted;
        $conversionRate = $funnelTotal > 0
            ? round(($converted / $funnelTotal) * 100, 1)
            : 0.0;

        $avgPartySize = $totalBookingsCount > 0
            ? round($totalPassengers / $totalBookingsCount, 1)
            : 0.0;

        [$trend, $trendLabel] = $this->trend($range);

        $revenueTotal = (float) $tickets()->sum('total_amount');

        // The same figures for the period just before this one, for the change shown on each card.
        $comparison = $this->comparison($range, [
            'bookings' => $totalBookingsCount,
            'value' => $revenueTotal,
            'passengers' => $totalPassengers,
            'inquiries' => $stats['total_inquiries'],
        ]);

        $analytics = [
            'booking_statuses' => $bookingStatusCounts,
            'payment_statuses' => $paymentStatusCounts,
            'payment_total' => array_sum($paymentStatusCounts),
            'ticket_bookings_count' => $ticketBookingsCount,
            'total_bookings_all' => $totalBookingsCount,
            'total_passengers' => $totalPassengers,
            'avg_party_size' => $avgPartySize,
            'conversion_rate' => $conversionRate,
            'monthly_trend' => $trend,
            'trend_label' => $trendLabel,
            'revenue_total' => $revenueTotal,
        ];

        $recentBookings = $tickets()->latest()->take(6)->get();

        // One card per desk the viewer can open; agents see only their own files.
        $departments = $departmentReports->forUser($request->user(), $range);

        // Staff accounts and what each did in the period, for admins only.
        $staff = $request->user()->isAdmin()
            ? $staffActivity->summaries($range, $request->query('staff'), $request->query('staff_role'), 8)->withQueryString()
            : null;

        // Client documents running out: a summary that links to Reports & Analytics > Expiring Documents.
        $documents = ClientExpiries::all();
        $expiring = [
            'expired' => $documents->where('days', '<', 0)->count(),
            'month' => $documents->filter(fn (array $row) => $row['days'] >= 0 && $row['days'] <= 30)->count(),
            'soonest' => $documents->filter(fn (array $row) => $row['days'] >= 0)->take(5)->values(),
        ];

        return view('admin.dashboard', compact('stats', 'analytics', 'comparison', 'recentBookings', 'departments', 'range', 'staff', 'expiring'));
    }

    /**
     * Each key figure's change against the period of equal length just before the range
     * (up to today for a range that runs into the future, such as "This year").
     * All time has nothing to compare with; a previous figure of zero gives no percentage.
     *
     * @param  array{bookings: int, value: float, passengers: int, inquiries: int}  $current
     * @return array{label: ?string, changes: array<string, ?int>}
     */
    private function comparison(DateRange $range, array $current): array
    {
        if ($range->isAllTime()) {
            return ['label' => null, 'changes' => array_fill_keys(array_keys($current), null)];
        }

        $end = $range->to->lt(now()) ? $range->to->copy() : now();
        $seconds = max(1, (int) $range->from->diffInSeconds($end));
        $previous = new DateRange('custom', $range->from->copy()->subSeconds($seconds), $range->from->copy()->subSecond());
        $days = max(1, (int) ceil($seconds / 86400));

        $before = [
            'bookings' => $previous->apply(TicketBooking::query())->count(),
            'value' => (float) $previous->apply(TicketBooking::query())->sum('total_amount'),
            'passengers' => (int) $previous->apply(TicketBooking::query())->sum('total_passengers'),
            'inquiries' => $previous->apply(Inquiry::query())->count() + $previous->apply(Booking::query()->notTicketed())->count(),
        ];

        $changes = [];
        foreach ($current as $key => $value) {
            $changes[$key] = $before[$key] > 0 ? (int) round((($value - $before[$key]) / $before[$key]) * 100) : null;
        }

        return ['label' => $days === 1 ? 'vs the day before' : "vs the previous {$days} days", 'changes' => $changes];
    }

    /**
     * Bookings charted over the period: the last six months for all time,
     * day by day for a short range, month by month for a long one.
     *
     * @return array{0: list<array{month: string, year: string, count: int, pax: int, revenue: float, revenue_k: float, packages: array{count: int, pax: int, revenue: float}, tickets: array{count: int, pax: int, revenue: float}}>, 1: string}
     */
    private function trend(DateRange $range): array
    {
        if ($range->isAllTime()) {
            $from = now()->subMonths(5)->startOfMonth();
            $to = now()->endOfMonth();
            $label = 'Last six months';
        } else {
            [$from, $to, $label] = [$range->from->copy(), $range->to->copy(), $range->label()];
        }

        $daily = ! $range->isAllTime() && $from->diffInDays($to) < self::DAILY_CHART_MAX_DAYS;

        if (! $daily) {
            $from = $from->copy()->startOfMonth();
            $earliest = $to->copy()->startOfMonth()->subMonths(self::CHART_MAX_MONTHS - 1);
            $from = $from->lt($earliest) ? $earliest : $from;
        }

        $bucketOf = fn (Carbon $date): string => $date->format($daily ? 'Y-m-d' : 'Y-m');

        $buckets = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $daily ? $cursor->addDay() : $cursor->addMonthNoOverflow()) {
            $buckets[$bucketOf($cursor)] = [
                'month' => $cursor->format($daily ? 'M j' : 'M'),
                'year' => $cursor->format('Y'),
                'count' => 0,
                'pax' => 0,
                'revenue' => 0.0,
                // The same three split by source, for the stacked chart: package bookings and airline tickets.
                'packages' => ['count' => 0, 'pax' => 0, 'revenue' => 0.0],
                'tickets' => ['count' => 0, 'pax' => 0, 'revenue' => 0.0],
            ];
        }

        // Desk bookings only (website requests are inquiries), split into package and flight-only tickets.
        $rows = TicketBooking::whereBetween('created_at', [$from, $to])
            ->get(['created_at', 'package_type', 'total_passengers', 'total_amount'])
            ->map(fn (TicketBooking $t): array => [$t->package_type === 'without_package' ? 'tickets' : 'packages', $t->created_at, (int) $t->total_passengers, (float) $t->total_amount]);

        foreach ($rows as [$source, $createdAt, $pax, $revenue]) {
            $key = $bucketOf($createdAt);

            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
                $buckets[$key]['pax'] += $pax;
                $buckets[$key]['revenue'] += $revenue;
                $buckets[$key][$source]['count']++;
                $buckets[$key][$source]['pax'] += $pax;
                $buckets[$key][$source]['revenue'] += $revenue;
            }
        }

        $trend = array_map(fn (array $bucket): array => $bucket + ['revenue_k' => round($bucket['revenue'] / 1000, 1)], array_values($buckets));

        return [$trend, $label];
    }
}
