<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationOverstay;
use App\Models\ImmigrationPetition;
use App\Models\ImmigrationRestamping;
use App\Models\LocalTourBooking;
use App\Models\Scopes\OwnFilesScope;
use App\Models\SrrvApplication;
use App\Models\SrrvRenewal;
use App\Models\TicketBooking;
use App\Models\TicketPayment;
use App\Models\VisaApplication;
use App\Services\ActivityLogger;
use App\Services\ClientProfileService;
use App\Services\ImmigrationCasePaymentRecorder;
use App\Services\ImmigrationExtensionPaymentRecorder;
use App\Services\LocalTourPaymentRecorder;
use App\Services\SrrvPaymentRecorder;
use App\Services\TicketPaymentRecorder;
use App\Services\VisaPaymentRecorder;
use App\Support\CashierAccounts;
use App\Support\DateRange;
use App\Support\DocumentStorage;
use App\Support\ImmigrationCases;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The cashier's desk: every ticket booking an admin approved, waiting for its
 * payment to be recorded. Once it is paid in full, the agent issues the ticket.
 * Visa Assistance files come here too once the admin approves them: the cashier
 * takes their down payment and their balance (the visa agent no longer does).
 */
class CashierController extends Controller
{
    /** Approved bookings with money still to collect, the latest approval first. */
    public function index(Request $request): View
    {
        $tickets = $this->search(TicketBooking::awaitingPayment(), $request)
            // Approved within the date range picked on the page.
            ->when(true, fn ($query) => DateRange::fromRequest($request)->apply($query, 'reviewed_at'))
            ->with('createdBy:id,name')
            // Airline holds due within 24 hours (or lapsed) first, soonest deadline first.
            ->orderByRaw('CASE WHEN ticketing_deadline IS NOT NULL AND ticketing_deadline <= ? THEN 0 ELSE 1 END', [now()->addHours(TicketBooking::DEADLINE_WARNING_HOURS)])
            ->orderByRaw('ticketing_deadline IS NULL')
            ->orderBy('ticketing_deadline')
            // Then just approved first; bookings approved before approvals were recorded go last.
            ->orderByRaw('reviewed_at IS NULL')
            ->orderByDesc('reviewed_at')
            ->paginate(20)
            ->withQueryString();

        return view('cashier.index', [
            'tickets' => $tickets,
            'deadlineDue' => TicketBooking::awaitingPayment()->deadlineDue()->count(),
            'title' => 'To collect',
            'empty' => 'No approved bookings are waiting for payment.',
        ]);
    }

    /** A client's whole payment history: search by name, email, phone, passport or reference. */
    public function accounts(Request $request): View
    {
        $term = trim((string) $request->input('search'));

        return view('cashier.accounts', ['term' => $term, 'accounts' => CashierAccounts::search($term)]);
    }

    /** Bookings recently paid in full. */
    public function paid(Request $request): View
    {
        $tickets = $this->search(TicketBooking::where('payment_status', TicketBooking::PAYMENT_FULL), $request)
            // Paid in full within the date range picked on the page.
            ->when(true, fn ($query) => DateRange::fromRequest($request)->apply($query, 'paid_at'))
            ->with('createdBy:id,name')
            ->latest('paid_at')
            ->paginate(20)
            ->withQueryString();

        return view('cashier.index', [
            'tickets' => $tickets,
            'title' => 'Paid',
            'empty' => 'No paid bookings yet.',
        ]);
    }

    public function show(TicketBooking $ticket): View
    {
        $ticket->markSeen('cashier_seen_at');

        $ticket->load(['passengers.documents', 'travelPackage', 'airline', 'createdBy', 'reviewedBy', 'payments.receivedBy']);

        return view('cashier.show', [
            'ticket' => $ticket,
            'blockedReason' => TicketPaymentRecorder::blockedReason($ticket),
        ]);
    }

    /**
     * Agree the payment terms: how many payments, and how many days apart. The schedule (1st payment,
     * 2nd... the final payment) and its due dates follow from them, starting today.
     */
    public function setTerms(Request $request, TicketBooking $ticket): RedirectResponse
    {
        if ($reason = TicketPaymentRecorder::blockedReason($ticket)) {
            return back()->with('error', $reason);
        }

        if ($ticket->isFullyPaid()) {
            return back()->with('error', 'This booking is already paid in full, so there are no terms to set.');
        }

        $validated = $request->validate([
            'payment_type' => ['nullable', 'in:full,terms'],
            'terms_payments' => ['required_unless:payment_type,full', 'nullable', 'integer', 'min:2', 'max:12'],
            'terms_days' => ['required_unless:payment_type,full', 'nullable', 'integer', 'min:1', 'max:365'],
        ], [
            'terms_payments.required' => 'Choose how many payments.',
            'terms_payments.min' => 'Terms need at least two payments. For one payment, leave the terms off.',
            'terms_days.required' => 'Enter the number of days between payments.',
            'terms_days.min' => 'Enter at least one day between payments.',
        ]);

        // Full payment: the whole balance in one go, so there are no terms.
        if (($validated['payment_type'] ?? 'terms') === 'full') {
            return $this->clearTerms($request, $ticket, 'Full payment: the client pays the whole balance in one go.');
        }

        $ticket->update([
            'terms_payments' => (int) $validated['terms_payments'],
            'terms_days' => (int) $validated['terms_days'],
            'terms_start' => today(),
            'terms_set_by' => $request->user()->id,
        ]);

        ActivityLogger::log('Ticketing', 'PAYMENT_TERMS', "Set payment terms on {$ticket->booking_reference}: {$ticket->terms_payments} payments, {$ticket->terms_days} days apart", ['ticket_id' => $ticket->id]);

        return back()->with('success', "Terms set: {$ticket->terms_payments} payments, {$ticket->terms_days} days apart.");
    }

    /** Take the terms off: the booking goes back to being paid as the client likes. */
    public function clearTerms(Request $request, TicketBooking $ticket, string $message = 'Payment terms removed.'): RedirectResponse
    {
        $ticket->update(['terms_payments' => null, 'terms_days' => null, 'terms_start' => null, 'terms_set_by' => null]);

        ActivityLogger::log('Ticketing', 'PAYMENT_TERMS', "Removed the payment terms on {$ticket->booking_reference}", ['ticket_id' => $ticket->id]);

        return back()->with('success', $message);
    }

    /** The client's Statement of Account for a booking, printable at any time. */
    public function soa(TicketBooking $ticket): View
    {
        $ticket->load(['payments.receivedBy', 'createdBy']);

        return view('cashier.soa', ['ticket' => $ticket]);
    }

    public function store(Request $request, TicketBooking $ticket, TicketPaymentRecorder $recorder): RedirectResponse
    {
        if ($reason = TicketPaymentRecorder::blockedReason($ticket)) {
            return back()->with('error', $reason);
        }

        // The cashier confirms the money was received and the details are right, and is accountable for them.
        $validated = $request->validate(
            TicketPaymentRecorder::rules() + ['cashier_acknowledged' => ['accepted']],
            TicketPaymentRecorder::messages() + ['cashier_acknowledged.accepted' => 'Tick the acknowledgement to confirm the payment details are correct.'],
        );

        try {
            $payment = $recorder->record($ticket, $validated, $request->user(), $request->file('receipt_file'));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('cashier.payments.show', $ticket)->with('success', $ticket->isFullyPaid()
            ? "Payment recorded ({$payment->receiptNumber()}). {$ticket->booking_reference} is paid in full: the agent can now issue the ticket."
            : "Payment recorded ({$payment->receiptNumber()}). Balance on {$ticket->booking_reference}: ₱".number_format($ticket->balanceDue(), 2).'.');
    }

    /** Attach (or replace) the actual receipt on a payment already recorded. */
    public function attachReceipt(Request $request, TicketBooking $ticket, TicketPayment $payment): RedirectResponse
    {
        abort_unless($payment->ticket_booking_id === $ticket->id, 404);

        $request->validate(['receipt_file' => 'required|'.ClientProfileService::SCAN_RULE], [
            'receipt_file.required' => 'Choose the receipt file to attach.',
        ] + TicketPaymentRecorder::messages());

        TicketPaymentRecorder::attachReceiptFile($ticket, $payment, $request->file('receipt_file'));

        return back()->with('success', "Receipt attached to {$payment->receiptNumber()}.");
    }

    /** The actual receipt attached to a payment, from the private disk. */
    public function receiptFile(TicketBooking $ticket, TicketPayment $payment): StreamedResponse|RedirectResponse
    {
        return self::streamReceiptFile($ticket, $payment);
    }

    /** Shared with the ticketing desk: the receipt file of an entry on this booking. */
    public static function streamReceiptFile(TicketBooking $ticket, TicketPayment $payment): StreamedResponse|RedirectResponse
    {
        abort_unless($payment->ticket_booking_id === $ticket->id && $payment->hasReceiptFile(), 404);

        if (! DocumentStorage::disk()->exists($payment->receipt_file_path)) {
            return back()->with('error', 'The receipt file could not be found.');
        }

        return DocumentStorage::disk()->response($payment->receipt_file_path, $payment->receipt_file_name, [
            'Content-Type' => $payment->receipt_file_mime ?: 'application/octet-stream',
        ]);
    }

    public function receipt(TicketBooking $ticket, TicketPayment $payment): View
    {
        abort_unless($payment->ticket_booking_id === $ticket->id, 404);

        $payment->load('receivedBy');
        [$receivedToDate, $balanceAfter] = TicketPaymentRecorder::receiptFigures($ticket, $payment);

        return view('ticketing.tickets.receipt', [
            'ticket' => $ticket,
            'payment' => $payment,
            'receivedToDate' => $receivedToDate,
            'balanceAfter' => $balanceAfter,
            'backUrl' => route('cashier.payments.show', $ticket),
        ]);
    }

    /** Visa Assistance files: approved, with money to collect; or (?paid=1) paid in full. */
    public function visa(Request $request): View
    {
        $paid = $request->boolean('paid');
        $files = VisaApplication::withoutGlobalScope(OwnFilesScope::class)
            ->when($paid, fn ($q) => $q->where('total_amount', '>', 0)->whereColumn('amount_paid', '>=', 'total_amount'), fn ($q) => $q->awaitingPayment())
            ->when($request->filled('search'), function ($q) use ($request) {
                $like = '%'.addcslashes(trim((string) $request->input('search')), '%_\\').'%';
                $q->where(fn ($inner) => $inner->where('reference', 'like', $like)->orWhere('client_name', 'like', $like));
            })
            ->with('creator:id,name')
            ->orderByRaw('reviewed_at IS NULL')
            ->latest('reviewed_at')
            ->paginate(20)
            ->withQueryString();

        return view('cashier.visa-index', ['files' => $files, 'paid' => $paid]);
    }

    public function visaShow(int $file): View
    {
        $file = $this->visaFile($file);
        $file->load(['payments.receivedBy', 'creator', 'reviewedBy']);

        return view('cashier.visa-show', ['file' => $file, 'blockedReason' => VisaPaymentRecorder::blockedReason($file)]);
    }

    public function visaStore(Request $request, int $file, VisaPaymentRecorder $recorder): RedirectResponse
    {
        $file = $this->visaFile($file);

        if ($reason = VisaPaymentRecorder::blockedReason($file)) {
            return back()->with('error', $reason);
        }

        // The cashier confirms the money was received and the details are right, and is accountable for them.
        $validated = $request->validate(
            VisaPaymentRecorder::rules() + ['cashier_acknowledged' => ['accepted']],
            VisaPaymentRecorder::messages() + ['cashier_acknowledged.accepted' => 'Tick the acknowledgement to confirm the payment details are correct.'],
        );

        try {
            $recorder->record($file, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $file->refresh();

        return redirect()->route('cashier.visa.show', $file->id)->with('success', $file->outstandingBalance() > 0
            ? "Payment recorded on {$file->reference}. Balance: {$file->currency} ".number_format($file->outstandingBalance(), 2).'.'
            : "Payment recorded. {$file->reference} is paid in full.");
    }

    /** SRRV applications and ID renewals: approved, with money to collect; or (?paid=1) paid in full. */
    public function srrv(Request $request): View
    {
        $paid = $request->boolean('paid');
        $search = function ($q) use ($request) {
            $like = '%'.addcslashes(trim((string) $request->input('search')), '%_\\').'%';
            $q->where(fn ($inner) => $inner->where('reference', 'like', $like)->orWhere('retiree_name', 'like', $like));
        };
        $files = SrrvApplication::withoutGlobalScope(OwnFilesScope::class)
            ->when($paid, fn ($q) => $q->where('service_type', 'renewal_application')->where('service_fee', '>', 0)->whereColumn('amount_paid', '>=', 'service_fee'), fn ($q) => $q->awaitingPayment())
            ->when($request->filled('search'), $search)
            ->with('creator:id,name')
            ->orderByRaw('reviewed_at IS NULL')
            ->latest('reviewed_at')
            ->paginate(20)
            ->withQueryString();
        $renewals = SrrvRenewal::withoutGlobalScope(OwnFilesScope::class)
            ->when($paid, fn ($q) => $q->whereRaw('(fee_amount + service_fee - discount_amount) > 0')->whereRaw('fee_paid >= fee_amount')->whereRaw('amount_paid >= service_fee - discount_amount'), fn ($q) => $q->awaitingPayment())
            ->when($request->filled('search'), $search)
            ->with('creator:id,name')
            ->orderByRaw('reviewed_at IS NULL')
            ->latest('reviewed_at')
            ->paginate(20, ['*'], 'renewals_page')
            ->withQueryString();

        return view('cashier.srrv-index', ['files' => $files, 'renewals' => $renewals, 'paid' => $paid]);
    }

    /** An SRRV application's Statement of Account, printable at any time. */
    public function srrvSoa(int $file): View
    {
        $file = $this->srrvFile($file);

        return $this->srrvStatement($file, [['Service fee', $file->currency ?: 'PHP', (float) $file->service_fee, (float) $file->amount_paid]], route('cashier.srrv.show', $file->id));
    }

    /** An ID renewal's Statement of Account: the PRA fee (USD) and the service fee less its discount, each in its own currency. */
    public function srrvRenewalSoa(int $renewal): View
    {
        $file = SrrvRenewal::withoutGlobalScope(OwnFilesScope::class)->findOrFail($renewal);
        $discount = (float) $file->discount_amount > 0
            ? ' (less '.number_format((float) $file->discount_amount, 2).' discount'.($file->discount_type === 'percent' ? ', '.(float) $file->discount_value.'%' : '').')'
            : '';

        return $this->srrvStatement($file, [
            ['PRA ID renewal fee'.($file->years_paid > 1 ? " ({$file->years_paid} years)" : ''), SrrvRenewal::FEE_CURRENCY, (float) $file->fee_amount, (float) $file->fee_paid],
            ['Service fee'.$discount, $file->service_currency ?: SrrvRenewal::SERVICE_CURRENCY, $file->serviceDue(), (float) $file->amount_paid],
        ], route('cashier.srrv.renewals.show', $file->id));
    }

    /** @param  list<array{0: string, 1: string, 2: float, 3: float}>  $lines  what is charged: label, currency, amount, paid */
    private function srrvStatement(SrrvApplication|SrrvRenewal $file, array $lines, string $backUrl): View
    {
        $file->load(['payments.receivedBy', 'creator']);

        return view('cashier.srrv-soa', ['file' => $file, 'lines' => $lines, 'backUrl' => $backUrl]);
    }

    public function srrvShow(int $file): View
    {
        return $this->srrvPaymentPage($this->srrvFile($file));
    }

    public function srrvRenewalShow(int $renewal): View
    {
        return $this->srrvPaymentPage(SrrvRenewal::withoutGlobalScope(OwnFilesScope::class)->findOrFail($renewal));
    }

    public function srrvStore(Request $request, int $file, SrrvPaymentRecorder $recorder): RedirectResponse
    {
        return $this->takeSrrvPayment($request, $this->srrvFile($file), $recorder, 'cashier.srrv.show');
    }

    public function srrvRenewalStore(Request $request, int $renewal, SrrvPaymentRecorder $recorder): RedirectResponse
    {
        return $this->takeSrrvPayment($request, SrrvRenewal::withoutGlobalScope(OwnFilesScope::class)->findOrFail($renewal), $recorder, 'cashier.srrv.renewals.show');
    }

    private function srrvPaymentPage(SrrvApplication|SrrvRenewal $file): View
    {
        $file->load(['payments.receivedBy', 'creator', 'reviewedBy']);

        return view('cashier.srrv-show', ['file' => $file, 'blockedReason' => SrrvPaymentRecorder::blockedReason($file)]);
    }

    /** A payment on an SRRV application or ID renewal: the same rules, acknowledgement and messages for both. */
    private function takeSrrvPayment(Request $request, SrrvApplication|SrrvRenewal $file, SrrvPaymentRecorder $recorder, string $showRoute): RedirectResponse
    {
        if ($reason = SrrvPaymentRecorder::blockedReason($file)) {
            return back()->with('error', $reason);
        }

        // The cashier confirms the money was received and the details are right, and is accountable for them.
        $validated = $request->validate(
            SrrvPaymentRecorder::rules() + ['cashier_acknowledged' => ['accepted']],
            SrrvPaymentRecorder::messages() + ['cashier_acknowledged.accepted' => 'Tick the acknowledgement to confirm the payment details are correct.'],
        );

        try {
            $recorder->record($file, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $file->refresh();

        if ($file instanceof SrrvRenewal) {
            $left = 'PRA fee balance: USD '.number_format($file->feeBalance(), 2).'; service fee balance: '.($file->service_currency ?: 'PHP').' '.number_format($file->serviceBalance(), 2).'.';

            return redirect()->route($showRoute, $file->id)->with('success', $file->isFullyPaid()
                ? "Payment recorded. {$file->reference} is paid in full."
                : "Payment recorded on {$file->reference}. {$left}");
        }

        return redirect()->route($showRoute, $file->id)->with('success', $file->outstandingBalance() > 0
            ? "Payment recorded on {$file->reference}. Balance: {$file->currency} ".number_format($file->outstandingBalance(), 2).'.'
            : "Payment recorded. {$file->reference} is paid in full.");
    }

    /** Local tour bookings: approved, with money to collect; or (?paid=1) paid in full. */
    public function localTours(Request $request): View
    {
        $paid = $request->boolean('paid');
        $files = LocalTourBooking::withoutGlobalScope(OwnFilesScope::class)
            ->when($paid, fn ($q) => $q->where('total_amount', '>', 0)->whereColumn('amount_paid', '>=', 'total_amount'), fn ($q) => $q->awaitingPayment())
            ->when($request->filled('search'), function ($q) use ($request) {
                $like = '%'.addcslashes(trim((string) $request->input('search')), '%_\\').'%';
                $q->where(fn ($inner) => $inner->where('reference', 'like', $like)->orWhere('lead_guest_name', 'like', $like));
            })
            ->with('creator:id,name')
            ->orderByRaw('reviewed_at IS NULL')
            ->latest('reviewed_at')
            ->paginate(20)
            ->withQueryString();

        return view('cashier.local-tours-index', ['files' => $files, 'paid' => $paid]);
    }

    public function localTourShow(int $file): View
    {
        $file = $this->localTourFile($file);
        $file->load(['payments.receivedBy', 'creator', 'reviewedBy']);

        return view('cashier.local-tours-show', ['file' => $file, 'blockedReason' => LocalTourPaymentRecorder::blockedReason($file)]);
    }

    public function localTourStore(Request $request, int $file, LocalTourPaymentRecorder $recorder): RedirectResponse
    {
        $file = $this->localTourFile($file);

        if ($reason = LocalTourPaymentRecorder::blockedReason($file)) {
            return back()->with('error', $reason);
        }

        // The cashier confirms the money was received and the details are right, and is accountable for them.
        $validated = $request->validate(
            LocalTourPaymentRecorder::rules() + ['cashier_acknowledged' => ['accepted']],
            LocalTourPaymentRecorder::messages() + ['cashier_acknowledged.accepted' => 'Tick the acknowledgement to confirm the payment details are correct.'],
        );

        try {
            $recorder->record($file, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $file->refresh();

        return redirect()->route('cashier.local-tours.show', $file->id)->with('success', $file->outstandingBalance() > 0
            ? "Payment recorded on {$file->reference}. Balance: ₱".number_format($file->outstandingBalance(), 2).'.'
            : "Payment recorded. {$file->reference} is paid in full: the agent can release the voucher.");
    }

    /**
     * Immigration files the admin approved, with money to collect; or (?paid=1) paid in full: Visa Extension rows and
     * every service's cases. A Visa Extension's first payment renews the visa; a case goes to the BI after its first payment.
     */
    public function immigration(Request $request): View
    {
        $paid = $request->boolean('paid');
        $search = trim((string) $request->input('search'));
        $reference = ImmigrationCases::parseReference($search);
        // Paid (?paid=1) or still owing, compared in SQL so the limit keeps the right rows.
        $owing = fn (string $cost) => fn ($q) => $q->where($cost, '>', 0)
            ->whereRaw($paid ? "COALESCE(amount_paid, 0) >= {$cost}" : "COALESCE(amount_paid, 0) < {$cost}");
        $client = fn ($q) => $q->withoutGlobalScopes();
        // The search runs in SQL, before the limit, so an old file is still found: the client's name or passport.
        $clients = fn () => ImmigrationClient::withoutGlobalScopes()->search($search)->select('id');

        // shortcut: up to 200 of each kind, newest approval first, with no paging; page it in SQL if the lists grow.
        $extensions = ImmigrationClientExtension::withoutGlobalScopes()->where('approval_status', 'approved')
            ->where($owing('estimated_cost'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('soa_or_number', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereIn('immigration_client_id', $clients())))
            ->with(['client' => $client, 'acknowledgedBy:id,name'])->latest('reviewed_at')->limit(200)->get()
            ->map(fn (ImmigrationClientExtension $row): array => [
                'service' => 'Visa Extension',
                'reference' => $row->soa_or_number ?? '—',
                'client' => $row->client?->full_name ?? 'Unknown client',
                'passport' => $row->client?->passport_number,
                'detail' => $row->ordinal.' extension'.($row->duration ? ' · '.$row->duration : '').' · '.($row->visa_extended_at ? 'Visa renewed' : 'Visa not renewed yet'),
                'agent' => $row->acknowledgedBy?->name,
                'cost' => (float) $row->estimated_cost,
                'paid' => (float) $row->amount_paid,
                'balance' => $row->balance(),
                'url' => route('cashier.immigration.show', $row->id),
                'at' => $row->reviewed_at,
            ]);

        $cases = collect([ImmigrationOverstay::class, ImmigrationRestamping::class, ImmigrationPetition::class])
            // A reference (ECC-2026-0004) finds that one case, so the other kinds are skipped.
            ->reject(fn (string $model) => $reference !== null && ! $this->caseKindIs($model, $reference['kind']))
            ->flatMap(fn (string $model) => $model::withoutGlobalScopes()->where('approval_status', 'approved')
                ->where($owing('fee'))
                ->when($search !== '', fn ($q) => $reference !== null
                    ? $q->whereKey($reference['id'])->when($model === ImmigrationPetition::class, fn ($p) => $p->where('type', $reference['kind']))
                    : $q->whereIn('immigration_client_id', $clients()))
                ->with(['client' => $client, 'acknowledgedBy:id,name'])->latest('reviewed_at')->limit(200)->get())
            ->map(fn (Model $case): array => [
                'service' => ImmigrationCases::kinds()[ImmigrationCases::kindOf($case)]['label'],
                'reference' => $case->reference(),
                'client' => $case->client?->full_name ?? 'Unknown client',
                'passport' => $case->client?->passport_number,
                'detail' => (float) $case->amount_paid > 0 ? 'Can go to the BI' : 'Goes to the BI after a payment',
                'agent' => $case->acknowledgedBy?->name,
                'cost' => (float) $case->fee,
                'paid' => (float) $case->amount_paid,
                'balance' => (float) $case->paymentBalance(),
                'url' => route('cashier.immigration.cases.show', [ImmigrationCases::kindOf($case), $case->getKey()]),
                'at' => $case->reviewed_at,
            ]);

        $rows = $extensions->concat($cases)
            ->sortByDesc(fn (array $row) => $row['at']?->timestamp ?? 0)
            ->values();

        return view('cashier.immigration-index', ['rows' => $rows, 'paid' => $paid]);
    }

    public function immigrationShow(int $extension): View
    {
        $row = $this->extensionRow($extension);
        $row->load(['payments.receivedBy', 'acknowledgedBy', 'reviewedBy', 'client' => fn ($q) => $q->withoutGlobalScopes()]);
        $client = $row->client;

        return view('cashier.immigration-show', [
            'title' => $row->soa_or_number ?? 'Visa Extension',
            'subtitle' => collect([
                $client?->full_name ?? 'Unknown client', $client?->passport_number ? 'Passport '.$client->passport_number : null,
                $row->ordinal.' Visa Extension'.($row->duration ? ' ('.$row->duration.')' : '').($row->extension_date ? ' · '.$row->extension_date->format('M j, Y') : ''),
            ])->filter()->implode(' · '),
            'file' => $row,
            'total' => (float) $row->estimated_cost,
            'balance' => $row->balance(),
            'progress' => $row->visa_extended_at
                ? ['ok', 'The visa was renewed on '.$row->visa_extended_at->format('M j, Y').($client?->visa_expiry_date ? '. Valid until '.$client->visa_expiry_date->format('F j, Y').'.' : '.')]
                : ['wait', 'The visa is not renewed yet: it is renewed when the first payment is recorded.'],
            'blockedReason' => ImmigrationExtensionPaymentRecorder::blockedReason($row),
            'storeUrl' => route('cashier.immigration.store', $row->id),
        ]);
    }

    public function immigrationStore(Request $request, int $extension, ImmigrationExtensionPaymentRecorder $recorder): RedirectResponse
    {
        $row = $this->extensionRow($extension);

        if ($reason = ImmigrationExtensionPaymentRecorder::blockedReason($row)) {
            return back()->with('error', $reason);
        }

        $validated = $this->validateImmigrationPayment($request);

        try {
            $until = $recorder->record($row, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $row->refresh();

        return redirect()->route('cashier.immigration.show', $row->id)->with('success', 'Payment recorded on '.$row->soa_or_number.'.'
            .($until ? ' The visa is renewed until '.$until->format('F j, Y').'.' : '')
            .($row->balance() > 0 ? ' Balance: ₱'.number_format($row->balance(), 2).'.' : ' Paid in full.'));
    }

    public function immigrationCaseShow(string $kind, int $id): View
    {
        $case = $this->immigrationCase($kind, $id);
        $case->load(['payments.receivedBy', 'acknowledgedBy', 'reviewedBy', 'client' => fn ($q) => $q->withoutGlobalScopes()]);
        $client = $case->client;

        return view('cashier.immigration-show', [
            'title' => $case->reference(),
            'subtitle' => collect([
                $client?->full_name ?? 'Unknown client', $client?->passport_number ? 'Passport '.$client->passport_number : null,
                ImmigrationCases::kinds()[ImmigrationCases::kindOf($case)]['label'],
            ])->filter()->implode(' · '),
            'file' => $case,
            'total' => (float) $case->fee,
            'balance' => (float) $case->paymentBalance(),
            'progress' => (float) $case->amount_paid > 0
                ? ['ok', 'A payment is on file: the agent can file it with the BI.']
                : ['wait', 'Not filed with the BI yet: the agent can mark it Submitted once the first payment is recorded.'],
            'blockedReason' => ImmigrationCasePaymentRecorder::blockedReason($case),
            'storeUrl' => route('cashier.immigration.cases.store', [$kind, $id]),
        ]);
    }

    public function immigrationCaseStore(Request $request, string $kind, int $id, ImmigrationCasePaymentRecorder $recorder): RedirectResponse
    {
        $case = $this->immigrationCase($kind, $id);

        if ($reason = ImmigrationCasePaymentRecorder::blockedReason($case)) {
            return back()->with('error', $reason);
        }

        $validated = $this->validateImmigrationPayment($request);

        try {
            $recorder->record($case, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $balance = (float) $case->refresh()->paymentBalance();

        return redirect()->route('cashier.immigration.cases.show', [$kind, $id])->with('success', "Payment recorded on {$case->reference()}. The agent can now file it with the BI."
            .($balance > 0 ? ' Balance: ₱'.number_format($balance, 2).'.' : ' Paid in full.'));
    }

    /**
     * The payment form, with the cashier's acknowledgement: they confirm the money was received and the details are right.
     *
     * @return array<string, mixed>
     */
    private function validateImmigrationPayment(Request $request): array
    {
        return $request->validate(
            ImmigrationExtensionPaymentRecorder::rules() + ['cashier_acknowledged' => ['accepted']],
            ImmigrationExtensionPaymentRecorder::messages() + ['cashier_acknowledged.accepted' => 'Tick the acknowledgement to confirm the payment details are correct.'],
        );
    }

    /** A Visa Extension ledger row by id, whoever's folder it is in (the cashier sees every desk's approved files). */
    private function extensionRow(int $id): ImmigrationClientExtension
    {
        return ImmigrationClientExtension::withoutGlobalScopes()->findOrFail($id);
    }

    /** Whether a case model holds this kind: overstay, restamping, or (the petitions) one of their types. */
    private function caseKindIs(string $model, string $kind): bool
    {
        return match ($model) {
            ImmigrationOverstay::class => $kind === 'overstay',
            ImmigrationRestamping::class => $kind === 'restamping',
            default => in_array($kind, ImmigrationPetition::SERVICES, true),
        };
    }

    /** An immigration case by its kind (overstay, restamping or a petition type) and id, whoever's folder it is in. */
    private function immigrationCase(string $kind, int $id): Model
    {
        return match (true) {
            $kind === 'overstay' => ImmigrationOverstay::withoutGlobalScopes()->findOrFail($id),
            $kind === 'restamping' => ImmigrationRestamping::withoutGlobalScopes()->findOrFail($id),
            in_array($kind, ImmigrationPetition::SERVICES, true) => ImmigrationPetition::withoutGlobalScopes()->where('type', $kind)->findOrFail($id),
            default => abort(404),
        };
    }

    /** A local tour booking by id, whoever opened it (the cashier sees every desk's approved files). */
    private function localTourFile(int $id): LocalTourBooking
    {
        return LocalTourBooking::withoutGlobalScope(OwnFilesScope::class)->findOrFail($id);
    }

    /** An SRRV application by id, whoever opened it (the cashier sees every desk's approved files). */
    private function srrvFile(int $id): SrrvApplication
    {
        return SrrvApplication::withoutGlobalScope(OwnFilesScope::class)->where('service_type', 'renewal_application')->findOrFail($id);
    }

    /** A visa file by id, whoever opened it (the cashier sees every desk's approved files). */
    private function visaFile(int $id): VisaApplication
    {
        return VisaApplication::withoutGlobalScope(OwnFilesScope::class)->findOrFail($id);
    }

    /**
     * @param  Builder<TicketBooking>  $query
     * @return Builder<TicketBooking>
     */
    private function search($query, Request $request)
    {
        if ($request->filled('search')) {
            $like = '%'.addcslashes(trim((string) $request->input('search')), '%_\\').'%';
            $query->where(fn ($inner) => $inner
                ->where('booking_reference', 'like', $like)
                ->orWhere('contact_name', 'like', $like));
        }

        return $query;
    }
}
