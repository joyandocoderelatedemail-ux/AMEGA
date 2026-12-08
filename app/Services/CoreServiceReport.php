<?php

namespace App\Services;

use App\Models\CruiseBooking;
use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationOverstay;
use App\Models\ImmigrationPetition;
use App\Models\ImmigrationRestamping;
use App\Models\LocalTourBooking;
use App\Models\SrrvApplication;
use App\Models\SrrvRenewal;
use App\Models\SrrvServiceRequest;
use App\Models\TicketBooking;
use App\Models\TouristVisaApplication;
use App\Models\User;
use App\Models\VisaApplication;
use App\Support\DateRange;
use App\Support\ImmigrationCases;
use App\Support\LocalTours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The admin dashboard's analytics, one core service at a time: the eight services the website offers.
 *
 * Revenue is the money clients have paid, on the day it was received, less refunds; cancelled files and quotations are
 * left out. It is kept per currency (pesos and US dollars are never added together). Money put on a file before payments
 * were recorded one by one counts on the day the file was opened. "Still to collect" is what the files opened in the
 * period still owe.
 *
 * The desks' own scopes apply, so staff who see only their own files get the figures of those files.
 *
 * @phpstan-type Money array<string, float>
 * @phpstan-type FileRow array{kind: string, state: string, reference: string, client: string, opened: Carbon, url: string,
 *     billed: Money, paid: Money, entries: list<array{0: Carbon, 1: string, 2: float}>}
 */
class CoreServiceReport
{
    /** Each core service: its name on the website, its icon, the page that opens it, and what one of its files is called. */
    public const SERVICES = [
        'travel' => ['label' => 'Travel Services', 'icon' => 'plane', 'page' => 'ticketing', 'unit' => 'booking', 'about' => 'Flights and tour packages'],
        'local_tours' => ['label' => 'Local Tour Services', 'icon' => 'map-pin', 'page' => 'local_tours', 'unit' => 'booking', 'about' => 'Tours around Pampanga and nearby'],
        'cruise' => ['label' => 'Cruise Services', 'icon' => 'ship', 'page' => 'cruise_services', 'unit' => 'booking', 'about' => 'Cruise packages and the cruise desk'],
        'visa' => ['label' => 'Visa Assistance', 'icon' => 'stamp', 'page' => 'visa_assistance', 'unit' => 'file', 'about' => 'Non-Immigrant and E-Visa'],
        'passport' => ['label' => 'Passport Assistance', 'icon' => 'book-user', 'page' => 'visa_assistance', 'unit' => 'file', 'about' => 'Philippine and foreign passports'],
        'immigration' => ['label' => 'Immigration Services', 'icon' => 'shield-check', 'page' => 'immigration', 'unit' => 'transaction', 'about' => 'Visa extensions and BI cases'],
        'srrv' => ['label' => 'PRA - Retirement Visa', 'icon' => 'award', 'page' => 'srrv', 'unit' => 'file', 'about' => 'SRRV applications, renewals and requests'],
        'documentation' => ['label' => 'Documentation Services', 'icon' => 'file-text', 'page' => 'visa_assistance', 'unit' => 'file', 'about' => 'US citizenship claims'],
    ];

    /** A range up to this many days is charted day by day; longer ones by month. */
    private const DAILY_CHART_MAX_DAYS = 62;

    /** The most months a long range charts, counting back from its end. */
    private const CHART_MAX_MONTHS = 24;

    /** @var array<string, Collection<int, FileRow>> */
    private array $files = [];

    /**
     * The services this user may open.
     *
     * @return list<string>
     */
    public static function keysFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::SERVICES), fn (string $key): bool => $user->canAccessPage(self::SERVICES[$key]['page'])
            // A cruise sold as a package is booked at the ticketing desk.
            || ($key === 'cruise' && $user->canAccessPage('ticketing'))));
    }

    /**
     * A card for each service the user may open: its revenue and files in the period, and the change against the period
     * of equal length just before.
     *
     * @return list<array{key: string, label: string, icon: string, about: string, unit: string, revenue: Money, files: int, change: ?int}>
     */
    public function cards(User $user, DateRange $range): array
    {
        $previous = $this->previous($range);

        return array_map(function (string $key) use ($range, $previous): array {
            $revenue = $this->revenue($key, $range);
            $before = $previous ? ($this->revenue($key, $previous)['PHP'] ?? 0.0) : 0.0;

            return ['key' => $key] + self::SERVICES[$key] + [
                'revenue' => $revenue,
                'files' => $this->opened($key, $range)->count(),
                'change' => $before > 0 ? (int) round((($revenue['PHP'] ?? 0.0) - $before) / $before * 100) : null,
            ];
        }, self::keysFor($user));
    }

    /**
     * One service's own analytics for the period.
     *
     * @return array<string, mixed>
     */
    public function detail(string $key, DateRange $range): array
    {
        $opened = $this->opened($key, $range);
        $active = $opened->where('state', '!=', 'cancelled');

        $owed = fn (array $row): array => collect($row['billed'])
            ->map(fn (float $amount, string $currency): float => max(0.0, round($amount - ($row['paid'][$currency] ?? 0.0), 2)))->all();
        $isPaid = fn (array $row): bool => array_sum($row['billed']) > 0 && array_sum($owed($row)) <= 0;

        [$trend, $trendLabel] = $this->trend($key, $range);

        return ['key' => $key] + self::SERVICES[$key] + [
            'revenue' => $this->revenue($key, $range),
            'outstanding' => $this->merge($active->map($owed)->all()),
            'files' => $opened->count(),
            'states' => ['open' => $opened->where('state', 'open')->count(), 'done' => $opened->where('state', 'done')->count(), 'cancelled' => $opened->where('state', 'cancelled')->count()],
            'payments' => [
                'paid' => $active->filter($isPaid)->count(),
                'partial' => $active->filter(fn (array $row): bool => ! $isPaid($row) && array_sum($row['paid']) > 0)->count(),
                'unpaid' => $active->filter(fn (array $row): bool => array_sum($row['billed']) > 0 && array_sum($row['paid']) <= 0)->count(),
            ],
            'breakdown' => $this->breakdown($key, $range),
            'trend' => $trend,
            'trend_label' => $trendLabel,
            'recent' => $opened->sortByDesc(fn (array $row) => $row['opened']->timestamp)->take(8)->values()->all(),
        ];
    }

    /**
     * What was received on the service in the period, per currency.
     *
     * @return Money
     */
    public function revenue(string $key, DateRange $range): array
    {
        return $this->sumEntries($this->files($key), $range);
    }

    /** @return Collection<int, FileRow> the service's files opened in the period */
    private function opened(string $key, DateRange $range): Collection
    {
        return $this->files($key)->filter(fn (array $row): bool => $this->within($row['opened'], $range))->values();
    }

    /**
     * Files and revenue by the kind of work (the tours, the visa services...), the most revenue first.
     *
     * @return list<array{label: string, files: int, revenue: Money}>
     */
    private function breakdown(string $key, DateRange $range): array
    {
        return $this->files($key)->groupBy('kind')
            ->map(fn (Collection $rows, string $label): array => [
                'label' => $label,
                'files' => $rows->filter(fn (array $row): bool => $this->within($row['opened'], $range))->count(),
                'revenue' => $this->sumEntries($rows, $range),
            ])
            ->filter(fn (array $group): bool => $group['files'] > 0 || $group['revenue'] !== [])
            ->sortBy([fn (array $a, array $b) => ($b['revenue']['PHP'] ?? 0) <=> ($a['revenue']['PHP'] ?? 0), fn (array $a, array $b) => ($b['revenue']['USD'] ?? 0) <=> ($a['revenue']['USD'] ?? 0), fn (array $a, array $b) => $b['files'] <=> $a['files']])
            ->values()->all();
    }

    /**
     * The service over the period: the last six months for all time, day by day for a short range, month by month for a
     * long one.
     *
     * @return array{0: list<array{label: string, PHP: float, USD: float, files: int}>, 1: string}
     */
    private function trend(string $key, DateRange $range): array
    {
        if ($range->isAllTime()) {
            [$from, $to, $label] = [now()->startOfMonth()->subMonths(5), now()->endOfMonth(), 'Last six months'];
        } else {
            [$from, $to, $label] = [$range->from->copy(), $range->to->copy(), $range->label()];
        }

        $daily = ! $range->isAllTime() && $from->diffInDays($to) < self::DAILY_CHART_MAX_DAYS;

        if (! $daily) {
            $from = $from->startOfMonth();
            $earliest = $to->copy()->startOfMonth()->subMonths(self::CHART_MAX_MONTHS - 1);
            $from = $from->lt($earliest) ? $earliest : $from;
        }

        $bucketOf = fn (Carbon $date): string => $date->format($daily ? 'Y-m-d' : 'Y-m');

        $buckets = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $daily ? $cursor->addDay() : $cursor->addMonthNoOverflow()) {
            $buckets[$bucketOf($cursor)] = ['label' => $cursor->format($daily ? 'M j' : 'M'), 'PHP' => 0.0, 'USD' => 0.0, 'files' => 0];
        }

        foreach ($this->files($key) as $row) {
            if (isset($buckets[$bucketOf($row['opened'])])) {
                $buckets[$bucketOf($row['opened'])]['files']++;
            }
            foreach ($row['state'] === 'cancelled' ? [] : $row['entries'] as [$date, $currency, $amount]) {
                if (isset($buckets[$bucketOf($date)][$currency])) {
                    $buckets[$bucketOf($date)][$currency] += $amount;
                }
            }
        }

        return [array_values($buckets), $label];
    }

    /** The period of equal length just before this one (up to today for one that runs into the future); none for all time. */
    private function previous(DateRange $range): ?DateRange
    {
        if ($range->isAllTime()) {
            return null;
        }

        $end = $range->to->lt(now()) ? $range->to->copy() : now();
        $seconds = max(1, (int) $range->from->diffInSeconds($end));

        return new DateRange('custom', $range->from->copy()->subSeconds($seconds), $range->from->copy()->subSecond());
    }

    /**
     * @param  Collection<int, FileRow>  $rows
     * @return Money
     */
    private function sumEntries(Collection $rows, DateRange $range): array
    {
        $total = [];
        foreach ($rows as $row) {
            foreach ($row['state'] === 'cancelled' ? [] : $row['entries'] as [$date, $currency, $amount]) {
                if ($this->within($date, $range)) {
                    $total[$currency] = ($total[$currency] ?? 0.0) + $amount;
                }
            }
        }

        return $this->clean($total);
    }

    private function within(Carbon $date, DateRange $range): bool
    {
        return $range->isAllTime() || $date->between($range->from, $range->to);
    }

    /**
     * @param  array<int, Money>  $sets
     * @return Money
     */
    private function merge(array $sets): array
    {
        $total = [];
        foreach ($sets as $set) {
            foreach ($set as $currency => $amount) {
                $total[$currency] = ($total[$currency] ?? 0.0) + $amount;
            }
        }

        return $this->clean($total);
    }

    /**
     * @param  Money  $amounts
     * @return Money pesos first, nothing that is zero
     */
    private function clean(array $amounts): array
    {
        $amounts = array_filter(array_map(fn (float $amount): float => round($amount, 2), $amounts), fn (float $amount): bool => $amount !== 0.0);
        ksort($amounts);

        return $amounts;
    }

    /** @return Collection<int, FileRow> every file of the service the viewer may see, read once */
    private function files(string $key): Collection
    {
        return $this->files[$key] ??= match ($key) {
            'travel' => $this->tickets(cruise: false),
            'local_tours' => $this->localTours(),
            'cruise' => $this->tickets(cruise: true)->concat($this->cruiseDesk())->values(),
            'visa' => $this->visaFiles(['visit_visa', 'e_visa']),
            'passport' => $this->visaFiles(['passporting']),
            'immigration' => $this->immigration(),
            'srrv' => $this->srrv(),
            'documentation' => $this->visaFiles(['citizenship']),
        };
    }

    /**
     * A file as the report reads it. Each ledger is [currency, billed, paid, payments as [date, amount]]: what is on the
     * file beyond its recorded payments (entered before payments were kept) counts on the day it was opened.
     *
     * @param  list<array{0: string, 1: float, 2: float, 3: iterable<array{0: ?Carbon, 1: float}>}>  $ledgers
     * @return FileRow
     */
    private function row(string $kind, string $state, string $reference, ?string $client, ?Carbon $opened, string $url, array $ledgers): array
    {
        $opened ??= now();
        $billed = $paid = $entries = [];

        foreach ($ledgers as [$currency, $bill, $settled, $payments]) {
            $billed[$currency] = ($billed[$currency] ?? 0.0) + $bill;
            $paid[$currency] = ($paid[$currency] ?? 0.0) + $settled;
            $recorded = 0.0;
            foreach ($payments as [$date, $amount]) {
                $entries[] = [$date ?? $opened, $currency, $amount];
                $recorded += $amount;
            }
            if (abs($rest = round($settled - $recorded, 2)) > 0) {
                $entries[] = [$opened, $currency, $rest];
            }
        }

        ksort($billed);
        ksort($paid);

        return ['kind' => $kind, 'state' => $state, 'reference' => $reference, 'client' => (string) $client, 'opened' => $opened, 'url' => $url, 'billed' => $billed, 'paid' => $paid, 'entries' => $entries];
    }

    /** @return list<array{0: ?Carbon, 1: float}> */
    private function paymentsOf(Model $file, string $date = 'received_at'): array
    {
        return $file->payments->map(fn (Model $payment): array => [$payment->{$date}, (float) $payment->amount])->all();
    }

    /** Ticketing's bookings (not quotations): a cruise package is Cruise Services, everything else Travel Services. */
    private function tickets(bool $cruise): Collection
    {
        $isCruise = fn (Builder $package) => $package->where('category', 'cruise');

        return TicketBooking::query()->with('payments')->where('is_quotation', false)
            ->when($cruise, fn ($q) => $q->whereHas('travelPackage', $isCruise), fn ($q) => $q->whereDoesntHave('travelPackage', $isCruise))
            ->get()
            ->map(fn (TicketBooking $ticket): array => $this->row(
                $cruise ? 'Cruise packages' : ($ticket->package_type === 'without_package' ? ($ticket->travel_type === 'domestic' ? 'Domestic flights' : 'International flights') : 'Tour packages'),
                match ($ticket->status) {
                    TicketBooking::STATUS_ISSUED => 'done', TicketBooking::STATUS_CANCELLED => 'cancelled', default => 'open'
                },
                (string) $ticket->booking_reference, $ticket->contact_name, $ticket->created_at, route('ticketing.tickets.show', $ticket),
                [['PHP', (float) $ticket->total_amount, (float) $ticket->amount_paid, $ticket->payments->map(fn ($payment): array => [$payment->received_at, $payment->isRefund() ? -(float) $payment->amount : (float) $payment->amount])->all()]],
            ))->toBase();
    }

    /** The cruise desk's own bookings. It takes no payment yet, so they count as files only. */
    private function cruiseDesk(): Collection
    {
        return CruiseBooking::query()->get()->map(fn (CruiseBooking $booking): array => $this->row(
            'Cruise desk', $booking->status === 'cancelled' ? 'cancelled' : 'open', (string) $booking->reference, $booking->client_name, $booking->created_at, route('cruise-services.bookings.show', $booking), [],
        ))->toBase();
    }

    private function localTours(): Collection
    {
        return LocalTourBooking::query()->with('payments')->get()->map(fn (LocalTourBooking $booking): array => $this->row(
            LocalTours::TOURS[$booking->tour]['label'] ?? 'Other tours',
            match ($booking->status) {
                'completed' => 'done', 'cancelled' => 'cancelled', default => 'open'
            },
            (string) $booking->reference, $booking->lead_guest_name, $booking->created_at, route('local-tours.bookings.show', $booking),
            [['PHP', (float) $booking->total_amount, (float) $booking->amount_paid, $this->paymentsOf($booking)]],
        ))->toBase();
    }

    /** @param  list<string>  $types  the visa desk's services */
    private function visaFiles(array $types): Collection
    {
        return VisaApplication::query()->with('payments')->whereIn('service_type', $types)->get()->map(fn (VisaApplication $file): array => $this->row(
            match ($file->service_type) {
                'passporting' => $file->passport_type === 'foreign' ? 'Foreign passport' : 'Philippine passport',
                'citizenship' => VisaApplication::CLAIM_TYPES[$file->purpose] ?? 'Citizenship',
                default => VisaApplication::SERVICE_LABELS[$file->service_type].($file->destination_country ? ' · '.$file->destination_country : ''),
            },
            match ($file->status) {
                'released' => 'done', 'cancelled' => 'cancelled', default => 'open'
            },
            (string) $file->reference, $file->client_name, $file->created_at, route('visa.applications.show', $file),
            [[$file->currency ?: 'PHP', (float) $file->total_amount, (float) $file->amount_paid, $this->paymentsOf($file)]],
        ))->toBase();
    }

    /** Visa extensions, the BI cases, and the extensions once filed at the visa counter. */
    private function immigration(): Collection
    {
        $state = fn (Model $file): string => $file->released_on ? 'done' : 'open';
        $url = fn (Model $file, string $service): string => route('admin.client-sheets.edit', ['client_sheet' => $file->immigration_client_id, 'service' => $service, 'preview' => 1]);

        $extensions = ImmigrationClientExtension::query()->with(['payments', 'client'])->get()
            ->reject(fn (ImmigrationClientExtension $row): bool => $row->isBlank())
            ->map(function (ImmigrationClientExtension $row) use ($state, $url): array {
                $info = ImmigrationCases::info(ImmigrationCases::EXTENSION);

                return $this->row($info['label'], $state($row), $row->reference(), $row->client?->full_name, $row->extension_date ? Carbon::parse($row->extension_date) : $row->created_at, $url($row, $info['service']),
                    [['PHP', (float) $row->estimated_cost, $row->netAmount(), $this->paymentsOf($row)]]);
            })->toBase();

        $cases = collect([ImmigrationPetition::class, ImmigrationOverstay::class, ImmigrationRestamping::class])
            ->flatMap(fn (string $model) => $model::query()->with(['payments', 'client'])->get())
            ->map(function (Model $case) use ($state, $url): array {
                $info = ImmigrationCases::info(match (true) {
                    $case instanceof ImmigrationOverstay => 'overstay', $case instanceof ImmigrationRestamping => 'restamping', default => $case->type
                });

                return $this->row($info['label'], $state($case), $case->reference(), $case->client?->full_name, $case->created_at, $url($case, $info['service']),
                    [['PHP', (float) $case->fee, (float) $case->amount_paid, $this->paymentsOf($case)]]);
            });

        $counter = TouristVisaApplication::query()->with('payments')->get()->map(fn (TouristVisaApplication $file): array => $this->row(
            'Visa Extension (visa counter)', $file->filed_on ? 'done' : 'open', (string) $file->reference, trim($file->first_name.' '.$file->last_name), $file->created_at, route('visa.tourist-visa.edit', $file),
            [['PHP', (float) $file->total_fee, $file->amountPaid(), $this->paymentsOf($file, 'paid_on')]],
        ))->toBase();

        return $extensions->concat($cases)->concat($counter)->values();
    }

    /** New SRRV applications, ID renewals (a PRA fee in dollars, a service fee in pesos) and the PRA requests. */
    private function srrv(): Collection
    {
        $in = fn (Model $file, string $currency, string $blank = ''): array => $file->payments
            ->filter(fn (Model $payment): bool => ($payment->currency ?: $blank) === $currency)
            ->map(fn (Model $payment): array => [$payment->received_at, (float) $payment->amount])->values()->all();

        $applications = SrrvApplication::query()->with('payments')->get()->map(function (SrrvApplication $file): array {
            return $this->row('New SRRV application', match ($file->status) {
                'released' => 'done', 'cancelled' => 'cancelled', default => 'open'
            }, (string) $file->reference, $file->retiree_name, $file->created_at, route('srrv.applications.edit', [$file, 'preview' => 1]),
                [[$file->currency ?: 'PHP', (float) $file->service_fee, (float) $file->amount_paid, $this->paymentsOf($file)]]);
        })->toBase();

        $renewals = SrrvRenewal::query()->with('payments')->get()->map(function (SrrvRenewal $file) use ($in): array {
            $service = $file->service_currency ?: SrrvRenewal::SERVICE_CURRENCY;

            return $this->row('ID renewal', match ($file->status) {
                'released_to_client', 'closed' => 'done', 'cancelled' => 'cancelled', default => 'open'
            }, (string) $file->reference, $file->retiree_name, $file->created_at, route('srrv.renewals.show', $file), [
                [SrrvRenewal::FEE_CURRENCY, (float) $file->fee_amount, (float) $file->fee_paid, $in($file, SrrvRenewal::FEE_CURRENCY)],
                [$service, $file->serviceDue(), (float) $file->amount_paid, $service === SrrvRenewal::FEE_CURRENCY ? [] : $in($file, $service, $service)],
            ]);
        })->toBase();

        $requests = SrrvServiceRequest::query()->with('payments')->get()->map(fn (SrrvServiceRequest $file): array => $this->row(
            $file->typeLabel(), match ($file->status) {
                'completed' => 'done', 'cancelled' => 'cancelled', default => 'open'
            }, (string) $file->reference, $file->retiree_name, $file->created_at, route('srrv.requests.show', $file), [
                ['USD', (float) $file->fee_usd, (float) $file->paid_usd, $in($file, 'USD')],
                ['PHP', (float) $file->fee_php, (float) $file->paid_php, $in($file, 'PHP', 'PHP')],
            ],
        ))->toBase();

        return $applications->concat($renewals)->concat($requests)->values();
    }
}
