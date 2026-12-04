<?php

namespace App\Models;

use App\Models\Concerns\HasPaymentPlan;
use App\Models\Scopes\OwnFilesScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[ScopedBy([OwnFilesScope::class])]
class TicketBooking extends Model
{
    /** The desk whose "view_all" permission lifts OwnFilesScope. */
    public static function ownFilesDesk(): string
    {
        return 'ticketing';
    }

    use HasFactory;
    use HasPaymentPlan;

    protected $fillable = [
        'booking_reference',
        'created_by',
        'user_id',
        'corporate_account_id',
        'travel_type',
        'package_type',
        'travel_package_id',
        'package_name',
        'origin',
        'destination',
        'trip_type',
        'departure_date',
        'return_date',
        'total_passengers',
        'adults_count',
        'children_count',
        'infants_count',
        'contact_name',
        'contact_email',
        'contact_phone',
        'travel_tax_included',
        'total_amount',
        'status',
        'special_requests',
        // Phase 2 International fields
        'destination_country',
        'destination_city',
        'arrival_airport',
        'preferred_airline',
        // The flight actually booked, copied from the airline's site
        'airline_id',
        'airline_pnr',
        // The airline's ticketing time limit on the held PNR
        'ticketing_deadline',
        'agent_acknowledged_by',
        'agent_acknowledged_at',
        'approval_status',
        'approval_requested_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'flight_number',
        'departure_time',
        'arrival_time',
        'return_flight_number',
        'return_departure_time',
        'return_arrival_time',
        'travel_class',
        'preferred_flight_time',
        'multi_city_segments',
        'has_insurance',
        'insurance_plan',
        'selected_services',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        'emergency_contact_email',
        'special_requests_list',
        'extras_pricing',
        'fare_breakdown',
        'pwd_sc_count',
        'pwd_sc_rate',
        'pwd_sc_amount',
        'pwd_sc_discount',
        'airline_restrictions',
        'estimated_fare',
        'taxes_amount',
        'visa_assistance_fee',
        'insurance_fee',
        'other_charges',
        'service_fee',
        'service_tax_rate',
        'service_tax_amount',
        'package_amount',
        'extras_amount',
        // Payment and issuance
        'payment_status',
        'amount_paid',
        'paid_at',
        'issued_at',
        'issued_by',
        'terms_payments',
        'terms_days',
        'terms_start',
        'terms_set_by',
        'visa_waiver_signed_at',
        'visa_waiver_signed_by',
        'visa_waiver_path',
        'visa_waiver_name',
        'consent_accepted_at',
        'consent_accepted_by',
        'is_quotation',
        'quote_valid_until',
        'custom_package_specs',
    ];

    /** How many hours before the airline's ticketing deadline a booking counts as due. */
    public const DEADLINE_WARNING_HOURS = 24;

    /** How long a quotation's price holds unless the agent picks another date. */
    public const QUOTE_VALID_DAYS = 7;

    /** Money received against the booking. */
    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PARTIAL = 'partially_paid';

    public const PAYMENT_FULL = 'fully_paid';

    /** An admin checks each booking before the cashier takes payment. */
    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    /**
     * Mirror the database defaults so a freshly created model reports the same
     * values in memory as it would after a refresh — otherwise `payment_status`
     * reads as null until the row is re-fetched.
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'payment_status' => self::PAYMENT_UNPAID,
        'amount_paid' => 0,
        'is_quotation' => false,
    ];

    /** Booking lifecycle, independent of payment. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    protected static function booted(): void
    {
        // A website package booking booked through this ticket shows where the ticket stands.
        static::saved(function (TicketBooking $ticket) {
            Booking::where('ticket_booking_id', $ticket->id)->update($ticket->websiteBookingStatus());
        });
    }

    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'return_date' => 'date',
            'paid_at' => 'datetime',
            'issued_at' => 'datetime',
            'visa_waiver_signed_at' => 'datetime',
            'terms_start' => 'date',
            'cancelled_at' => 'datetime',
            'consent_accepted_at' => 'datetime',
            'is_quotation' => 'boolean',
            'quote_valid_until' => 'date',
            'charged_to_account_at' => 'datetime',
            'ticketing_deadline' => 'datetime',
            'deadline_reminded_at' => 'datetime',
            'ar_amount' => 'decimal:2',
            'ar_due_date' => 'date',
            'quote_expiry_notified_at' => 'datetime',
            'quote_expiry_seen_at' => 'datetime',
            'amount_paid' => 'decimal:2',
            'total_passengers' => 'integer',
            'adults_count' => 'integer',
            'children_count' => 'integer',
            'infants_count' => 'integer',
            'travel_tax_included' => 'boolean',
            'has_insurance' => 'boolean',
            'multi_city_segments' => 'array',
            'selected_services' => 'array',
            'special_requests_list' => 'array',
            'airline_restrictions' => 'array',
            'agent_acknowledged_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approval_seen_at' => 'datetime',
            'cashier_seen_at' => 'datetime',
            'agent_seen_at' => 'datetime',
            'custom_package_specs' => 'array',
            'total_amount' => 'decimal:2',
            'estimated_fare' => 'decimal:2',
            'taxes_amount' => 'decimal:2',
            'visa_assistance_fee' => 'decimal:2',
            'insurance_fee' => 'decimal:2',
            'other_charges' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'service_tax_rate' => 'decimal:2',
            'service_tax_amount' => 'decimal:2',
            'package_amount' => 'decimal:2',
            'extras_pricing' => 'array',
            'fare_breakdown' => 'array',
            'pwd_sc_count' => 'integer',
            'pwd_sc_rate' => 'decimal:2',
            'pwd_sc_amount' => 'decimal:2',
            'pwd_sc_discount' => 'decimal:2',
            'extras_amount' => 'decimal:2',
        ];
    }

    /**
     * What a concierge service or special request costs on this booking: "Free",
     * a peso amount, or null when nothing was recorded for it.
     */
    public function extraPriceLabel(string $key): ?string
    {
        $row = $this->extras_pricing[$key] ?? null;

        if (! is_array($row)) {
            return null;
        }

        return ! empty($row['free']) || (float) ($row['price'] ?? 0) <= 0
            ? 'Free'
            : '₱'.number_format((float) $row['price'], 2);
    }

    public function isCustomPackage(): bool
    {
        return $this->package_type === 'custom_package' || ! empty($this->custom_package_specs);
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(TicketPassenger::class)->orderBy('passenger_number');
    }

    public function documents(): HasManyThrough
    {
        return $this->hasManyThrough(TicketPassengerDocument::class, TicketPassenger::class);
    }

    /** Copies kept with the booking as a whole: the real e-ticket, hotel and tour vouchers, receipts. */
    public function supportingDocuments(): HasMany
    {
        return $this->hasMany(TicketBookingDocument::class)->latest()->latest('id');
    }

    /** The service tax rate an agent may set on a corporate booking, in percent. */
    public const SERVICE_TAX_MIN = 1;

    public const SERVICE_TAX_MAX = 10;

    /**
     * The service tax on a corporate booking: the rate (1 to 10%) of the Amega Service Fee only.
     * Nothing for a booking that is not corporate, or without a rate.
     */
    public static function serviceTaxFor(float $serviceFee, ?float $rate, bool $corporate): float
    {
        return $corporate && $rate ? round(max(0, $serviceFee) * $rate / 100, 2) : 0.0;
    }

    /**
     * What the PWD / Senior Citizen discount is taken from, per person. Change it here, and in
     * PWD_SC_DISCOUNTABLE in the booking wizard (resources/views/ticketing/tickets/create.blade.php).
     */
    public const PWD_SC_DISCOUNTABLE = ['fare', 'package'];

    /** The discount rate the wizard starts with (20%, the Philippine PWD / senior citizen discount). */
    public const PWD_SC_DEFAULT_RATE = 20;

    /**
     * The price of one person that the PWD / SC discount applies to: the adult fare each (the
     * average fare when there are no adults) plus the package price per person.
     *
     * @param  array<string, array{qty?: int, price?: float}>|null  $fareBreakdown
     */
    public static function pwdScPerPerson(?array $fareBreakdown, float $estimatedFare, float $packageAmount, int $passengers): float
    {
        $pax = max(1, $passengers);
        $adult = $fareBreakdown['adult'] ?? null;
        $ticked = self::pwdScTickedPrices($fareBreakdown);
        $parts = [
            // Passengers ticked as PWD / SC: the average of their own fares, so count × this is their sum.
            'fare' => match (true) {
                $ticked !== [] => array_sum($ticked) / count($ticked),
                $adult && (int) ($adult['qty'] ?? 0) > 0 => (float) ($adult['price'] ?? 0),
                default => $estimatedFare / $pax,
            },
            'package' => $packageAmount / $pax,
        ];

        return array_sum(array_intersect_key($parts, array_flip(self::PWD_SC_DISCOUNTABLE)));
    }

    /**
     * The fares of the passengers ticked as PWD / SC in the fare table (each type's `pwd` lists
     * their places in its `prices`). Empty when none is ticked: the discount count is used then.
     *
     * @param  array<string, array<string, mixed>>|null  $fareBreakdown
     * @return list<float>
     */
    public static function pwdScTickedPrices(?array $fareBreakdown): array
    {
        $prices = [];
        foreach ($fareBreakdown ?? [] as $row) {
            foreach ((array) ($row['pwd'] ?? []) as $index) {
                if (isset($row['prices'][$index])) {
                    $prices[] = (float) $row['prices'][$index];
                }
            }
        }

        return $prices;
    }

    /**
     * A total shared evenly between qty passengers, to the centavo: the leftover centavos go to
     * the first passenger, so the shares always add up to the total. Mirrors splitEvenly in the wizard.
     *
     * @return list<float>
     */
    public static function splitEvenly(float $total, int $qty): array
    {
        if ($qty <= 0) {
            return [];
        }
        $cents = (int) round(max(0, $total) * 100);
        $share = intdiv($cents, $qty);
        $shares = array_fill(0, $qty, $share);
        $shares[0] += $cents - $share * $qty;

        return array_map(fn (int $c): float => $c / 100, $shares);
    }

    /**
     * One passenger type's row of the fare breakdown, from each passenger's own price. The price
     * is their average and the subtotal their sum; split marks prices set one by one, and pwd the
     * passengers (by place) the PWD / SC discount is for.
     *
     * @param  list<float>  $prices
     * @param  list<int>  $pwd
     * @return array{qty: int, price: float, subtotal: float, prices: list<float>, split: bool, pwd: list<int>}
     */
    public static function fareRow(array $prices, bool $split = false, array $pwd = []): array
    {
        $prices = array_map(fn ($price): float => round(max(0, (float) $price), 2), array_values($prices));
        $qty = count($prices);
        $subtotal = round(array_sum($prices), 2);
        $pwd = array_values(array_unique(array_filter(array_map('intval', $pwd), fn (int $i): bool => $i >= 0 && $i < $qty)));
        sort($pwd);

        return ['qty' => $qty, 'price' => $qty > 0 ? round($subtotal / $qty, 2) : 0.0, 'subtotal' => $subtotal, 'prices' => $prices, 'split' => $split && $qty > 0, 'pwd' => $pwd];
    }

    /**
     * The names of this type's passengers, in passenger order: a fare split per passenger
     * holds their prices in the same order (the 2nd adult's fare is the 2nd adult price).
     *
     * @return list<string>
     */
    public function farePassengerNames(string $type): array
    {
        return $this->passengers->where('passenger_type', $type)->map(fn (TicketPassenger $p): string => $p->full_name)->values()->all();
    }

    /**
     * The fare as the documents list it: a line per passenger type, or a line per passenger
     * ("Adult 1", "Adult 2") for a type whose prices were set one by one.
     *
     * @return list<array{label: string, qty: int, price: float, subtotal: float, split: bool}>
     */
    public function fareLines(): array
    {
        $lines = [];
        foreach ($this->fareTypeLabels() as $type => $typeLabel) {
            $row = $this->fare_breakdown[$type] ?? null;
            if (! $row || (int) ($row['qty'] ?? 0) <= 0 || (float) ($row['subtotal'] ?? 0) <= 0) {
                continue;
            }
            if (! empty($row['split']) && is_array($row['prices'] ?? null)) {
                $names = $this->farePassengerNames($type);
                foreach (array_values($row['prices']) as $i => $price) {
                    $label = filled($names[$i] ?? null) ? "{$names[$i]} ({$typeLabel})" : $typeLabel.' '.($i + 1);
                    $lines[] = ['label' => $label, 'qty' => 1, 'price' => (float) $price, 'subtotal' => (float) $price, 'split' => true];
                }

                continue;
            }
            $lines[] = ['label' => $typeLabel, 'qty' => (int) $row['qty'], 'price' => (float) $row['price'], 'subtotal' => (float) $row['subtotal'], 'split' => false];
        }

        return $lines;
    }

    /**
     * PWD / SC discount, for count PWD / SC passengers: count × price per person × rate, or, given a
     * peso amount per person, count × that amount. The count never exceeds the passengers; with no
     * rate and no amount (a booking from before the discount) nothing is taken off.
     */
    public static function pwdScDiscountFor(int $count, ?float $rate, float $perPerson, int $passengers, ?float $amountEach = null): float
    {
        $count = min(max(0, $count), max(0, $passengers));
        if ($count === 0) {
            return 0.0;
        }
        if ($amountEach !== null) {
            return round($count * max(0, $amountEach), 2);
        }
        if (! $rate) {
            return 0.0;
        }

        return round($count * max(0, $perPerson) * min(max(0, $rate), 100) / 100, 2);
    }

    /** The discount line as the documents show it: "PWD / Senior Citizen Discount (1 × 20%)" or "(2 × ₱600.00)". */
    public function pwdScDiscountLabel(): string
    {
        $label = $this->travel_type === 'international' ? 'PWD Discount' : 'PWD / Senior Citizen Discount';
        $each = $this->pwd_sc_amount !== null
            ? '₱'.number_format((float) $this->pwd_sc_amount, 2)
            : rtrim(rtrim(number_format((float) $this->pwd_sc_rate, 2), '0'), '.').'%';

        return "{$label} ({$this->pwd_sc_count} × {$each})";
    }

    /** The company this booking is for, when its travellers came from a corporate account. */
    public function corporateAccount(): BelongsTo
    {
        return $this->belongsTo(CorporateAccount::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function travelPackage(): BelongsTo
    {
        return $this->belongsTo(TravelPackage::class);
    }

    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class);
    }

    /** The agent who confirmed the booking's information before it was issued. */
    /** The admin who approved or returned the booking. */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isAwaitingApproval(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    /**
     * Payment is taken only once an admin has approved the booking. A pending
     * or returned booking waits; quotations and bookings made before approvals
     * existed (no status) are not held up.
     */
    public function canTakePayment(): bool
    {
        return ! $this->isCancelled()
            && ! $this->isIssued()
            && (float) $this->total_amount > 0
            && ! $this->isAwaitingApproval()
            && ! $this->isRejected();
    }

    /**
     * Send the booking (again) to the admins for approval. The last review is
     * cleared; payments already taken stay on the booking.
     */
    public function submitForApproval(): void
    {
        $this->approval_status = self::APPROVAL_PENDING;
        $this->approval_requested_at = now();
        $this->reviewed_by = null;
        $this->reviewed_at = null;
        $this->review_note = null;
        // It counts on the admins' bell again.
        $this->approval_seen_at = null;
    }

    /**
     * The person it reached has opened it, so it stops counting on their bell (see TicketNotifications).
     * Looking is not a change to the booking: no updated_at, no model events.
     */
    public function markSeen(string $column): void
    {
        if (! in_array($column, ['approval_seen_at', 'cashier_seen_at', 'agent_seen_at', 'quote_expiry_seen_at'], true) || $this->{$column} !== null) {
            return;
        }

        $this->{$column} = now();
        static::withoutGlobalScopes()->whereKey($this->getKey())->toBase()->update([$column => $this->{$column}]);
        $this->syncOriginalAttribute($column);
    }

    /** Bookings waiting for an admin, oldest first. */
    public function scopeAwaitingApproval(Builder $query): void
    {
        $query->where('approval_status', self::APPROVAL_PENDING)->orderBy('approval_requested_at');
    }

    /** Approved bookings the cashier still has money to collect on. */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where('approval_status', self::APPROVAL_APPROVED)
            ->where('payment_status', '!=', self::PAYMENT_FULL)
            ->whereNotIn('status', [self::STATUS_ISSUED, self::STATUS_CANCELLED])
            // On a company's account: collected through Corporate A/R, not at the counter.
            ->whereNull('charged_to_account_at')
            ->where('total_amount', '>', 0);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_acknowledged_by');
    }

    /**
     * Whether staff recorded any detail of the flight they booked.
     */
    /**
     * Multi-city legs as entered, tidied for storage: the blank ones dropped, and each leg's own flight
     * (flight no., departs, arrives) kept with it, the flight code upper-case without spaces.
     *
     * @param  array<int, mixed>|null  $segments
     * @return list<array{from: string, to: string, date: ?string, flight_number: ?string, departure_time: ?string, arrival_time: ?string}>
     */
    public static function cleanSegments(?array $segments): array
    {
        $time = fn ($value): ?string => filled($value) ? substr((string) $value, 0, 5) : null;

        return collect($segments ?? [])
            ->filter(fn ($leg): bool => is_array($leg) && (filled($leg['from'] ?? null) || filled($leg['to'] ?? null)))
            ->map(fn (array $leg): array => [
                'from' => trim((string) ($leg['from'] ?? '')),
                'to' => trim((string) ($leg['to'] ?? '')),
                'date' => filled($leg['date'] ?? null) ? (string) $leg['date'] : null,
                'flight_number' => filled($leg['flight_number'] ?? null) ? strtoupper(str_replace(' ', '', trim((string) $leg['flight_number']))) : null,
                'departure_time' => $time($leg['departure_time'] ?? null),
                'arrival_time' => $time($leg['arrival_time'] ?? null),
                'airline_id' => filled($leg['airline_id'] ?? null) ? (int) $leg['airline_id'] : null,
            ])
            ->values()->all();
    }

    /** Airlines looked up for segments, by id, so a trip's legs load each one once. */
    private array $segmentAirlines = [];

    /**
     * The airline flying a multi-city segment: its own, or the booking's lead airline when the
     * segment has none (single-carrier trips and files saved before segments had one).
     *
     * @param  array<string, mixed>  $segment
     */
    public function segmentAirline(array $segment): ?string
    {
        $id = filled($segment['airline_id'] ?? null) ? (int) $segment['airline_id'] : null;
        if ($id === null || $id === (int) $this->airline_id) {
            return $this->airline?->name;
        }

        if (! array_key_exists($id, $this->segmentAirlines)) {
            $this->segmentAirlines[$id] = Airline::find($id)?->name;
        }

        return $this->segmentAirlines[$id] ?? $this->airline?->name;
    }

    /**
     * A segment's own flight, or for the first segment of a file saved before segments had one, the
     * booking's flight (which was the first leg's).
     *
     * @param  array<string, mixed>  $segment
     * @return array{flight: ?string, departs: ?string, arrives: ?string}
     */
    private function segmentFlight(array $segment, int $index): array
    {
        $own = filled($segment['flight_number'] ?? null) || filled($segment['departure_time'] ?? null) || filled($segment['arrival_time'] ?? null);
        $fromBooking = ! $own && $index === 0;

        return [
            'airline' => $this->segmentAirline($segment),
            'flight' => $fromBooking ? $this->flight_number : ($segment['flight_number'] ?? null),
            'departs' => self::formatFlightTime($fromBooking ? $this->departure_time : ($segment['departure_time'] ?? null)),
            'arrives' => self::formatFlightTime($fromBooking ? $this->arrival_time : ($segment['arrival_time'] ?? null)),
        ];
    }

    /**
     * The multi-city legs in travel order: by date when every leg has one,
     * otherwise as they were entered. Empty for any other trip type.
     *
     * @return list<array{from: string, to: string, date: ?Carbon, airline?: ?string, flight: ?string, departs: ?string, arrives: ?string}>
     */
    public function multiCityLegs(): array
    {
        if ($this->trip_type !== 'multi_city') {
            return [];
        }

        $legs = collect($this->multi_city_segments ?? [])
            ->filter(fn ($leg): bool => is_array($leg) && (filled($leg['from'] ?? null) || filled($leg['to'] ?? null)))
            ->values()
            ->map(fn (array $leg, int $index): array => [
                'from' => trim((string) ($leg['from'] ?? '')),
                'to' => trim((string) ($leg['to'] ?? '')),
                'date' => filled($leg['date'] ?? null) ? Carbon::parse($leg['date']) : null,
            ] + $this->segmentFlight($leg, $index))
            ->values();

        if ($legs->isNotEmpty() && $legs->every(fn (array $leg): bool => $leg['date'] !== null)) {
            $legs = $legs->sortBy(fn (array $leg) => $leg['date']->timestamp)->values();
        }

        return $legs->all();
    }

    /**
     * The route in one line: "MNL → NRT → KIX → MNL" for a multi-city trip
     * whose legs connect (legs that don't are listed apart), else origin → destination.
     */
    public function routeSummary(): string
    {
        $legs = $this->multiCityLegs();
        if ($legs === []) {
            return trim($this->origin.' → '.$this->destination, ' →');
        }

        $parts = [];
        $chain = [$legs[0]['from'] ?: '?'];
        foreach ($legs as $i => $leg) {
            if ($i > 0 && $leg['from'] !== '' && $leg['from'] !== end($chain)) {
                $parts[] = implode(' → ', $chain);
                $chain = [$leg['from']];
            }
            $chain[] = $leg['to'] ?: '?';
        }
        $parts[] = implode(' → ', $chain);

        return implode(', ', $parts);
    }

    /**
     * The trip as lines for emails: each multi-city leg with its date, in order,
     * or the route with its departure and return.
     *
     * @return list<string>
     */
    public function itineraryLines(): array
    {
        $legs = $this->multiCityLegs();
        if ($legs !== []) {
            return array_map(
                fn (array $leg, int $i): string => ($i + 1).'. '.($leg['from'] ?: '?').' → '.($leg['to'] ?: '?')
                    .' · '.($leg['date']?->format('D, M j, Y') ?? 'date to be confirmed')
                    .(filled($leg['flight'] ?? null) ? ' · '.$leg['flight'] : '')
                    .(filled($leg['departs'] ?? null) ? ' '.$leg['departs'].(filled($leg['arrives'] ?? null) ? ' – '.$leg['arrives'] : '') : ''),
                $legs,
                array_keys($legs),
            );
        }

        return array_values(array_filter([
            '**Route:** '.$this->routeSummary(),
            '**Departure:** '.($this->departure_date?->format('D, M j, Y') ?? 'To be confirmed'),
            $this->trip_type === 'round_trip' && $this->return_date ? '**Return:** '.$this->return_date->format('D, M j, Y') : null,
        ]));
    }

    public function hasBookedFlight(): bool
    {
        return $this->airline_id !== null
            || filled($this->airline_pnr)
            || filled($this->flight_number)
            || filled($this->return_flight_number);
    }

    /**
     * The flight lines for client emails: the booked airline and flights when
     * staff recorded them, otherwise the airline the client asked for.
     *
     * @return list<string>
     */
    public function flightEmailLines(): array
    {
        $airline = $this->airline?->label() ?? $this->preferred_airline;

        $leg = function (string $label, ?string $number, ?string $departs, ?string $arrives): ?string {
            if (blank($number)) {
                return null;
            }

            $times = collect([self::formatFlightTime($departs), self::formatFlightTime($arrives)])->filter()->implode(' – ');

            return "**{$label}:** {$number}".($times !== '' ? " ({$times})" : '');
        };

        return array_values(array_filter([
            filled($airline) ? "**Airline:** {$airline}" : null,
            filled($this->airline_pnr) ? "**Booking code:** {$this->airline_pnr}" : null,
            $leg('Flight', $this->flight_number, $this->departure_time, $this->arrival_time),
            $leg('Return flight', $this->return_flight_number, $this->return_departure_time, $this->return_arrival_time),
        ]));
    }

    /**
     * Each flight on the trip, in order: the outbound leg, then the return on a
     * round trip, or every segment of a multi-city trip.
     *
     * @return list<array{from: string, to: string, date: ?Carbon, airline?: ?string, flight: ?string, departs: ?string, arrives: ?string}>
     */
    public function itineraryLegs(): array
    {
        $segments = collect($this->multi_city_segments ?? [])
            ->filter(fn ($segment): bool => filled($segment['from'] ?? null) && filled($segment['to'] ?? null));

        if ($this->trip_type === 'multi_city' && $segments->isNotEmpty()) {
            return $segments->values()->map(fn (array $segment, int $index): array => [
                'from' => $segment['from'],
                'to' => $segment['to'],
                'date' => filled($segment['date'] ?? null) ? Carbon::parse($segment['date']) : null,
            ] + $this->segmentFlight($segment, $index))->all();
        }

        $legs = [[
            'from' => (string) $this->origin,
            'to' => (string) $this->destination,
            'date' => $this->departure_date,
            'flight' => $this->flight_number,
            'departs' => self::formatFlightTime($this->departure_time),
            'arrives' => self::formatFlightTime($this->arrival_time),
        ]];

        if ($this->trip_type === 'round_trip' && $this->return_date) {
            $legs[] = [
                'from' => (string) $this->destination,
                'to' => (string) $this->origin,
                'date' => $this->return_date,
                'flight' => $this->return_flight_number,
                'departs' => self::formatFlightTime($this->return_departure_time),
                'arrives' => self::formatFlightTime($this->return_arrival_time),
            ];
        }

        return $legs;
    }

    /**
     * A stored flight time ("14:05:00") as the desk reads it ("2:05 PM").
     */
    public static function formatFlightTime(?string $time): ?string
    {
        return filled($time) ? Carbon::parse($time)->format('g:i A') : null;
    }

    public function bookingAgreement(): HasOne
    {
        return $this->hasOne(BookingAgreement::class, 'ticket_booking_id');
    }

    /**
     * Every recorded change to the booked flight, newest first.
     */
    public function flightChanges(): HasMany
    {
        return $this->hasMany(TicketFlightChange::class)->latest()->latest('id');
    }

    /**
     * Whether the flight changed after the Booking Agreement was last drawn up or
     * edited, so the signed paper no longer matches the booking.
     */
    public function agreementOutdated(): bool
    {
        $agreement = $this->bookingAgreement;
        $latest = $this->flightChanges()->max('created_at');

        return $agreement !== null && $latest !== null && Carbon::parse($latest)->gt($agreement->updated_at);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function consentAcceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_accepted_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * Every payment received and refund given, oldest first.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(TicketPayment::class)->orderBy('received_at')->orderBy('id');
    }

    /**
     * What is still owed on this booking.
     */
    public function balanceDue(): float
    {
        return max(0, round((float) $this->total_amount - (float) $this->amount_paid, 2));
    }

    public function isFullyPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_FULL;
    }

    /** Charged to its company's credit account: issued unpaid, collected later through the account. */
    public function isChargedToAccount(): bool
    {
        return $this->charged_to_account_at !== null;
    }

    /** Paid in full, or on the company's account: what issuing needs on the money side. */
    public function isPaidOrCharged(): bool
    {
        return $this->isFullyPaid() || $this->isChargedToAccount();
    }

    public function chargedToAccountBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'charged_to_account_by');
    }

    /** Days past the account due date (0 when not yet due or not on account). */
    public function daysOverdue(): int
    {
        return $this->ar_due_date !== null && $this->ar_due_date->lt(today()) ? (int) $this->ar_due_date->diffInDays(today()) : 0;
    }

    /** Tickets on a company's account with money still owed (cancelled ones are off the account). */
    public function scopeOnAccount(Builder $query): void
    {
        $query->whereNotNull('charged_to_account_at')
            ->where('status', '!=', self::STATUS_CANCELLED)
            ->whereColumn('amount_paid', '<', 'total_amount');
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Where a file stands on its way agent → admin → cashier → agent, one word each, in the order the
     * Ticket Directory's tabs show them. `stage()` and `scopeInStage()` must agree.
     *
     * @var array<string, array{label: string, tone: string}>
     */
    public const STAGES = [
        'returned' => ['label' => 'Returned', 'tone' => 'rose'],
        'approval' => ['label' => 'Waiting for approval', 'tone' => 'amber'],
        'cashier' => ['label' => 'With cashier', 'tone' => 'navy'],
        'ready' => ['label' => 'Ready to issue', 'tone' => 'emerald'],
        'issued' => ['label' => 'Issued', 'tone' => 'slate'],
        'cancelled' => ['label' => 'Cancelled', 'tone' => 'slate'],
        'quotation' => ['label' => 'Quotation', 'tone' => 'slate'],
    ];

    /** This file's stage (a key of STAGES). */
    public function stage(): string
    {
        return match (true) {
            $this->isCancelled() => 'cancelled',
            $this->isQuotation() => 'quotation',
            $this->isIssued() => 'issued',
            $this->isRejected() => 'returned',
            $this->isAwaitingApproval() => 'approval',
            $this->isPaidOrCharged() => 'ready',
            default => 'cashier',
        };
    }

    /**
     * The website booking's status for this ticket (see Booking::ticketBooking): the customer's
     * receipt shows it, and a cancelled one frees its package seats.
     *
     * @return array{status: string}
     */
    public function websiteBookingStatus(): array
    {
        return [
            'status' => match ($this->stage()) {
                'cancelled' => 'cancelled',
                'issued' => 'completed',
                'cashier', 'ready' => 'confirmed',
                default => 'pending',
            },
        ];
    }

    /** @return array{label: string, tone: string} */
    public function stageInfo(): array
    {
        return self::STAGES[$this->stage()];
    }

    /** Files at one stage (a key of STAGES), by the same rules as stage(). */
    public function scopeInStage(Builder $query, string $stage): void
    {
        $open = fn (Builder $q) => $q->where('is_quotation', false)
            ->whereNotIn('status', [self::STATUS_CANCELLED, self::STATUS_ISSUED]);
        // Approved, or made before approvals existed (no status).
        $cleared = fn (Builder $q) => $q->where(fn (Builder $a) => $a->whereNull('approval_status')->orWhere('approval_status', self::APPROVAL_APPROVED));

        match ($stage) {
            'cancelled' => $query->where('status', self::STATUS_CANCELLED),
            'quotation' => $query->where('is_quotation', true)->where('status', '!=', self::STATUS_CANCELLED),
            'issued' => $query->where('is_quotation', false)->where('status', self::STATUS_ISSUED),
            'returned' => $open($query)->where('approval_status', self::APPROVAL_REJECTED),
            'approval' => $open($query)->where('approval_status', self::APPROVAL_PENDING),
            'ready' => $cleared($open($query))->where(fn (Builder $m) => $m->where('payment_status', self::PAYMENT_FULL)->orWhereNotNull('charged_to_account_at')),
            'cashier' => $cleared($open($query))->where('payment_status', '!=', self::PAYMENT_FULL)->whereNull('charged_to_account_at'),
            default => $query,
        };
    }

    /**
     * A quotation was saved without the document checks, so it is priced but
     * not yet a complete booking.
     */
    public function isQuotation(): bool
    {
        return (bool) $this->is_quotation;
    }

    /** An open quotation whose price no longer holds. */
    public function quoteExpired(): bool
    {
        return $this->isQuotation() && $this->quote_valid_until !== null && $this->quote_valid_until->lt(today());
    }

    /** An open quotation ending today or tomorrow, or already ended: the agent is told about it. */
    public function quoteEnding(): bool
    {
        return $this->isQuotation() && ! $this->isCancelled() && $this->quote_valid_until !== null
            && $this->quote_valid_until->lte(today()->addDay());
    }

    /** "ends tomorrow", "ends today" or "ended on Nov 9, 2026". */
    public function quoteEndingLabel(): string
    {
        $date = $this->quote_valid_until;

        return match (true) {
            $date === null => 'has no end date',
            $date->isTomorrow() => 'ends tomorrow ('.$date->format('M j, Y').')',
            $date->isToday() => 'ends today',
            $date->lt(today()) => 'ended on '.$date->format('M j, Y'),
            default => 'valid until '.$date->format('M j, Y'),
        };
    }

    /**
     * Bookings whose airline hold must be ticketed within DEADLINE_WARNING_HOURS, or whose deadline has
     * passed: not issued, not cancelled. Soonest first.
     */
    public function scopeDeadlineDue(Builder $query): void
    {
        $query->whereNotNull('ticketing_deadline')
            ->where('ticketing_deadline', '<=', now()->addHours(self::DEADLINE_WARNING_HOURS))
            ->whereNotIn('status', [self::STATUS_ISSUED, self::STATUS_CANCELLED])
            ->orderBy('ticketing_deadline');
    }

    /**
     * Where the airline hold stands: null (no deadline, or nothing left to ticket), 'passed', 'due'
     * (within DEADLINE_WARNING_HOURS) or 'set'.
     */
    public function deadlineState(): ?string
    {
        if ($this->ticketing_deadline === null || $this->isIssued() || $this->isCancelled()) {
            return null;
        }

        return match (true) {
            $this->ticketing_deadline->isPast() => 'passed',
            $this->ticketing_deadline->lte(now()->addHours(self::DEADLINE_WARNING_HOURS)) => 'due',
            default => 'set',
        };
    }

    /** "Ticket by Nov 13, 3:00 PM (in 5 hours)", or "Hold lapsed Nov 12, 3:00 PM (2 hours ago)". */
    public function deadlineLabel(): ?string
    {
        if ($this->ticketing_deadline === null) {
            return null;
        }

        $when = $this->ticketing_deadline->format('M j, g:i A').' ('.$this->ticketing_deadline->diffForHumans().')';

        return $this->deadlineState() === 'passed' ? "Hold lapsed {$when}" : "Ticket by {$when}";
    }

    /** Open quotations ending today or tomorrow, or already ended. */
    public function scopeQuoteEnding(Builder $query): void
    {
        $query->where('is_quotation', true)
            ->where('status', '!=', self::STATUS_CANCELLED)
            ->whereNotNull('quote_valid_until')
            ->whereDate('quote_valid_until', '<=', today()->addDay());
    }

    /**
     * The passenger types a fare can be priced for. International travel has
     * no senior citizen fare, so that category is just PWD there.
     *
     * @return array<string, string>
     */
    public function fareTypeLabels(): array
    {
        return [
            'adult' => 'Adult',
            'child' => 'Child',
            'infant' => 'Infant',
            'pwd_sc' => $this->travel_type === 'international' ? 'PWD' : 'PWD / Senior Citizen',
        ];
    }

    /**
     * Full payment is necessary but not sufficient — issuance stays a separate,
     * deliberate step so a paid booking is never silently turned into a ticket.
     */
    public function canBeIssued(): bool
    {
        return $this->isPaidOrCharged()
            // Approved by an admin (bookings from before approvals have no status).
            && ! $this->isAwaitingApproval()
            && ! $this->isRejected()
            && ! $this->isIssued()
            && ! $this->isCancelled()
            // A quotation skipped the document rules, so it must be completed
            // as a full booking before it can become a ticket.
            && ! $this->isQuotation()
            // A booking can be taken through to payment before the documents
            // arrive, but the ticket waits for every one of them.
            && $this->hasAllRequiredDocuments();
    }

    /**
     * The passengers who still owe documents, each with what is missing.
     *
     * @return Collection<int, array{passenger: TicketPassenger, missing: array<string, string>}>
     */
    public function missingDocuments(): Collection
    {
        return $this->passengers()->with('documents')->get()
            ->map(function (TicketPassenger $passenger): array {
                $passenger->setRelation('booking', $this);

                return ['passenger' => $passenger, 'missing' => $passenger->missingDocuments()];
            })
            ->filter(fn (array $row): bool => $row['missing'] !== [])
            ->values();
    }

    public function hasAllRequiredDocuments(): bool
    {
        return $this->missingDocuments()->isEmpty() && ! $this->visaWaiverOutstanding();
    }

    /** A passenger booked before the visa was approved ("Need Visa Assistance"), so a Visa Waiver is owed. */
    public function needsVisaWaiver(): bool
    {
        return ($this->relationLoaded('passengers') ? $this->passengers : $this->passengers()->get())
            ->contains('visa_status', 'needs_assistance');
    }

    /** The client confirmed signing the waiver and the signed copy is on file. */
    public function hasSignedVisaWaiver(): bool
    {
        return $this->visa_waiver_signed_at !== null && filled($this->visa_waiver_path);
    }

    /** A waiver is owed and not yet signed and uploaded: the ticket cannot be issued. */
    public function visaWaiverOutstanding(): bool
    {
        return $this->needsVisaWaiver() && ! $this->hasSignedVisaWaiver();
    }

    /** The schedule's balance: what the booking still owes. */
    public function paymentPlanBalance(): float
    {
        return $this->balanceDue();
    }

    public function visaWaiverSignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visa_waiver_signed_by');
    }

    /**
     * Derive the payment status from the amount recorded against the total.
     *
     * A booking with no total on it yet cannot be considered settled, otherwise
     * a zero total would make every new booking instantly issuable.
     */
    public function recordPayment(float $amountPaid): void
    {
        $total = (float) $this->total_amount;
        $amountPaid = max(0, round($amountPaid, 2));

        $this->amount_paid = $amountPaid;

        if ($total > 0 && $amountPaid >= $total) {
            // Newly paid in full: the agent's bell says it is ready to issue.
            if ($this->payment_status !== self::PAYMENT_FULL) {
                $this->agent_seen_at = null;
            }
            $this->payment_status = self::PAYMENT_FULL;
            $this->paid_at = $this->paid_at ?? now();
        } elseif ($amountPaid > 0) {
            $this->payment_status = self::PAYMENT_PARTIAL;
            $this->paid_at = null;
        } else {
            $this->payment_status = self::PAYMENT_UNPAID;
            $this->paid_at = null;
        }

        // Taking money confirms the booking, but never issues it.
        if ($this->status === self::STATUS_PENDING && $amountPaid > 0) {
            $this->status = self::STATUS_CONFIRMED;
        }

        $this->save();
    }

    /**
     * Record money received, adding it to the total already paid.
     *
     * @throws \DomainException when it is more than the outstanding balance
     */
    public function receivePayment(float $amount, string $method, User $by, ?string $reference = null, ?\Carbon\Carbon $receivedAt = null, ?string $note = null): TicketPayment
    {
        return $this->addLedgerEntry(TicketPayment::TYPE_PAYMENT, $amount, $method, $by, $reference, $receivedAt, $note);
    }

    /**
     * Record money handed back to the client for a cancelled booking.
     *
     * @throws \DomainException when the booking is not cancelled or the amount is more than was received
     */
    public function refundPayment(float $amount, string $method, User $by, ?string $reference = null, ?\Carbon\Carbon $receivedAt = null, ?string $note = null): TicketPayment
    {
        return $this->addLedgerEntry(TicketPayment::TYPE_REFUND, $amount, $method, $by, $reference, $receivedAt, $note);
    }

    /**
     * Add one entry and move the running total with it.
     *
     * The booking row is locked and re-read first, so two agents recording at
     * the same moment add to each other's figure instead of overwriting it, and
     * the limits are checked against the true total rather than a stale page.
     */
    private function addLedgerEntry(string $type, float $amount, string $method, User $by, ?string $reference, ?\Carbon\Carbon $receivedAt, ?string $note): TicketPayment
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($type, $amount, $method, $by, $reference, $receivedAt, $note): TicketPayment {
            $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->first();
            $this->refresh();

            $paid = (float) $this->amount_paid;
            $isRefund = $type === TicketPayment::TYPE_REFUND;

            if ($isRefund && ! $this->isCancelled()) {
                throw new \DomainException('Only a cancelled booking can be refunded.');
            }

            if ($isRefund && $amount - $paid > 0.004) {
                throw new \DomainException('The refund is more than the ₱'.number_format($paid, 2).' received.');
            }

            if (! $isRefund && $amount - $this->balanceDue() > 0.004) {
                throw new \DomainException('The amount is more than the outstanding balance of ₱'.number_format($this->balanceDue(), 2).'.');
            }

            $entry = $this->payments()->create([
                'type' => $type,
                'amount' => $amount,
                'payment_number' => $isRefund ? null : $this->payments()->where('type', TicketPayment::TYPE_PAYMENT)->count() + 1,
                // The payment that clears the balance is the final one.
                'is_final' => ! $isRefund && round($this->balanceDue() - $amount, 2) <= 0.004,
                'card_surcharge' => $isRefund ? 0 : TicketPayment::surchargeFor($method, $amount),
                'method' => $method,
                'reference' => filled($reference) ? trim($reference) : null,
                'note' => filled($note) ? trim($note) : null,
                'received_at' => $receivedAt ?? now(),
                'received_by' => $by->id,
            ]);

            $this->recordPayment($isRefund ? $paid - $amount : $paid + $amount);

            return $entry;
        });
    }

    /**
     * Cancel the booking, keeping who did it and why. Money already received
     * is untouched: it is returned through a refund entry.
     */
    public function cancel(User $by, string $reason): void
    {
        $this->forceFill([
            'status' => self::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancelled_by' => $by->id,
            'cancellation_reason' => trim($reason),
        ])->save();
    }

    /**
     * Issue the ticket, recording who consented and who issued it.
     */
    public function markAsIssued(User $staff): void
    {
        $this->forceFill([
            'status' => self::STATUS_ISSUED,
            'issued_at' => now(),
            'issued_by' => $staff->id,
            'consent_accepted_at' => $this->consent_accepted_at ?? now(),
            'consent_accepted_by' => $this->consent_accepted_by ?? $staff->id,
        ])->save();
    }

    /**
     * Generate unique reference code for tickets.
     */
    public static function generateReference(string $type = 'DOM'): string
    {
        $prefix = strtoupper($type) === 'DOM' ? 'TKT-DOM' : 'TKT-INT';
        $timestamp = date('Ymd');
        $random = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));

        return "{$prefix}-{$timestamp}-{$random}";
    }
}
