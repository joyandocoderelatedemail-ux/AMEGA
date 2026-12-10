<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TicketBooking;
use App\Services\CoreServiceReport;
use App\Services\StaffActivityService;
use App\Support\ClientExpiries;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * Display the main administrator dashboard overview.
     *
     * A card per service desk with its revenue; ?service= opens that service's own analytics in place of the rest of
     * the page. Every figure is derived from the database and limited to the date range picked at the top of the page
     * (all time by default). Where there is no data the honest answer is zero: the dashboard renders an empty state
     * rather than a plausible-looking placeholder.
     */
    public function index(Request $request, CoreServiceReport $report, StaffActivityService $staffActivity): View
    {
        $range = DateRange::fromRequest($request);

        // The services the viewer can open; staff see the figures of the files they can see.
        $services = $report->cards($request->user(), $range);
        $open = (string) $request->query('service');
        $service = in_array($open, array_column($services, 'key'), true) ? $report->detail($open, $range) : null;

        // One service's analytics fill the page: the rest is not worked out.
        if ($service) {
            return view('admin.dashboard', ['range' => $range, 'services' => $services, 'service' => $service]);
        }

        $tickets = fn () => $range->apply(TicketBooking::query());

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

        return view('admin.dashboard', [
            'range' => $range,
            'services' => $services,
            'service' => null,
            'recentBookings' => $tickets()->latest()->take(6)->get(),
            'totalBookings' => $tickets()->count(),
            'staff' => $staff,
            'expiring' => $expiring,
        ]);
    }
}
