<?php

use App\Http\Controllers\Admin\AdminActivityLogController;
use App\Http\Controllers\Admin\AdminAgentController;
use App\Http\Controllers\Admin\AdminBookingController;
use App\Http\Controllers\Admin\AdminChatController;
use App\Http\Controllers\Admin\AdminClientSheetController;
use App\Http\Controllers\Admin\AdminCommissionController;
use App\Http\Controllers\Admin\AdminCorporateAccountController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDestinationController;
use App\Http\Controllers\Admin\AdminExpiringDocumentsController;
use App\Http\Controllers\Admin\AdminFaqController;
use App\Http\Controllers\Admin\AdminImmigrationPricingController;
use App\Http\Controllers\Admin\AdminInquiryController;
use App\Http\Controllers\Admin\AdminInsurancePlanController;
use App\Http\Controllers\Admin\AdminPackageConfiguratorController;
use App\Http\Controllers\Admin\AdminPackageController;
use App\Http\Controllers\Admin\AdminServiceController;
use App\Http\Controllers\Admin\AdminStaffRoleController;
use App\Http\Controllers\Admin\AdminTestimonialController;
use App\Http\Controllers\Admin\AdminTicketApprovalController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\FileOwnerController;
use App\Http\Controllers\Admin\ImmigrationApprovalController;
use App\Http\Controllers\Admin\ImmigrationCaseController;
use App\Http\Controllers\Admin\ImmigrationDashboardController;
use App\Http\Controllers\Admin\ImmigrationQuotationController;
use App\Http\Controllers\Admin\LocalTourApprovalController;
use App\Http\Controllers\Admin\MessageTemplateController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\SrrvApprovalController;
use App\Http\Controllers\Admin\VisaApprovalController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\Cashier\CashierController;
use App\Http\Controllers\Cashier\CorporateReceivableController;
use App\Http\Controllers\ClientDuplicateCheckController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CruiseServices\CruiseBookingController;
use App\Http\Controllers\DataPrivacyConsentController;
use App\Http\Controllers\DeskDraftController;
use App\Http\Controllers\GuestChatController;
use App\Http\Controllers\LocalTours\LocalTourBookingController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Srrv\SrrvAgreementController;
use App\Http\Controllers\Srrv\SrrvApplicationController;
use App\Http\Controllers\Srrv\SrrvClientLookupController;
use App\Http\Controllers\Srrv\SrrvDashboardController;
use App\Http\Controllers\Srrv\SrrvFormController;
use App\Http\Controllers\Srrv\SrrvPraController;
use App\Http\Controllers\Srrv\SrrvRenewalController;
use App\Http\Controllers\Srrv\SrrvServiceRequestController;
use App\Http\Controllers\Ticketing\BookingAgreementController;
use App\Http\Controllers\Ticketing\TicketAirlineController;
use App\Http\Controllers\Ticketing\TicketBookingController;
use App\Http\Controllers\Ticketing\TicketBookingDocumentController;
use App\Http\Controllers\Ticketing\TicketClientController;
use App\Http\Controllers\Ticketing\TicketDraftController;
use App\Http\Controllers\Ticketing\TicketFlightChangeController;
use App\Http\Controllers\Ticketing\TicketingDashboardController;
use App\Http\Controllers\Ticketing\TicketInsurancePlanController;
use App\Http\Controllers\Ticketing\TicketMessageController;
use App\Http\Controllers\Ticketing\TicketQuotationController;
use App\Http\Controllers\Ticketing\VisaWaiverController;
use App\Http\Controllers\TravelPackageController;
use App\Http\Controllers\UserDocumentController;
use App\Http\Controllers\VisaAssistance\TouristVisaApplicationController;
use App\Http\Controllers\VisaAssistance\VisaApplicationController;
use App\Http\Controllers\VisaAssistance\VisaAssistanceDashboardController;
use App\Http\Controllers\VisaAssistance\VisaFeeController;
use App\Http\Controllers\VisaAssistance\VisaReferralController;
use App\Http\Controllers\VisaAssistance\VisaWorksheetController;
use App\Models\ImmigrationClientDocument;
use App\Models\ImmigrationOverstay;
use App\Models\ImmigrationPetition;
use App\Models\ImmigrationRestamping;
use App\Models\TouristVisaApplication;
use App\Models\VisaApplication;
use App\Support\AdminNotifications;
use App\Support\MessageTemplates;
use App\Support\PhotoCredits;
use App\Support\SrrvForms;
use App\Support\TicketNotifications;
use App\Support\VisaWorksheets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public Front-end Routes
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/services', [PageController::class, 'services'])->name('services');
Route::get('/tours', [PageController::class, 'tours'])->name('tours');
Route::get('/cruises', [PageController::class, 'cruises'])->name('cruises');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [ContactController::class, 'submit'])->name('contact.submit')->middleware('throttle:contact');
Route::get('/gallery', [PageController::class, 'gallery'])->name('gallery');
Route::get('/why-us', [PageController::class, 'whyUs'])->name('why-us');
Route::get('/testimonials', [PageController::class, 'testimonials'])->name('testimonials');
Route::get('/faq', [PageController::class, 'faq'])->name('faq');
Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Public Live Chat Routes
// Poll runs on a short loop, so it carries a much higher ceiling than send.
Route::post('/chat/init', [GuestChatController::class, 'init'])->name('guest-chat.init')->middleware('throttle:chat-init');
Route::post('/chat/send', [GuestChatController::class, 'send'])->name('guest-chat.send')->middleware('throttle:chat-send');
Route::get('/chat/poll', [GuestChatController::class, 'poll'])->name('guest-chat.poll')->middleware('throttle:chat-poll');
Route::post('/chat/info', [GuestChatController::class, 'updateInfo'])->name('guest-chat.info')->middleware('throttle:chat-info');
Route::get('/chat/attachments/{file}', [GuestChatController::class, 'attachment'])->name('chat.attachment')->where('file', '[\w.-]+')->middleware(['signed', 'throttle:chat-poll']);
Route::post('/chat/request-agent', [GuestChatController::class, 'requestAgent'])->name('guest-chat.request-agent')->middleware('throttle:chat-send');

// Public Package Directory & Details
Route::get('/packages', [TravelPackageController::class, 'index'])->name('packages.index');
Route::get('/packages/{package}', [TravelPackageController::class, 'show'])->name('packages.show');

// Public Booking System Routes
Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store')->middleware('throttle:bookings');
// The page shows the booker's contact details, so guessing references is slowed down.
Route::get('/bookings/{reference}', [BookingController::class, 'confirmation'])->name('bookings.confirmation')->middleware('throttle:30,1');

// Entry point for the ticketing system: signed-in staff go straight to the New Ticket Booking page;
// everyone else signs in first and is sent back to it afterwards.
Route::get('/ticketing/login', function (Request $request) {
    if (auth()->check()) {
        return redirect()->route('ticketing.tickets.create');
    }

    $request->session()->put('url.intended', route('ticketing.tickets.create'));

    return redirect()->route('admin.login');
})->name('ticketing.login');

// Authentication Routes. Clients have no account to sign in to: staff register them
// at the desks. /login stays as the address Laravel sends signed-out visitors to, and
// hands them to the staff sign-in.
Route::get('/login', fn () => redirect()->route('admin.login'))->name('login');

Route::middleware(['guest'])->group(function () {
    Route::get('/agent/login', [AuthController::class, 'showAgentLogin'])->name('agent.login');
    Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');

    // The login forms previously accepted unlimited attempts.
    Route::middleware('throttle:login')->group(function () {
        Route::post('/agent/login', [AuthController::class, 'agentLogin'])->name('agent.login.submit');
        Route::post('/admin/login', [AuthController::class, 'adminLogin']);
    });
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Private identity documents. These live on the private disk, so they are only
// reachable here — the controller decides who is entitled to see them.
Route::middleware(['auth'])->group(function () {
    Route::get('/users/{user}/profile-photo', [UserDocumentController::class, 'profilePhoto'])->name('users.profile-photo');
    Route::get('/users/{user}/government-id', [UserDocumentController::class, 'governmentId'])->name('users.government-id');
    // A client can have several passport scans: the number is the scan's place in their list (the first when left off).
    Route::get('/users/{user}/passport/{index?}', [UserDocumentController::class, 'passport'])->whereNumber('index')->name('users.passport');
    Route::get('/users/{user}/stamps', [UserDocumentController::class, 'stamps'])->name('users.stamps');
    Route::get('/users/{user}/arrival-stamp', [UserDocumentController::class, 'arrivalStamp'])->name('users.arrival-stamp');
});

// Ticketing Portal Routes (Protected by Auth & Ticketing Middleware)
Route::middleware(['auth', 'ticketing'])->prefix('ticketing')->name('ticketing.')->group(function () {
    Route::get('/', [TicketingDashboardController::class, 'index']);
    Route::get('/dashboard', [TicketingDashboardController::class, 'index'])->name('dashboard');
    Route::get('/notifications', fn (Request $request) => response()->json(TicketNotifications::forAgent($request->user())))
        ->middleware('throttle:120,1')->name('notifications');
    // Find or register the client first; the booking is then filled from their profile.
    Route::get('/clients/search', [TicketClientController::class, 'search'])->name('clients.search');
    Route::get('/companies/{corporate}/members', [TicketClientController::class, 'members'])->name('companies.members');
    Route::get('/clients/create', [TicketClientController::class, 'create'])->name('clients.create');
    Route::get('/clients/check-duplicate', ClientDuplicateCheckController::class)->middleware('throttle:60,1')->name('clients.check-duplicate');
    Route::post('/clients', [TicketClientController::class, 'store'])->name('clients.store');
    // Re-upload from the wizard: replaces the passport or ID scan on the client's profile, which bookings then copy.
    Route::post('/clients/{client}/passport', [TicketClientController::class, 'updatePassport'])->middleware('throttle:30,1')->name('clients.passport');
    Route::post('/clients/{client}/government-id', [TicketClientController::class, 'updateGovernmentId'])->middleware('throttle:30,1')->name('clients.government-id');

    // Tickets saved as pending in the wizard, to continue later (before the tickets resource so 'pending' is not read as a ticket id).
    Route::post('/tickets/pending', [TicketDraftController::class, 'store'])->name('tickets.pending.store');
    Route::delete('/tickets/pending/{draft}', [TicketDraftController::class, 'destroy'])->name('tickets.pending.destroy');
    // Quotations (saved without the travel documents) and turning one into a booking.
    Route::get('/quotations', [TicketQuotationController::class, 'index'])->name('quotations.index');
    Route::get('/tickets/{ticket}/convert', [TicketQuotationController::class, 'convert'])->middleware('can:ticketing.create')->name('quotations.convert');
    Route::post('/tickets/{ticket}/convert', [TicketQuotationController::class, 'storeConversion'])->middleware('can:ticketing.create')->name('quotations.store-conversion');
    Route::post('/tickets/{ticket}/quote-validity', [TicketQuotationController::class, 'validity'])->name('quotations.validity');
    Route::get('/tickets/{ticket}/quotation', [TicketQuotationController::class, 'print'])->name('quotations.print');
    Route::resource('tickets', TicketBookingController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::get('/documents/{document}/download', [TicketBookingController::class, 'downloadDocument'])->name('documents.download');

    // Payment must be settled in full before a ticket can be issued; issuance
    // stays a separate, consent-gated action rather than a payment side effect.
    Route::post('/tickets/{ticket}/payment', [TicketBookingController::class, 'updatePayment'])->name('tickets.payment');
    Route::get('/tickets/{ticket}/payments/{payment}/receipt', [TicketBookingController::class, 'receipt'])->name('tickets.payments.receipt');
    Route::get('/tickets/{ticket}/payments/{payment}/receipt-file', [TicketBookingController::class, 'receiptFile'])->name('tickets.payments.receipt-file');
    // A cancelled booking keeps its record; money already received goes back through a refund entry.
    Route::post('/tickets/{ticket}/cancel', [TicketBookingController::class, 'cancel'])->name('tickets.cancel');
    Route::post('/tickets/{ticket}/refund', [TicketBookingController::class, 'refund'])->name('tickets.refund');
    Route::post('/tickets/{ticket}/issue', [TicketBookingController::class, 'issue'])->name('tickets.issue');
    // A delay, new date or cancellation by the airline: updates the flight, keeps the history and tells the client.
    Route::post('/tickets/{ticket}/flight-changes', [TicketFlightChangeController::class, 'store'])->name('tickets.flight-changes.store');
    Route::post('/tickets/{ticket}/flight-changes/{flightChange}/notify', [TicketFlightChangeController::class, 'notify'])
        ->middleware('throttle:30,1')->scopeBindings()->name('tickets.flight-changes.notify');
    // Documents not at hand in the wizard are attached here, any time before the ticket is issued.
    Route::post('/tickets/{ticket}/passengers/{passenger}/documents', [TicketBookingController::class, 'storeDocument'])
        ->middleware('throttle:60,1')->scopeBindings()->name('tickets.passengers.documents.store');
    Route::put('/tickets/{ticket}/restrictions', [TicketBookingController::class, 'updateRestrictions'])->name('tickets.restrictions');
    // The airline hold (PNR and ticketing deadline), saved without sending the booking back for approval.
    Route::put('/tickets/{ticket}/hold', [TicketBookingController::class, 'updateHold'])->name('tickets.hold');
    // A returned booking sent back to the approvers as it is.
    Route::post('/tickets/{ticket}/resubmit', [TicketBookingController::class, 'resubmit'])->name('tickets.resubmit');
    // Supporting documents kept with the booking: the real e-ticket, hotel and tour vouchers, receipts.
    Route::post('/tickets/{ticket}/supporting-documents', [TicketBookingDocumentController::class, 'store'])
        ->middleware('throttle:30,1')->name('tickets.supporting-documents.store');
    Route::delete('/tickets/{ticket}/supporting-documents/{supportingDocument}', [TicketBookingDocumentController::class, 'destroy'])
        ->scopeBindings()->name('tickets.supporting-documents.destroy');
    Route::get('/supporting-documents/{document}/download', [TicketBookingDocumentController::class, 'download'])->name('supporting-documents.download');
    Route::get('/tickets/{ticket}/voucher', [TicketBookingController::class, 'voucher'])->name('tickets.voucher');
    Route::get('/tickets/{ticket}/consent', [DataPrivacyConsentController::class, 'ticket'])->name('tickets.consent');
    // Signed by a client who books before the visa is approved (a passenger marked Need Visa Assistance).
    Route::get('/tickets/{ticket}/visa-waiver', [VisaWaiverController::class, 'show'])->name('tickets.visa-waiver');
    Route::get('/tickets/{ticket}/visa-waiver/pdf', [VisaWaiverController::class, 'pdf'])->name('tickets.visa-waiver.pdf');
    Route::post('/tickets/{ticket}/visa-waiver/signed', [VisaWaiverController::class, 'sign'])->middleware('throttle:30,1')->name('tickets.visa-waiver.sign');
    Route::get('/tickets/{ticket}/visa-waiver/signed', [VisaWaiverController::class, 'signed'])->name('tickets.visa-waiver.signed');

    // Emails staff send the client on demand.
    Route::post('/tickets/{ticket}/reminder', [TicketMessageController::class, 'reminder'])->name('tickets.reminder');
    Route::post('/tickets/{ticket}/documents', [TicketMessageController::class, 'documents'])->name('tickets.documents');

    // Airlines offered in the wizard's fare search. Switched off, never deleted. Everyone at the desk
    // sees them; changing the catalog and its prices takes "Manage prices".
    Route::resource('airlines', TicketAirlineController::class)->only(['index']);
    Route::resource('airlines', TicketAirlineController::class)->only(['store', 'update'])->middleware('can:prices.manage');
    // The travel insurance plans offered under Contact & Extras (the same plans as Admin > Travel Insurance).
    Route::resource('insurance-plans', TicketInsurancePlanController::class)->only(['index', 'store', 'update'])->middleware('can:prices.manage');

    // Booking Agreements (Auto-completed with Agent Pricing)
    Route::get('/tickets/{ticket}/agreement/create', [BookingAgreementController::class, 'create'])->name('agreements.create');
    Route::post('/tickets/{ticket}/agreement', [BookingAgreementController::class, 'store'])->name('agreements.store');
    Route::get('/agreements/{agreement}', [BookingAgreementController::class, 'show'])->name('agreements.show');
    Route::get('/agreements/{agreement}/edit', [BookingAgreementController::class, 'edit'])->name('agreements.edit');
    Route::put('/agreements/{agreement}', [BookingAgreementController::class, 'update'])->name('agreements.update');
});

// Visa Assistance Counter (Protected by Auth & Visa Assistance Middleware)
// Three services at one counter: visit visa, e-Visa, and passporting.
Route::middleware(['auth', 'visa'])->prefix('visa-assistance')->name('visa.')->group(function () {
    Route::get('/', [VisaAssistanceDashboardController::class, 'index']);
    Route::get('/dashboard', [VisaAssistanceDashboardController::class, 'index'])->name('dashboard');

    // Ticketing bookings whose passengers need visa or passport help, and the bell that reports them.
    Route::get('/ticketing-referrals', [VisaReferralController::class, 'index'])->name('referrals');

    // The counter's fee schedule: everyone at the counter reads it; changing it takes "Manage prices".
    Route::get('/fees', [VisaFeeController::class, 'index'])->name('fees.index');
    Route::middleware('can:prices.manage')->group(function () {
        Route::post('/fees', [VisaFeeController::class, 'store'])->name('fees.store');
        Route::put('/fees/{fee}', [VisaFeeController::class, 'update'])->name('fees.update');
        Route::delete('/fees/{fee}', [VisaFeeController::class, 'destroy'])->name('fees.destroy');
    });
    Route::get('/notifications', [VisaReferralController::class, 'notifications'])->middleware('throttle:120,1')->name('notifications');

    // Save as Pending: a half-filled form kept to continue later (no file yet, nothing sent for approval).
    Route::match(['post', 'put', 'patch'], '/pending', [DeskDraftController::class, 'store'])->name('pending.store')->defaults('desk', 'visa');
    Route::get('/pending/{deskDraft}', [DeskDraftController::class, 'continue'])->name('pending.continue')->defaults('desk', 'visa');
    Route::delete('/pending/{deskDraft}', [DeskDraftController::class, 'destroy'])->name('pending.destroy')->defaults('desk', 'visa');

    // A service's open files; New goes on to start one.
    Route::get('/services/{service}', [VisaApplicationController::class, 'services'])->whereIn('service', VisaApplication::SERVICE_TYPES)->name('services');

    // Type-ahead: counter files and registered clients, by name, email, phone or passport
    Route::get('/lookup', [VisaApplicationController::class, 'lookup'])->name('lookup');

    // Add a new client: choose the country or visa first, since each has its own form.
    Route::get('/visit-visa/new', [VisaApplicationController::class, 'start'])->name('visit.new');
    // ...then the file itself, step by step (Step 0 Overview first).
    Route::get('/visit-visa/new/file', [VisaApplicationController::class, 'wizard'])->name('visit.file');

    // Counter files
    Route::resource('applications', VisaApplicationController::class);
    Route::post('/applications/{application}/advance', [VisaApplicationController::class, 'advance'])->name('applications.advance');
    Route::post('/applications/{application}/send-to-admin', [VisaApplicationController::class, 'sendToAdmin'])->name('applications.send-to-admin');
    // A new file opened from this one: its details carry over into the wizard.
    Route::get('/applications/{application}/copy', [VisaApplicationController::class, 'copy'])->name('applications.copy');
    Route::post('/applications/{application}/notify-approved', [VisaApplicationController::class, 'notifyApproved'])->middleware('throttle:20,1')->name('applications.notify-approved');
    Route::post('/applications/{application}/cancel', [VisaApplicationController::class, 'cancel'])->name('applications.cancel');
    // Each stage's work is recorded before the file may advance.
    Route::post('/applications/{application}/stage', [VisaApplicationController::class, 'recordStage'])->name('applications.stage');
    // Notice: email the client the message the agent pasted from the template and edited, at any stage.
    Route::post('/applications/{application}/notify', [VisaApplicationController::class, 'notifyClient'])->middleware('throttle:20,1')->name('applications.notify');
    // A released file is locked: an agent asks the admin to unlock it; an approver reopens it.
    Route::post('/applications/{application}/request-edit', [VisaApplicationController::class, 'requestEdit'])->name('applications.request-edit');
    Route::post('/applications/{application}/reopen', [VisaApplicationController::class, 'reopen'])->name('applications.reopen');
    // Email the client that a finished stage is done.
    Route::post('/applications/{application}/stages/{stage}/notify', [VisaApplicationController::class, 'notifyStage'])
        ->whereIn('stage', array_keys(VisaApplication::STAGE_LABELS))
        ->name('applications.stages.notify');
    // Non-Immigrant: requests for more documents, and the optional add-ons.
    Route::post('/applications/{application}/checklist', [VisaApplicationController::class, 'toggleChecklist'])->name('applications.checklist');
    Route::post('/applications/{application}/checklist/upload', [VisaApplicationController::class, 'uploadChecklistDocument'])
        ->middleware('throttle:60,1')->name('applications.checklist.upload');
    Route::get('/applications/{application}/checklist/print', [VisaApplicationController::class, 'printChecklist'])->name('applications.checklist.print');
    // Blank forms, to fill in by hand (no file's data on them)
    Route::get('/forms/agreement', [VisaApplicationController::class, 'blankAgreement'])->name('agreement-blank');
    Route::get('/forms/consent', [DataPrivacyConsentController::class, 'visaBlank'])->name('consent-blank');
    Route::get('/checklists/{key}', [VisaApplicationController::class, 'blankChecklist'])->where('key', '[a-z0-9_]+')->name('checklists.blank');
    Route::post('/applications/{application}/forms', [VisaApplicationController::class, 'storeDraftedForms'])->middleware('throttle:30,1')->name('applications.forms.store');
    Route::post('/applications/{application}/requests', [VisaApplicationController::class, 'storeRequest'])->name('applications.requests.store');
    // A guided E-Visa's Step 3 document (config/evisa_countries.php) ticked as received on paper, or unticked.
    // An Immigrant document (config/immigrant_visas.php) marked received on paper, not applicable, or neither.
    Route::post('/applications/{application}/immigrant-checklist', [VisaApplicationController::class, 'markImmigrantDocument'])->name('applications.immigrant-checklist');
    Route::post('/applications/{application}/evisa-checklist', [VisaApplicationController::class, 'toggleEVisaDocument'])->name('applications.evisa-checklist');
    // E-Visa Step 4: the visa fee AMEGA paid on the e-visa website, with its receipt.
    Route::post('/applications/{application}/evisa-fee', [VisaApplicationController::class, 'recordEVisaFee'])->middleware('throttle:30,1')->name('applications.evisa-fee');
    // Japan and Korea: the hand-over to the partner accredited agency, and the passport coming back from it.
    Route::get('/applications/{application}/liaison-acknowledgement', [VisaApplicationController::class, 'liaisonAcknowledgement'])->name('applications.liaison-acknowledgement');
    Route::post('/applications/{application}/liaison', [VisaApplicationController::class, 'recordLiaison'])->middleware('throttle:30,1')->name('applications.liaison');
    Route::post('/applications/{application}/requests/{index}/received', [VisaApplicationController::class, 'receiveRequest'])
        ->whereNumber('index')->name('applications.requests.received');
    Route::post('/applications/{application}/addons', [VisaApplicationController::class, 'recordAddons'])->name('applications.addons');
    Route::post('/applications/{application}/payments', [VisaApplicationController::class, 'recordPayment'])->name('applications.payments');
    Route::get('/applications/{application}/acknowledgement', [VisaApplicationController::class, 'acknowledgement'])->name('applications.acknowledgement');
    Route::get('/applications/{application}/agreement', [VisaApplicationController::class, 'agreement'])->name('applications.agreement');
    // The admin changed the costs after the client signed: the client signed the new agreement.
    Route::post('/applications/{application}/agreement-resigned', [VisaApplicationController::class, 'recordAgreementResigned'])->name('applications.agreement-resigned');
    Route::get('/applications/{application}/consent', [DataPrivacyConsentController::class, 'visa'])->name('applications.consent');

    // Tourist visa extensions: the BI's CGAF and documentary checklist, filled and printed here.
    Route::get('/tourist-visa/clients', [TouristVisaApplicationController::class, 'clients'])->name('tourist-visa.clients');
    Route::get('/tourist-visa/client/{passport}', [TouristVisaApplicationController::class, 'client'])->name('tourist-visa.client');
    Route::delete('/tourist-visa/client/{passport}', [TouristVisaApplicationController::class, 'destroyFolder'])->name('tourist-visa.client.destroy');
    Route::get('/tourist-visa/blank-form', [TouristVisaApplicationController::class, 'blankForm'])->name('tourist-visa.blank-form');
    Route::get('/tourist-visa/blank-checklist', [TouristVisaApplicationController::class, 'blankChecklist'])->name('tourist-visa.blank-checklist');
    Route::get('/tourist-visa/{touristVisa}/photo', [TouristVisaApplicationController::class, 'photo'])->name('tourist-visa.photo');
    Route::get('/tourist-visa/{touristVisa}/documents/{item}', [TouristVisaApplicationController::class, 'document'])
        ->whereIn('item', array_keys(TouristVisaApplication::CHECKLIST + TouristVisaApplication::OVERSTAY_CHECKLIST))
        ->name('tourist-visa.document');
    Route::delete('/tourist-visa/{touristVisa}/payments/{payment}', [TouristVisaApplicationController::class, 'destroyPayment'])->name('tourist-visa.payments.destroy');
    Route::get('/tourist-visa/{touristVisa}/form', [TouristVisaApplicationController::class, 'printForm'])->name('tourist-visa.print-form');
    Route::get('/tourist-visa/{touristVisa}/checklist', [TouristVisaApplicationController::class, 'printChecklist'])->name('tourist-visa.print-checklist');
    Route::resource('tourist-visa', TouristVisaApplicationController::class)
        ->parameters(['tourist-visa' => 'touristVisa'])
        ->except(['show']);

    // Applicants on a file
    Route::post('/applications/{application}/applicants', [VisaApplicationController::class, 'storeApplicant'])->name('applicants.store');
    Route::post('/applications/{application}/applicants/client', [VisaApplicationController::class, 'storeClientApplicant'])->name('applicants.store-client');
    Route::delete('/applications/{application}/applicants/{applicant}', [VisaApplicationController::class, 'destroyApplicant'])->name('applicants.destroy');

    // Each applicant's country worksheet (AMEGA's intake form for the embassy application)
    Route::get('/applications/{application}/applicants/{applicant}/worksheet', [VisaWorksheetController::class, 'edit'])->name('worksheets.edit');
    Route::put('/applications/{application}/applicants/{applicant}/worksheet', [VisaWorksheetController::class, 'update'])->name('worksheets.update');
    Route::get('/applications/{application}/applicants/{applicant}/worksheet/print', [VisaWorksheetController::class, 'print'])->name('worksheets.print');
    Route::get('/worksheets/blank/{worksheet}', [VisaWorksheetController::class, 'blank'])
        ->whereIn('worksheet', array_keys(VisaWorksheets::TITLES))->name('worksheets.blank');

    // Document checklist
    Route::post('/applications/{application}/documents', [VisaApplicationController::class, 'storeDocument'])->name('documents.store');
    // The visa fee AMEGA pays (a flow with VisaFlow 'pays_visa_fee'): asked for, approved by an admin, then recorded.
    Route::post('/applications/{application}/visa-payout', [VisaApplicationController::class, 'requestPayout'])->name('applications.visa-payout.request');
    // Approved: the agent pays the visa fee and records it with the receipt.
    Route::post('/applications/{application}/visa-payout/paid', [VisaApplicationController::class, 'recordPayout'])->middleware('throttle:30,1')->name('applications.visa-payout.record');
    Route::get('/documents/{document}/download', [VisaApplicationController::class, 'downloadDocument'])->name('documents.download');
    Route::delete('/documents/{document}', [VisaApplicationController::class, 'destroyDocument'])->name('documents.destroy');
    // Several at once: the ticked rows of the Document Checklist (a batch picked by mistake).
    Route::delete('/applications/{application}/documents', [VisaApplicationController::class, 'destroyDocuments'])->name('documents.destroy-many');
});

// SRRV Desk (Protected by Auth & SRRV Middleware)
// PRA retiree visa work: renewal application, annual renewal, and re-stamping.
Route::middleware(['auth', 'srrv'])->prefix('srrv')->name('srrv.')->group(function () {
    Route::get('/', [SrrvDashboardController::class, 'index']);
    Route::get('/dashboard', [SrrvDashboardController::class, 'index'])->name('dashboard');

    // Save as Pending: a half-filled form kept to continue later (no file yet, nothing sent for approval).
    Route::match(['post', 'put', 'patch'], '/pending', [DeskDraftController::class, 'store'])->name('pending.store')->defaults('desk', 'srrv');
    Route::get('/pending/{deskDraft}', [DeskDraftController::class, 'continue'])->name('pending.continue')->defaults('desk', 'srrv');
    Route::delete('/pending/{deskDraft}', [DeskDraftController::class, 'destroy'])->name('pending.destroy')->defaults('desk', 'srrv');

    // Retiree files: the renewal application and re-stamping jobs
    Route::resource('applications', SrrvApplicationController::class);
    Route::post('/applications/{application}/advance', [SrrvApplicationController::class, 'advance'])->name('applications.advance');
    Route::post('/applications/{application}/cancel', [SrrvApplicationController::class, 'cancel'])->name('applications.cancel');
    Route::get('/applications/{application}/consent', [DataPrivacyConsentController::class, 'srrvApplication'])->name('applications.consent');
    // Each stage's work is recorded before the file may advance.
    Route::post('/applications/{application}/stage', [SrrvApplicationController::class, 'recordStage'])->name('applications.stage');
    Route::post('/applications/{application}/payments', [SrrvApplicationController::class, 'recordPayment'])->name('applications.payments');
    Route::post('/applications/{application}/send-to-admin', [SrrvApplicationController::class, 'sendToAdmin'])->name('applications.send-to-admin');
    // PRA Submission: the steps after the wizard, to the client's turnover.
    Route::get('/applications/{application}/pra', [SrrvPraController::class, 'show'])->name('applications.pra');
    Route::post('/applications/{application}/pra', [SrrvPraController::class, 'save'])->name('applications.pra.save');
    Route::post('/applications/{application}/pra/start', [SrrvPraController::class, 'start'])->name('applications.pra.start');
    Route::post('/applications/{application}/pra/notify', [SrrvPraController::class, 'notify'])->middleware('throttle:20,1')->name('applications.pra.notify');
    Route::get('/applications/{application}/acknowledgement', [SrrvApplicationController::class, 'acknowledgement'])->name('applications.acknowledgement');
    Route::get('/acknowledgement/blank', [SrrvApplicationController::class, 'blankAcknowledgement'])->name('acknowledgement-blank');
    // A released file's lock: Request edit (anyone), Reopen (an approver).
    Route::post('/applications/{application}/request-edit', [SrrvApplicationController::class, 'requestEdit'])->name('applications.request-edit');
    Route::post('/applications/{application}/reopen', [SrrvApplicationController::class, 'reopen'])->name('applications.reopen');
    Route::post('/applications/{application}/documents', [SrrvApplicationController::class, 'storeDocument'])->name('applications.documents.store');
    Route::get('/documents/{document}/download', [SrrvApplicationController::class, 'downloadDocument'])->name('documents.download');
    Route::delete('/pra-documents/{document}', [SrrvPraController::class, 'destroyDocument'])->name('pra.documents.destroy');

    // The PRA forms, filled from the file, or blank for the counter
    Route::get('/applications/{application}/forms/{form}', [SrrvFormController::class, 'application'])
        ->whereIn('form', SrrvForms::FORMS)->name('applications.forms');
    Route::get('/renewals/{renewal}/request-form', [SrrvFormController::class, 'renewal'])->name('renewals.request-form');
    Route::get('/renewals/{renewal}/acknowledgement', [SrrvRenewalController::class, 'acknowledgement'])->name('renewals.acknowledgement');
    Route::get('/renewals/{renewal}/fingerprint-card', [SrrvRenewalController::class, 'fingerprintCard'])->name('renewals.fingerprint-card');
    // The SRRV Assistance Booking Agreement, from each kind of file.
    Route::get('/applications/{application}/agreement', [SrrvAgreementController::class, 'application'])->name('applications.agreement');
    Route::get('/renewals/{renewal}/agreement', [SrrvAgreementController::class, 'renewal'])->name('renewals.agreement');
    Route::get('/requests/{serviceRequest}/agreement', [SrrvAgreementController::class, 'serviceRequest'])->name('requests.agreement');
    // A service's active files; New goes on to name the folder.
    Route::get('/services/{service}', [SrrvClientLookupController::class, 'list'])->whereIn('service', SrrvClientLookupController::keys())->name('services');
    // Name the folder first: find the retiree, or add them to the client list, then the form opens filled.
    Route::get('/start/{service}', [SrrvClientLookupController::class, 'start'])->whereIn('service', SrrvClientLookupController::keys())->name('start');
    Route::post('/start/{service}', [SrrvClientLookupController::class, 'startNewClient'])->whereIn('service', SrrvClientLookupController::keys())->middleware('throttle:20,1')->name('start.store');
    Route::get('/clients/search', SrrvClientLookupController::class)->middleware('throttle:60,1')->name('clients.search');
    Route::get('/clients/check-duplicate', ClientDuplicateCheckController::class)->middleware('throttle:60,1')->name('clients.check-duplicate');
    Route::get('/forms/blank/{form}', [SrrvFormController::class, 'blank'])->whereIn('form', SrrvForms::FORMS)->name('forms.blank');

    // The annual renewal, due once a year
    Route::resource('renewals', SrrvRenewalController::class);
    Route::post('/renewals/{renewal}/advance', [SrrvRenewalController::class, 'advance'])->name('renewals.advance');
    Route::post('/renewals/{renewal}/collect', [SrrvRenewalController::class, 'collect'])->name('renewals.collect');
    Route::post('/renewals/{renewal}/stage', [SrrvRenewalController::class, 'recordStage'])->name('renewals.stage');
    Route::post('/renewals/{renewal}/status', [SrrvRenewalController::class, 'updateStatus'])->name('renewals.status');
    Route::post('/renewals/{renewal}/card-expiry', [SrrvRenewalController::class, 'saveCardExpiry'])->name('renewals.card-expiry');
    Route::post('/renewals/{renewal}/notify', [SrrvRenewalController::class, 'notify'])->middleware('throttle:20,1')->name('renewals.notify');
    Route::post('/renewals/{renewal}/notes', [SrrvRenewalController::class, 'storeNote'])->name('renewals.notes.store');
    Route::post('/renewals/{renewal}/cancel', [SrrvRenewalController::class, 'cancel'])->name('renewals.cancel');
    Route::get('/renewals/{renewal}/consent', [DataPrivacyConsentController::class, 'srrvRenewal'])->name('renewals.consent');
    Route::get('/renewal-documents/{document}/download', [SrrvRenewalController::class, 'downloadDocument'])->name('renewals.documents.download');
    Route::delete('/renewal-documents/{document}', [SrrvRenewalController::class, 'destroyDocument'])->name('renewals.documents.destroy');

    // Termination of Membership and Conversion into Active Investment (the PRA's service requests)
    Route::resource('requests', SrrvServiceRequestController::class)
        ->parameters(['requests' => 'serviceRequest'])->except(['index']);
    Route::post('/requests/{serviceRequest}/advance', [SrrvServiceRequestController::class, 'advance'])->name('requests.advance');
    Route::post('/requests/{serviceRequest}/cancel', [SrrvServiceRequestController::class, 'cancel'])->name('requests.cancel');
    Route::get('/requests/{serviceRequest}/print', [SrrvServiceRequestController::class, 'print'])->name('requests.print');
    // A re-stamping is filed on the Retiree Request Form, Restamping ticked.
    Route::get('/requests/{serviceRequest}/request-form', [SrrvFormController::class, 'serviceRequest'])->name('requests.request-form');
    Route::get('/request-documents/{document}/download', [SrrvServiceRequestController::class, 'downloadDocument'])->name('requests.documents.download');
    Route::delete('/request-documents/{document}', [SrrvServiceRequestController::class, 'destroyDocument'])->name('requests.documents.destroy');
});

// Admin Management Routes (Protected by Auth & Admin Middleware)
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->middleware('page.access:dashboard');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->middleware('page.access:dashboard')->name('dashboard');
    // Reports & Analytics > Expiring Documents: client visas, passports and ACR I-Cards, with Remind.
    Route::get('/expiring-documents', [AdminExpiringDocumentsController::class, 'index'])->middleware('page.access:dashboard')->name('expiring-documents.index');
    Route::post('/expiring-documents/remind', [AdminExpiringDocumentsController::class, 'remind'])->middleware(['page.access:dashboard', 'throttle:30,1'])->name('expiring-documents.remind');
    // The red badges and the bell: what is new for this staff member, polled by the top bar.
    Route::get('/notifications', fn (Request $request) => response()->json(AdminNotifications::for($request->user())))
        ->middleware('throttle:120,1')->name('notifications');
    // Clicking a notification: marks that item seen, then opens it.
    Route::get('/notifications/open/{type}/{id}', [NotificationController::class, 'open'])
        ->whereIn('type', ['inquiry', 'booking', 'chat'])->whereNumber('id')->name('notifications.open');

    // Live Guest Chat Management
    Route::middleware('page.access:chats')->group(function () {
        Route::get('/chats', [AdminChatController::class, 'index'])->name('chats.index');
        Route::get('/chats/{conversation}', [AdminChatController::class, 'show'])->name('chats.show');
        Route::post('/chats/{conversation}/accept', [AdminChatController::class, 'accept'])->name('chats.accept');
        Route::post('/chats/{conversation}/reply', [AdminChatController::class, 'reply'])->name('chats.reply');
        Route::post('/chats/{conversation}/status', [AdminChatController::class, 'updateStatus'])->name('chats.status');
        Route::post('/chats/{conversation}/read', [AdminChatController::class, 'markRead'])->name('chats.read');
        Route::delete('/chats/{conversation}', [AdminChatController::class, 'destroy'])->name('chats.destroy');
    });

    Route::middleware('page.access:packages')->group(function () {
        // Package Configurator (Ready-Made & Custom)
        Route::get('/packages/configurator', [AdminPackageConfiguratorController::class, 'index'])->name('packages.configurator');
        Route::post('/packages/configurator/custom', [AdminPackageConfiguratorController::class, 'storeCustom'])->name('packages.configurator.custom');
        Route::get('/packages/custom-inquiries/{inquiry}', [AdminPackageConfiguratorController::class, 'showCustom'])->name('packages.custom-inquiries.show');
        Route::patch('/packages/custom-inquiries/{inquiry}/status', [AdminPackageConfiguratorController::class, 'updateCustomStatus'])->name('packages.custom-inquiries.status');
        Route::delete('/packages/custom-inquiries/{inquiry}', [AdminPackageConfiguratorController::class, 'destroyCustom'])->name('packages.custom-inquiries.destroy');

        Route::post('/packages/{package}/toggle-featured', [AdminPackageController::class, 'toggleFeatured'])->name('packages.toggle-featured');
        Route::resource('packages', AdminPackageController::class)->except(['show']);
    });

    Route::middleware('page.access:destinations')->group(function () {
        Route::post('/destinations/{destination}/toggle-featured', [AdminDestinationController::class, 'toggleFeatured'])->name('destinations.toggle-featured');
        Route::resource('destinations', AdminDestinationController::class)->except(['show']);
    });

    Route::middleware('page.access:bookings')->group(function () {
        Route::resource('bookings', AdminBookingController::class)->only(['index', 'update', 'destroy']);
    });

    Route::middleware('page.access:inquiries')->group(function () {
        Route::resource('inquiries', AdminInquiryController::class)->only(['index', 'update', 'destroy']);
    });

    Route::middleware('page.access:services')->group(function () {
        Route::post('/services/{service}/toggle-status', [AdminServiceController::class, 'toggleStatus'])->name('services.toggle-status');
        Route::resource('services', AdminServiceController::class)->except(['show']);
    });

    // Immigration counter — its own portal, gated by the "immigration" page permission
    Route::middleware('immigration')->group(function () {
        Route::get('/immigration', [ImmigrationDashboardController::class, 'index'])->name('immigration.dashboard');

        // Save as Pending: a half-filled form kept to continue later (no file yet, nothing sent for approval).
        Route::match(['post', 'put', 'patch'], '/immigration/pending', [DeskDraftController::class, 'store'])->name('immigration.pending.store')->defaults('desk', 'immigration');
        Route::get('/immigration/pending/{deskDraft}', [DeskDraftController::class, 'continue'])->name('immigration.pending.continue')->defaults('desk', 'immigration');
        Route::delete('/immigration/pending/{deskDraft}', [DeskDraftController::class, 'destroy'])->name('immigration.pending.destroy')->defaults('desk', 'immigration');
        // Quotations: price the services a client asks about, print or email it, then open each service's file from it.
        Route::prefix('immigration/quotations')->name('immigration.quotations.')->group(function () {
            Route::get('/', [ImmigrationQuotationController::class, 'index'])->name('index');
            Route::get('/create', [ImmigrationQuotationController::class, 'create'])->name('create');
            Route::post('/', [ImmigrationQuotationController::class, 'store'])->name('store');
            Route::get('/clients', [ImmigrationQuotationController::class, 'clients'])->middleware('throttle:60,1')->name('clients');
            Route::get('/{quotation}', [ImmigrationQuotationController::class, 'show'])->whereNumber('quotation')->name('show');
            Route::get('/{quotation}/edit', [ImmigrationQuotationController::class, 'edit'])->whereNumber('quotation')->name('edit');
            Route::put('/{quotation}', [ImmigrationQuotationController::class, 'update'])->whereNumber('quotation')->name('update');
            Route::delete('/{quotation}', [ImmigrationQuotationController::class, 'destroy'])->whereNumber('quotation')->name('destroy');
            Route::get('/{quotation}/pdf', [ImmigrationQuotationController::class, 'pdf'])->whereNumber('quotation')->name('pdf');
            Route::post('/{quotation}/email', [ImmigrationQuotationController::class, 'email'])->whereNumber('quotation')->middleware('throttle:20,1')->name('email');
            Route::post('/{quotation}/status', [ImmigrationQuotationController::class, 'status'])->whereNumber('quotation')->name('status');
            Route::post('/{quotation}/items/{item}/start', [ImmigrationQuotationController::class, 'start'])->whereNumber(['quotation', 'item'])->scopeBindings()->name('start');
        });
        Route::get('/immigration/cases', [ImmigrationCaseController::class, 'index'])->name('immigration.cases');
        Route::post('/immigration/cases/{kind}/{id}/status', [ImmigrationCaseController::class, 'updateStatus'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('immigration.cases.status');
        Route::post('/immigration/cases/{kind}/{id}/request-edit', [ImmigrationCaseController::class, 'requestEdit'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('immigration.cases.request-edit');
        Route::post('/immigration/cases/{kind}/{id}/reopen', [ImmigrationCaseController::class, 'reopen'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('immigration.cases.reopen');
        Route::get('/client-sheets/blank', [AdminClientSheetController::class, 'blank'])->name('client-sheets.blank');
        // Acknowledgment of Documents: what the client handed over, for them to sign. No folder yet: a new sheet not saved.
        Route::get('/client-sheets/acknowledgement/{clientSheet?}', [AdminClientSheetController::class, 'printAcknowledgement'])->name('client-sheets.acknowledgement');
        Route::get('/client-sheets/agreement-blank/{service?}', [AdminClientSheetController::class, 'printBlankAgreement'])->name('client-sheets.agreement-blank');
        Route::get('/client-sheets/consent-blank', [DataPrivacyConsentController::class, 'immigrationBlank'])->name('client-sheets.consent-blank');
        // A service picked from the menu starts here: name the folder by finding the client, or adding a new one.
        Route::get('/client-sheets/applications', [AdminClientSheetController::class, 'applications'])->name('client-sheets.applications');
        Route::get('/client-sheets/start', [AdminClientSheetController::class, 'start'])->name('client-sheets.start');
        Route::post('/client-sheets/start', [AdminClientSheetController::class, 'startNewClient'])->name('client-sheets.start.store');
        Route::get('/client-sheets/check-duplicate', ClientDuplicateCheckController::class)->middleware('throttle:60,1')->name('client-sheets.check-duplicate');
        // Type-ahead for the counter search box: sheets plus registered clients without one.
        Route::get('/client-sheets/lookup', [AdminClientSheetController::class, 'lookup'])->name('client-sheets.lookup');
        Route::get('/client-sheets/{clientSheet}/print', [AdminClientSheetController::class, 'print'])->name('client-sheets.print');
        Route::get('/client-sheets/{clientSheet}/agreement', [AdminClientSheetController::class, 'printAgreement'])->name('client-sheets.agreement');
        // The passport pick-up notice: emailed to the client (the text blast is copied from the folder page).
        Route::post('/client-sheets/{clientSheet}/pickup-notice', [AdminClientSheetController::class, 'pickupNotice'])->middleware('throttle:20,1')->name('client-sheets.pickup-notice');
        // The BI's extension of stay forms (CGAF and checklist), filled from the sheet or blank.
        Route::get('/client-sheets/bi-blank/{form}', [AdminClientSheetController::class, 'printBlankBiForm'])->whereIn('form', ['cgaf', 'checklist'])->name('client-sheets.bi-blank');
        Route::get('/client-sheets/{clientSheet}/bi/{form}', [AdminClientSheetController::class, 'printBiForm'])->whereIn('form', ['cgaf', 'checklist'])->name('client-sheets.bi-form');
        // Visa Overstaying: the BI's request for reconsideration, and the files for its requirements
        Route::get('/client-sheets/overstay-blank', [AdminClientSheetController::class, 'printBlankReconsideration'])->name('client-sheets.reconsideration-blank');
        Route::get('/client-sheets/{clientSheet}/reconsideration', [AdminClientSheetController::class, 'printReconsideration'])->name('client-sheets.reconsideration');
        Route::get('/client-sheets/{clientSheet}/overstays/{overstay}/files/{item}', [AdminClientSheetController::class, 'overstayFile'])
            ->whereIn('item', array_keys(ImmigrationOverstay::CHECKLIST))->scopeBindings()->name('client-sheets.overstay-file');
        // Re Stamping / Amendment: the IRD application form, its two checklists, and requirement files
        Route::get('/client-sheets/restamping-blank/{form}', [AdminClientSheetController::class, 'printBlankRestamping'])
            ->whereIn('form', ['form', 'transfer', 'amendment'])->name('client-sheets.restamping-blank');
        Route::get('/client-sheets/{clientSheet}/restamping/form', [AdminClientSheetController::class, 'printRestampingForm'])->name('client-sheets.restamping-form');
        Route::get('/client-sheets/{clientSheet}/restamping/checklist/{kind}', [AdminClientSheetController::class, 'printRestampingChecklist'])
            ->whereIn('kind', ['transfer', 'amendment'])->name('client-sheets.restamping-checklist');
        Route::get('/client-sheets/{clientSheet}/restampings/{restamping}/files/{item}', [AdminClientSheetController::class, 'restampingFile'])
            ->whereIn('item', array_keys(ImmigrationRestamping::allItems()))->scopeBindings()->name('client-sheets.restamping-file');
        // 13(A): probationary, permanent and ACR I-Card renewal forms, checklists, and requirement files
        Route::get('/client-sheets/petition-blank/{type}/{form}', [AdminClientSheetController::class, 'printBlankPetition'])
            ->whereIn('type', ImmigrationPetition::SERVICES)->whereIn('form', ['form', 'checklist', 'acr', 'supplement', 'letter'])->name('client-sheets.petition-blank');
        Route::get('/client-sheets/{clientSheet}/petition/{type}/form', [AdminClientSheetController::class, 'printPetitionForm'])
            ->whereIn('type', ImmigrationPetition::SERVICES)->name('client-sheets.petition-form');
        Route::get('/client-sheets/{clientSheet}/petition/{type}/acr', [AdminClientSheetController::class, 'printPetitionAcr'])
            ->whereIn('type', ['spouse', 'permanent'])->name('client-sheets.petition-acr');
        Route::get('/client-sheets/{clientSheet}/petition/{type}/joint-letter', [AdminClientSheetController::class, 'printPetitionJointLetter'])
            ->whereIn('type', ['spouse', 'permanent'])->name('client-sheets.petition-joint-letter');
        Route::get('/client-sheets/{clientSheet}/petition/dual/supplement', [AdminClientSheetController::class, 'printPetitionSupplement'])->name('client-sheets.petition-supplement');
        Route::get('/client-sheets/{clientSheet}/petition/{type}/checklist', [AdminClientSheetController::class, 'printPetitionChecklist'])
            ->whereIn('type', ImmigrationPetition::SERVICES)->name('client-sheets.petition-checklist');
        Route::get('/client-sheets/{clientSheet}/petitions/{petition}/files/{item}', [AdminClientSheetController::class, 'petitionFile'])
            ->whereIn('item', array_keys(ImmigrationPetition::allItems()))->scopeBindings()->name('client-sheets.petition-file');
        Route::get('/client-sheets/{clientSheet}/documents/{type}', [AdminClientSheetController::class, 'documentFile'])
            ->whereIn('type', array_keys(ImmigrationClientDocument::TYPES))->name('client-sheets.documents.file');
        Route::get('/client-sheets/{clientSheet}/consent', [DataPrivacyConsentController::class, 'immigration'])->name('client-sheets.consent');
        Route::resource('client-sheets', AdminClientSheetController::class)->except(['show']);
        // The BI extension rates: the Visa Extension ledger prices itself from them; changing them takes "Manage prices".
        Route::resource('immigration-pricing', AdminImmigrationPricingController::class)
            ->parameters(['immigration-pricing' => 'immigration_pricing'])
            ->only(['index']);
        Route::middleware('can:prices.manage')->group(function () {
            Route::post('/immigration-pricing/{immigration_pricing}/toggle-status', [AdminImmigrationPricingController::class, 'toggleStatus'])->name('immigration-pricing.toggle-status');
            Route::post('/immigration-pricing/{immigration_pricing}/confirm-review', [AdminImmigrationPricingController::class, 'confirmReview'])->name('immigration-pricing.confirm-review');
            Route::resource('immigration-pricing', AdminImmigrationPricingController::class)
                ->parameters(['immigration-pricing' => 'immigration_pricing'])
                ->except(['show', 'index']);
        });
    });

    Route::middleware('page.access:testimonials')->group(function () {
        Route::resource('testimonials', AdminTestimonialController::class)->only(['index', 'store', 'destroy']);
    });
    Route::middleware('page.access:faqs')->group(function () {
        Route::resource('faqs', AdminFaqController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::middleware('page.access:users')->group(function () {
        // Before the resource, so 'check-duplicate' is not read as a user id.
        Route::get('/users/check-duplicate', ClientDuplicateCheckController::class)->middleware('throttle:60,1')->name('users.check-duplicate');
        Route::resource('users', AdminUserController::class);

        // Companies and the clients under them.
        // Before the resource, so 'leader-search' is not read as a company id.
        Route::get('/corporates/leader-search', [AdminCorporateAccountController::class, 'leaderSearch'])->middleware('throttle:60,1')->name('corporates.leader-search');
        Route::post('/corporates/{corporate}/members', [AdminCorporateAccountController::class, 'assignMember'])->name('corporates.members.store');
        Route::delete('/corporates/{corporate}/members/{user}', [AdminCorporateAccountController::class, 'removeMember'])->name('corporates.members.destroy');
        Route::resource('corporates', AdminCorporateAccountController::class);
    });

    // Ticket bookings submitted by agents, checked before the cashier takes payment.
    Route::middleware('can:ticketing.approve')->prefix('ticket-approvals')->name('ticket-approvals.')->group(function () {
        Route::get('/', [AdminTicketApprovalController::class, 'index'])->name('index');
        Route::get('/{ticket}', [AdminTicketApprovalController::class, 'show'])->name('show');
        Route::post('/{ticket}/approve', [AdminTicketApprovalController::class, 'approve'])->name('approve');
        Route::post('/{ticket}/reject', [AdminTicketApprovalController::class, 'reject'])->name('reject');
    });

    // What agents save at the immigration counter, checked by an admin before it is printed or filed.
    Route::middleware('can:immigration.approve')->prefix('immigration-approvals')->name('immigration-approvals.')->group(function () {
        Route::get('/', [ImmigrationApprovalController::class, 'index'])->name('index');
        Route::post('/{kind}/{id}/approve', [ImmigrationApprovalController::class, 'approve'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('approve');
        Route::post('/{kind}/{id}/reject', [ImmigrationApprovalController::class, 'reject'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('reject');
        // A released file the agent asked to unlock: approve (the file opens again) or decline with a note.
        Route::post('/{kind}/{id}/edit-approve', [ImmigrationApprovalController::class, 'editApprove'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-approve');
        Route::post('/{kind}/{id}/edit-decline', [ImmigrationApprovalController::class, 'editDecline'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-decline');
    });

    // What staff save at the visa counter, checked by an admin before the file moves on, is paid, printed or sent.
    Route::middleware('can:visa_assistance.approve')->prefix('visa-approvals')->name('visa-approvals.')->group(function () {
        Route::get('/', [VisaApprovalController::class, 'index'])->name('index');
        Route::post('/{kind}/{id}/approve', [VisaApprovalController::class, 'approve'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('approve');
        Route::post('/{kind}/{id}/reject', [VisaApprovalController::class, 'reject'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('reject');
        // A released file the agent asked to unlock: approve (the file opens again) or decline with a note.
        Route::post('/{kind}/{id}/edit-approve', [VisaApprovalController::class, 'editApprove'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-approve');
        Route::post('/{kind}/{id}/edit-decline', [VisaApprovalController::class, 'editDecline'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-decline');
    });

    // What staff save at the SRRV desk, checked by an admin before the file moves on, is paid, printed or sent.
    Route::middleware('can:srrv.approve')->prefix('srrv-approvals')->name('srrv-approvals.')->group(function () {
        Route::get('/', [SrrvApprovalController::class, 'index'])->name('index');
        Route::post('/{kind}/{id}/approve', [SrrvApprovalController::class, 'approve'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('approve');
        Route::post('/{kind}/{id}/reject', [SrrvApprovalController::class, 'reject'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('reject');
        // A file the agent asked to unlock: approve (the file opens again) or decline with a note.
        Route::post('/{kind}/{id}/edit-approve', [SrrvApprovalController::class, 'editApprove'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-approve');
        Route::post('/{kind}/{id}/edit-decline', [SrrvApprovalController::class, 'editDecline'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('edit-decline');
    });

    // Local tour bookings, checked by an approver before the supplier is booked, payment is taken or a voucher is released.
    Route::middleware('can:local_tours.approve')->prefix('local-tour-approvals')->name('local-tour-approvals.')->group(function () {
        Route::get('/', [LocalTourApprovalController::class, 'index'])->name('index');
        Route::post('/{kind}/{id}/approve', [LocalTourApprovalController::class, 'approve'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('approve');
        Route::post('/{kind}/{id}/reject', [LocalTourApprovalController::class, 'reject'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('reject');
    });

    // The staff list and each staff member's activity, read-only, for whoever is given the Staff Directory.
    Route::middleware('page.access:staff')->group(function () {
        Route::get('/agents', [AdminAgentController::class, 'index'])->name('agents.index');
        Route::get('/agents/{agent}', [AdminAgentController::class, 'show'])->whereNumber('agent')->name('agents.show');
    });

    Route::middleware('admin.only')->group(function () {
        // A company's credit account (accounts receivable): terms, limit and late interest.
        Route::post('/corporates/{corporate}/credit', [AdminCorporateAccountController::class, 'credit'])->name('corporates.credit');
        Route::resource('agents', AdminAgentController::class)->except(['index', 'show']);
        // Users > Roles & Permissions: the named sets of permissions staff are given.
        Route::resource('roles', AdminStaffRoleController::class)->except(['show']);
        // The travel insurance plans offered in the ticket wizard. Switched off, never deleted.
        Route::resource('insurance-plans', AdminInsurancePlanController::class)->only(['index', 'store', 'update']);
        // Hand a desk file to another staff member (desk files are private to their owner).
        Route::post('/files/{type}/{id}/owner', [FileOwnerController::class, 'update'])->whereNumber('id')->name('files.owner');
        Route::get('/activity-logs', [AdminActivityLogController::class, 'index'])->name('activity-logs.index');
        // Agents' commissions. Admins only: the approved transactions to add one to, and what each agent earned, totalled.
        Route::get('/commissions', [AdminCommissionController::class, 'index'])->name('commissions.index');
        Route::get('/commissions/transactions', [AdminCommissionController::class, 'transactions'])->name('commissions.transactions');
        Route::post('/commissions/{desk}/{kind}/{id}', [AdminCommissionController::class, 'store'])->whereNumber('id')->name('commissions.store');
        Route::get('/activity-logs/stream', [AdminActivityLogController::class, 'stream'])->name('activity-logs.stream');
        // The wording of the messages sent to clients (flight reminder, passport pick-up notice).
        Route::get('/message-templates', [MessageTemplateController::class, 'index'])->name('message-templates.index');
        Route::get('/message-templates/{key}/edit', [MessageTemplateController::class, 'edit'])->whereIn('key', array_keys(MessageTemplates::TEMPLATES))->name('message-templates.edit');
        Route::put('/message-templates/{key}', [MessageTemplateController::class, 'update'])->whereIn('key', array_keys(MessageTemplates::TEMPLATES))->name('message-templates.update');
        Route::delete('/message-templates/{key}', [MessageTemplateController::class, 'reset'])->whereIn('key', array_keys(MessageTemplates::TEMPLATES))->name('message-templates.reset');
    });
});

Route::get('/photo-credits', function () {
    return view('pages.photo-credits', ['photos' => PhotoCredits::deck()]);
})->name('photo-credits');

// Local Tours desk: a booking per client and tour, worked through the booking procedure's steps
// (supplier availability, quotation and agreement, guest details, supplier booking, voucher, driver).
Route::middleware(['auth', 'local_tours'])->prefix('local-tours')->name('local-tours.')->group(function () {
    Route::get('/', [LocalTourBookingController::class, 'index'])->name('dashboard');
    // The procedure: every tour's supplier and steps, the drivers and the reminders.
    Route::get('/procedures', [LocalTourBookingController::class, 'procedures'])->name('procedures');
    Route::get('/bookings/create', [LocalTourBookingController::class, 'create'])->name('bookings.create');
    Route::post('/bookings', [LocalTourBookingController::class, 'store'])->middleware('throttle:30,1')->name('bookings.store');
    Route::get('/bookings/{booking}', [LocalTourBookingController::class, 'show'])->name('bookings.show');
    Route::get('/bookings/{booking}/edit', [LocalTourBookingController::class, 'edit'])->name('bookings.edit');
    Route::put('/bookings/{booking}', [LocalTourBookingController::class, 'update'])->name('bookings.update');
    // A step's work is saved, then the booking moves on once everything the step needs is done.
    Route::post('/bookings/{booking}/stage', [LocalTourBookingController::class, 'recordStage'])->name('bookings.stage');
    Route::post('/bookings/{booking}/advance', [LocalTourBookingController::class, 'advance'])->name('bookings.advance');
    Route::post('/bookings/{booking}/cancel', [LocalTourBookingController::class, 'cancel'])->name('bookings.cancel');
    Route::delete('/bookings/{booking}', [LocalTourBookingController::class, 'destroy'])->name('bookings.destroy');
    // The quotation and the booking agreement for the client to sign, once there is a travel date and an amount quoted.
    Route::get('/bookings/{booking}/quotation', [LocalTourBookingController::class, 'quotation'])->name('bookings.quotation');
    Route::get('/bookings/{booking}/agreement', [LocalTourBookingController::class, 'agreement'])->name('bookings.agreement');
    // The AMEGA voucher: only once the booking is approved and paid in full.
    Route::get('/bookings/{booking}/voucher', [LocalTourBookingController::class, 'voucher'])->name('bookings.voucher');
    // Guest IDs, the supplier's confirmation and proof of payment, on the private disk.
    Route::post('/bookings/{booking}/documents', [LocalTourBookingController::class, 'storeDocument'])->middleware('throttle:30,1')->name('documents.store');
    Route::get('/documents/{document}/download', [LocalTourBookingController::class, 'downloadDocument'])->name('documents.download');
    Route::delete('/documents/{document}', [LocalTourBookingController::class, 'destroyDocument'])->name('documents.destroy');
});

// Cruise Services desk: a booking per client, worked step by step (Save, or Continue once the step is complete).
// Its own path: /cruises is the public cruise packages page.
Route::middleware(['auth', 'cruise_services'])->prefix('cruise-services')->name('cruise-services.')->group(function () {
    Route::get('/', [CruiseBookingController::class, 'index'])->name('dashboard');
    Route::get('/bookings/create', [CruiseBookingController::class, 'create'])->name('bookings.create');
    // Client name: the registered client accounts matching what is typed.
    Route::get('/clients/search', [CruiseBookingController::class, 'clients'])->middleware('throttle:60,1')->name('clients.search');
    Route::post('/bookings', [CruiseBookingController::class, 'store'])->middleware('throttle:30,1')->name('bookings.store');
    Route::get('/bookings/{booking}', [CruiseBookingController::class, 'show'])->name('bookings.show');
    Route::put('/bookings/{booking}', [CruiseBookingController::class, 'update'])->name('bookings.update');
    // Step 2: the quotation (Save, or Save and print), its print page, and the list of quotations.
    Route::put('/bookings/{booking}/quotation', [CruiseBookingController::class, 'updateQuotation'])->name('bookings.quotation.update');
    Route::get('/bookings/{booking}/quotation', [CruiseBookingController::class, 'quotation'])->name('bookings.quotation');
    Route::get('/quotations', [CruiseBookingController::class, 'quotations'])->name('quotations');
});

// Cashier portal: payment on every ticket booking an admin approved.
Route::middleware(['auth', 'cashier'])->prefix('cashier')->name('cashier.')->group(function () {
    Route::get('/', [CashierController::class, 'index'])->name('dashboard');
    Route::get('/paid', [CashierController::class, 'paid'])->name('paid');
    // A client's whole payment history across ticketing, visa assistance and PRA-SRRV.
    Route::get('/accounts', [CashierController::class, 'accounts'])->name('accounts');
    // Immigration files the admin approved: the cashier takes their payments. A Visa Extension's first payment
    // renews the visa; a case (13A, ECC, overstay...) goes to the BI only after its first payment.
    Route::get('/immigration', [CashierController::class, 'immigration'])->name('immigration');
    Route::get('/immigration/cases/{kind}/{id}', [CashierController::class, 'immigrationCaseShow'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('immigration.cases.show');
    Route::post('/immigration/cases/{kind}/{id}', [CashierController::class, 'immigrationCaseStore'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->middleware('throttle:30,1')->name('immigration.cases.store');
    Route::get('/immigration/{extension}', [CashierController::class, 'immigrationShow'])->whereNumber('extension')->name('immigration.show');
    Route::post('/immigration/{extension}', [CashierController::class, 'immigrationStore'])->whereNumber('extension')->middleware('throttle:30,1')->name('immigration.store');
    // The client's Statement of Account for a Visa Extension row or a case, printable at any time.
    Route::get('/immigration/{extension}/soa', [CashierController::class, 'immigrationSoa'])->whereNumber('extension')->name('immigration.soa');
    Route::get('/immigration/cases/{kind}/{id}/soa', [CashierController::class, 'immigrationCaseSoa'])->where(['kind' => '[a-z]+', 'id' => '[0-9]+'])->name('immigration.cases.soa');
    Route::get('/notifications', fn () => response()->json(TicketNotifications::forCashier()))
        ->middleware('throttle:120,1')->name('notifications');
    // Visa Assistance files the admin approved: the cashier takes their payments.
    Route::get('/visa', [CashierController::class, 'visa'])->name('visa.index');
    Route::get('/visa/{file}', [CashierController::class, 'visaShow'])->whereNumber('file')->name('visa.show');
    Route::post('/visa/{file}', [CashierController::class, 'visaStore'])->whereNumber('file')->middleware('throttle:30,1')->name('visa.store');
    // The visa fee AMEGA pays out (the UAE), once an admin approved it: the cashier pays it and files the receipt.
    Route::get('/visa/{file}/soa', [CashierController::class, 'visaSoa'])->whereNumber('file')->name('visa.soa');
    // New SRRV applications the admin approved: the cashier takes their payments.
    Route::get('/srrv', [CashierController::class, 'srrv'])->name('srrv.index');
    Route::get('/srrv/{file}', [CashierController::class, 'srrvShow'])->whereNumber('file')->name('srrv.show');
    Route::post('/srrv/{file}', [CashierController::class, 'srrvStore'])->whereNumber('file')->middleware('throttle:30,1')->name('srrv.store');
    // SRRV ID renewals the admin approved: the PRA fee and the service fee, less its discount.
    Route::get('/srrv/renewals/{renewal}', [CashierController::class, 'srrvRenewalShow'])->whereNumber('renewal')->name('srrv.renewals.show');
    Route::get('/srrv/renewals/{renewal}/soa', [CashierController::class, 'srrvRenewalSoa'])->whereNumber('renewal')->name('srrv.renewals.soa');
    Route::get('/srrv/{file}/soa', [CashierController::class, 'srrvSoa'])->whereNumber('file')->name('srrv.soa');
    Route::post('/srrv/renewals/{renewal}', [CashierController::class, 'srrvRenewalStore'])->whereNumber('renewal')->middleware('throttle:30,1')->name('srrv.renewals.store');
    // SRRV terminations, re-stampings and conversions the admin approved: their fees in US dollars and pesos.
    Route::get('/srrv/requests/{serviceRequest}', [CashierController::class, 'srrvRequestShow'])->whereNumber('serviceRequest')->name('srrv.requests.show');
    Route::get('/srrv/requests/{serviceRequest}/soa', [CashierController::class, 'srrvRequestSoa'])->whereNumber('serviceRequest')->name('srrv.requests.soa');
    Route::post('/srrv/requests/{serviceRequest}', [CashierController::class, 'srrvRequestStore'])->whereNumber('serviceRequest')->middleware('throttle:30,1')->name('srrv.requests.store');
    // Local tour bookings an approver approved: the cashier takes their payments.
    Route::get('/local-tours', [CashierController::class, 'localTours'])->name('local-tours.index');
    Route::get('/local-tours/{file}', [CashierController::class, 'localTourShow'])->whereNumber('file')->name('local-tours.show');
    Route::post('/local-tours/{file}', [CashierController::class, 'localTourStore'])->whereNumber('file')->middleware('throttle:30,1')->name('local-tours.store');
    Route::get('/local-tours/{file}/soa', [CashierController::class, 'localTourSoa'])->whereNumber('file')->name('local-tours.soa');
    // Corporate accounts receivable: tickets charged to a company's account, its payments and statements.
    Route::get('/receivables', [CorporateReceivableController::class, 'index'])->name('receivables.index');
    Route::get('/receivables/{corporate}', [CorporateReceivableController::class, 'show'])->whereNumber('corporate')->name('receivables.show');
    Route::post('/receivables/{corporate}', [CorporateReceivableController::class, 'store'])->whereNumber('corporate')->middleware('throttle:30,1')->name('receivables.store');
    Route::get('/receivables/{corporate}/history', [CorporateReceivableController::class, 'history'])->whereNumber('corporate')->name('receivables.history');
    Route::get('/receivables/{corporate}/statement', [CorporateReceivableController::class, 'statement'])->whereNumber('corporate')->name('receivables.statement');
    Route::post('/payments/{ticket}/charge', [CorporateReceivableController::class, 'charge'])->middleware('throttle:30,1')->name('payments.charge');
    Route::get('/payments/{ticket}', [CashierController::class, 'show'])->name('payments.show');
    Route::post('/payments/{ticket}', [CashierController::class, 'store'])->middleware('throttle:30,1')->name('payments.store');
    // Payment terms (how many payments, how many days apart) and the client's Statement of Account.
    Route::post('/payments/{ticket}/terms', [CashierController::class, 'setTerms'])->middleware('throttle:30,1')->name('payments.terms');
    Route::post('/payments/{ticket}/terms/clear', [CashierController::class, 'clearTerms'])->middleware('throttle:30,1')->name('payments.terms.clear');
    // The payment type (full, downpayment or terms) on any other desk's file: visa, local-tour, srrv, srrv-renewal, srrv-request, extension, or case (with its kind).
    Route::post('/payment-plan/{desk}/{id}/{kind?}', [CashierController::class, 'setPaymentPlan'])->whereNumber('id')->middleware('throttle:30,1')->name('payment-plan');
    Route::get('/payments/{ticket}/soa', [CashierController::class, 'soa'])->name('payments.soa');
    Route::get('/payments/{ticket}/receipts/{payment}', [CashierController::class, 'receipt'])->name('payments.receipt');
    // The actual receipt (a scan or photo): attached when the payment is recorded, or afterwards.
    Route::get('/payments/{ticket}/receipts/{payment}/file', [CashierController::class, 'receiptFile'])->name('payments.receipt-file');
    Route::post('/payments/{ticket}/receipts/{payment}/file', [CashierController::class, 'attachReceipt'])->middleware('throttle:30,1')->name('payments.receipt-file.store');
});
