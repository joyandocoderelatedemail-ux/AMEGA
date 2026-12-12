@extends('layouts.visa-assistance')

@section('title', 'New '.$serviceLabel.' File - AMEGA')

{{--
    A new Non-Immigrant (visit visa) file, step by step like the Immigration counter's forms: Step 0 Overview,
    1 Client, 2 Country & Visa Type, 3 Fees & Payment, 4 Draft Form (the destination's application form, filled in
    before the file can be sent), 5 Review & Send to Admin. Everything posts to visa.applications.store, which
    validates it again; a failed save opens on the step holding the first problem. The draft form is saved onto
    the client as the first applicant, so it already exists once the admin sees the file.
    Expects $countryRates, $picked (?array, a client from the lookup), $prefillCountry, $rushFee.
--}}
@php
    $isAdmin = auth()->user()->isAdmin();
    // The pages of the wizard: page 0 is Step 0 (the inquiry); pages 1-5 are the parts of Step 1, the draft form,
    // which ends with Send to Admin. The process itself, Step 0 to Step 6, is drawn once by visit-visa._stepper.
    // Someone who is the desk's only approver has their own files approved on the spot, so nothing goes to an admin:
    // the last step then only reviews and opens the file, and must not say it sends it.
    $sendsToAdmin = ! \App\Support\Approvals::selfApproves(auth()->user(), 'visa_assistance');
    $lastTitle = $sendsToAdmin ? 'Review & Send to Admin' : 'Review';
    $steps = [0 => 'Inquiry & Initial Assessment', 1 => 'Client', 2 => 'Country & Visa Type', 3 => 'Fees', 4 => 'Draft Form', 5 => $lastTitle];
    // Every form a destination can resolve to (the country's own, plus Australia's business variant), for the
    // Draft Form step: only the one matching what was chosen in Country & Visa Type is ever shown.
    $worksheetKeys = array_values(array_unique([...array_values(\App\Support\VisaWorksheets::COUNTRIES), 'australia_business']));

    $intake = \App\Support\VisaChecklist::forIntake();
    $playbooks = collect(config('visa_playbooks'));
    $state = [
        'countryRates' => $countryRates->map(fn ($rate) => [
            'country' => $rate->country, 'service_fee' => (float) $rate->service_fee, 'visa_fee' => (float) $rate->visa_fee,
            'inclusions' => $rate->inclusions, 'notes' => $rate->condition_notes, 'processing_time' => $rate->processing_time,
        ])->values(),
        'variants' => $intake['variants'],
        // Destinations priced by visa duration (config/visa_flows.php): their durations, and each one's own price.
        'durations' => collect(config('visa_flows'))->map(fn ($flow) => $flow['durations'] ?? [])->filter()->all(),
        'durationRates' => collect(config('visa_flows'))->filter(fn ($flow) => ! empty($flow['durations']))->map(fn ($flow, $country) => collect($flow['durations'])
            ->map(fn ($label, $days) => ($row = \App\Models\VisaPricingTier::forDuration($country, (int) $days)) ? ['service_fee' => (float) $row->service_fee, 'visa_fee' => (float) $row->visa_fee] : null)
            ->filter()->all())->all(),
        'duration' => (string) old('visa_duration_days', ''),
        // Destinations whose visa is applied for by entries (China: single, double, multiple), and the answer.
        'entries' => collect(config('visa_flows'))->map(fn ($flow) => $flow['entries'] ?? [])->filter()->all(),
        'entryType' => (string) old('entry_type', ''),
        'applicationKind' => (string) old('application_kind', ''),
        // Destinations that ask who pays the visa fee (Japan, Korea, China, the UAE), with the usual answer, and the answer.
        'payerDefaults' => collect(config('visa_flows'))->map(fn ($flow) => $flow['visa_payer'] ?? null)->filter()->all(),
        'visaPayer' => (string) old('visa_payer', ''),
        // Destinations whose flow records whether the client has an inviter (config/visa_flows.php), and the answer: '1', '0' or ''.
        'inviterCountries' => collect(config('visa_flows'))->filter(fn ($flow) => ! empty($flow['asks_inviter']))->keys()->values(),
        'hasInviter' => (string) old('has_inviter', ''),
        'checklistPreview' => $intake['preview'],
        // The online form a visa type is applied on (the US DS-160), with its official link.
        'applicationForms' => $intake['forms'],
        'assessments' => $playbooks->map(fn ($playbook) => array_values($playbook['tasks']['pending'] ?? []))->all(),
        'embassyFees' => $playbooks->map(fn ($playbook) => $playbook['fees'] ?? [])->all(),
        'lookupUrl' => route('visa.lookup', $serviceType === 'visit_visa' ? [] : ['service' => $serviceType]),
        'countryWorksheet' => \App\Support\VisaWorksheets::COUNTRIES,
        'rushFee' => (float) $rushFee,
        'name' => old('client_name', $picked['name'] ?? ''),
        'email' => old('client_email', $picked['email'] ?? ''),
        'phone' => old('client_phone', $picked['phone'] ?? ''),
        'pickedId' => $picked['id'] ?? null,
        'destination' => old('destination_country', $prefillCountry),
        // Embassy appearance and biometrics: each country's usual answer, and this client's answers ('1' / '0').
        'appearanceDefaults' => $countryRates->pluck('country')->mapWithKeys(fn ($country) => [$country => \App\Models\VisaApplication::appearanceDefaultFor($country)])->all(),
        'appearance' => old('requires_appearance', \App\Models\VisaApplication::appearanceDefaultFor(old('destination_country', $prefillCountry)) ? '1' : '0'),
        'biometricsDefaults' => $countryRates->pluck('country')->mapWithKeys(fn ($country) => [$country => \App\Models\VisaApplication::biometricsDefaultFor($country)])->all(),
        'biometrics' => old('requires_biometrics', \App\Models\VisaApplication::biometricsDefaultFor(old('destination_country', $prefillCountry)) ? '1' : '0'),
        'checklistKey' => old('checklist_key', ''),
        'purpose' => old('purpose', ''),
        'pax' => (int) old('pax', 1),
        'rush' => old('processing_speed') === 'rush',
        'serviceFee' => old('service_fee') !== null ? (float) old('service_fee') : null,
        'visaFee' => old('visa_fee') !== null ? (float) old('visa_fee') : null,
    ];

    // After a failed save, open the step holding the first problem.
    $firstError = collect($errors->keys())->first();
    $startStep = match (true) {
        $firstError === null => 0,
        str_starts_with($firstError, 'client_') => 1,
        in_array($firstError, ['destination_country', 'checklist_key', 'purpose', 'visa_duration_days', 'entry_type', 'application_kind', 'visa_payer', 'has_inviter'], true) => 1,
        $firstError === 'processing_speed' => 3,
        str_starts_with($firstError, 'form_') => 4,
        default => 3,
    };

    $label = 'block text-[10px] font-bold uppercase tracking-wider text-dark/50 mb-1';
    $field = 'w-full h-11 px-3.5 rounded-xl bg-white border border-gray-200 text-dark text-sm placeholder:text-dark/40 focus:outline-none focus:ring-2 focus:ring-primary';
@endphp

@section('content')
<div class="max-w-5xl mx-auto">
    <form method="POST" action="{{ route('visa.applications.store') }}" novalidate
          x-data="visaWizard({{ Js::from($state) }}, {{ $startStep }}, {{ Js::from(array_values($steps)) }})"
          x-init="$watch('step', () => { window.scrollTo({ top: 0, behavior: 'instant' }); $nextTick(() => window.lucide && lucide.createIcons()); })"
          @submit="if (sending) { $event.preventDefault(); return; } sending = true"
          class="space-y-6">
        @csrf
        {{-- One file per submission: a second press while the first is still saving is refused (VisaApplicationController::store). --}}
        <input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
        @include('visa-assistance.visit-visa._copied-from')
        <input type="hidden" name="service_type" value="{{ $serviceType }}">

        <!-- The process, Step 0 to Step 6, drawn once (the same list as on the file): the wizard is Steps 0 and 1 -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card space-y-5">
            @include('visa-assistance.visit-visa._stepper', [
                'current' => $startStep === 0 ? 0 : 1,
                'alpine' => '(step === 0 ? 0 : 1)',
                'pill' => $serviceLabel.' · '.($picked['name'] ?? 'New client'),
                'pillAlpine' => "'".$serviceLabel." · ' + (name.trim() || 'New client')",
            ])

            {{-- Step 1, the draft form, in parts: where the agent is in it --}}
            <div x-show="step > 0" @if ($startStep === 0) style="display: none" @endif class="flex flex-wrap items-center gap-2 pt-4 border-t border-gray-100">
                <span class="text-[10px] font-bold uppercase tracking-wider text-dark/50 mr-1">Draft form</span>
                {{-- Step 2 (Country & Visa Type) is answered on the Client step, so it has no pill --}}
                @foreach (collect($steps)->except([0, 2])->all() as $number => $title)
                    <button type="button" @click="go({{ $number }})"
                            class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full text-xs font-bold transition-colors"
                            :class="step === {{ $number }} ? 'bg-primary text-white' : (step > {{ $number }} ? 'bg-primary/10 text-primary' : 'bg-gray-100 text-dark/50')">
                        <span>{{ $loop->iteration }}</span><span class="hidden sm:inline">{{ $title }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        @if ($errors->any())
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4" role="alert">
                <p class="text-xs font-bold text-rose-800 mb-1">Please correct the following:</p>
                <ul class="list-disc list-inside text-[11px] text-rose-700 space-y-0.5">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <!-- The current step's fields -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card space-y-6">

        {{-- Step 0: Overview --}}
        <section x-show="step === 0" @if ($startStep !== 0) style="display: none" @endif class="space-y-5" aria-labelledby="step-overview">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-overview" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Inquiry &amp; Initial Assessment</h3>
            </div>
            <div class="space-y-6">
                <div>
                    <h4 class="text-sm font-bold text-dark">Who can apply?</h4>
                    <p class="mt-2 text-sm text-dark/70 leading-relaxed">Anyone travelling to another country for a short stay: tourism, a business trip, or visiting family or friends. The destination sets the requirements, the fees and the processing time.</p>
                </div>
                {{-- Japan and Korea go through a partner accredited agency (config/visa_liaison.php). --}}
                <div class="rounded-2xl bg-primary/5 border border-primary/20 p-4" data-liaison-process>
                    <h4 class="text-sm font-bold text-dark">Japan and Korea: filed through a liaison agency</h4>
                    <p class="mt-1 text-xs text-dark/70 leading-relaxed">AMEGA does not file these at the visa centre itself. We assess the client and collect the documents; then:</p>
                    <ol class="mt-2 space-y-1 text-xs text-dark/75 list-decimal list-inside">
                        <li>We hand the complete documents to our partner accredited agency, with the visa fee when the third party pays it, and keep its receipt.</li>
                        <li>The agency files at the visa centre ({{ collect(config('visa_liaison', []))->pluck('filed_at')->implode('; ') }}).</li>
                        <li>The agency returns the passport with the result; we check it and release it to the client.</li>
                    </ol>
                </div>
                <div>
                    <h4 class="text-sm font-bold text-dark">How to apply?</h4>
                    <ol class="mt-2 space-y-3">
                        @foreach (\App\Models\VisaApplication::VISIT_VISA_STEPS as $number => $stepTitle)
                            <li class="flex items-start gap-3 text-sm text-dark/80 leading-relaxed">
                                <span class="w-6 h-6 rounded-full bg-primary/10 text-primary font-heading font-extrabold text-xs flex items-center justify-center shrink-0">{{ $number }}</span>
                                <span class="pt-0.5"><strong class="text-dark">{{ $stepTitle }}</strong>: {{ [
                                    0 => 'we note the inquiry, check what the embassy needs, and hand over the blank forms.',
                                    1 => 'we fill in the draft form with the amount to pay and send it to the admin, who approves it or returns it; once approved it goes to the cashier.',
                                    2 => 'the booking agreement prints once the admin approves; the client signs it and pays the down payment at the cashier.',
                                    3 => 'the client brings the documents on the checklist, and signs the Acknowledgement of the forms received.',
                                    4 => 'we enter the details of the client on the official website.',
                                    5 => 'the full payment is submitted, with the appointment schedule and the biometrics date.',
                                    6 => 'the result comes in; the client is emailed when it is ready for release.',
                                ][$number] }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <div>
                    <h4 class="text-sm font-bold text-dark">What to bring?</h4>
                    <p class="mt-2 text-sm text-dark/70 leading-relaxed">Choose the country and the visa type to tell the client the requirements right away, or print them to hand over. What you pick here carries on to Step 2.</p>
                </div>

                {{-- The requirements, for the client at the counter: only the countries with a checklist are listed. --}}
                <div class="rounded-2xl border border-gray-200 p-4 sm:p-5 space-y-4" data-step0-requirements>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="req_country" class="{{ $label }}">Country</label>
                            <select id="req_country" x-model="choice" @change="countryChanged()" class="{{ $field }}">
                                <option value="">Select a country</option>
                                {{-- Offered destinations only, in the Country list's order. --}}
                                @foreach ($countryRates->pluck('country')->filter(fn ($name) => isset($intake['variants'][$name])) as $checklistCountry)
                                    <option value="{{ $checklistCountry }}">{{ $checklistCountry }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="req_type" class="{{ $label }}">Visa type</label>
                            <select id="req_type" x-model="checklistKey" :disabled="! typeOptions.length" class="{{ $field }}">
                                <option value="">Select the visa type</option>
                                <template x-for="option in typeOptions" :key="option.key">
                                    <option :value="option.key" x-text="option.label" :selected="option.key === checklistKey"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <p x-show="! typeOptions.length" class="text-xs text-dark/50">Choose a country to see its requirements. Countries without a checklist yet are not listed here.</p>

                    {{-- The key facts for the country --}}
                    <div x-show="typeOptions.length" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-xl bg-gray-50 border border-gray-100 px-3 py-2.5">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Our price</p>
                            <p class="text-sm font-bold text-dark" x-text="rate ? 'PHP ' + money(rate.service_fee + rate.visa_fee) + ' per person' : 'Not on the price list yet'"></p>
                        </div>
                    </div>

                    {{-- This client's answers, pre-filled from the country: the Submission step asks only for the dates answered Yes. --}}
                    <div x-show="destinationValue" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3" data-appearance-questions
                         x-init="$watch('destinationValue', value => { appearance = (appearanceDefaults[value] ?? true) ? '1' : '0'; biometrics = (biometricsDefaults[value] ?? true) ? '1' : '0' })">
                        @foreach (['appearance' => ['requires_appearance', 'Embassy appearance / interview?', 'The client goes to the embassy or visa centre in person.'], 'biometrics' => ['requires_biometrics', 'Biometrics?', 'Fingerprints and photo taken at the visa centre.']] as $model => [$name, $question, $hint])
                            <fieldset class="rounded-xl border border-gray-200 px-3 py-2.5">
                                <legend class="px-1 text-[10px] font-bold uppercase tracking-wider text-dark/50">{{ $question }}</legend>
                                <div class="flex gap-4 mt-1">
                                    @foreach (['1' => 'Yes', '0' => 'No'] as $value => $text)
                                        <label class="inline-flex items-center gap-1.5 text-sm font-semibold text-dark cursor-pointer">
                                            <input type="radio" name="{{ $name }}" value="{{ $value }}" x-model="{{ $model }}" class="w-4 h-4 text-primary border-gray-300 focus:ring-primary"> {{ $text }}
                                        </label>
                                    @endforeach
                                </div>
                                <p class="mt-1 text-[11px] text-dark/50">{{ $hint }}</p>
                            </fieldset>
                        @endforeach
                    </div>
                    <template x-for="fee in (embassyFees[destinationValue] || [])" :key="fee"><p class="text-xs text-dark/60" x-text="fee"></p></template>

                    {{-- The checklist for the visa type --}}
                    <div x-show="checklistKey" x-cloak class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Documents the client needs</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <a :href="{{ Js::from(route('visa.checklists.blank', '__KEY__')) }}.replace('__KEY__', checklistKey)" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 text-[11px] font-bold text-primary hover:underline"><i data-lucide="printer" class="w-3.5 h-3.5"></i> Print checklist</a>
                            </div>
                        </div>
                        <ul class="space-y-1.5 text-sm text-dark/80">
                            <template x-for="row in (checklistPreview[checklistKey] || [])" :key="row.label">
                                <li class="flex items-start gap-2" :class="row.indent ? 'pl-6 text-dark/60' : ''"><span class="w-4 h-4 shrink-0 flex items-center justify-center mt-0.5" aria-hidden="true"><span class="w-1.5 h-1.5 rounded-full bg-primary"></span></span><span x-text="row.label"></span></li>
                            </template>
                        </ul>
                        <p class="text-[11px] text-dark/50">The applicant's documents. A sponsor's and a minor's lists are on the file.</p>

                        {{-- The visa type's online application form, where it has one (the US DS-160) --}}
                        <div x-show="applicationForms[checklistKey]" x-cloak class="space-y-1.5 pt-3 border-t border-gray-100" data-application-form>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Application form</p>
                            <p class="text-sm font-bold text-dark" x-text="(applicationForms[checklistKey] || {}).name"></p>
                            <a :href="(applicationForms[checklistKey] || {}).url" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1.5 text-[11px] font-bold text-primary hover:underline"><i data-lucide="external-link" class="w-3.5 h-3.5"></i> Official link: <span x-text="(applicationForms[checklistKey] || {}).url"></span></a>
                        </div>
                    </div>
                    <p x-show="typeOptions.length && ! checklistKey" x-cloak class="text-xs text-dark/50">Choose the visa type to see its documents.</p>

                    {{-- UAE: ask whether there is an inviter (saved on the file, also asked on the Client step); the inviter's documents are the Visiting Relatives sponsor list. --}}
                    @php($uae = config('visa_checklists')['United Arab Emirates']['uae_visit_relatives'] ?? null)
                    @if ($uae)
                        <div x-show="asksInviter" x-cloak class="space-y-3 pt-3 border-t border-gray-100">
                            <fieldset>
                                <legend class="{{ $label }}">Does the client have an inviter?</legend>
                                <div class="flex gap-4 text-sm text-dark/80">
                                    <label class="inline-flex items-center gap-2"><input type="radio" value="1" x-model="hasInviter" class="text-primary focus:ring-primary"> Yes</label>
                                    <label class="inline-flex items-center gap-2"><input type="radio" value="0" x-model="hasInviter" class="text-primary focus:ring-primary"> No</label>
                                </div>
                            </fieldset>
                            <div x-show="hasInviter === '1'" x-cloak class="space-y-2">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Inviter documents</p>
                                <ul class="space-y-1.5 text-sm text-dark/80">
                                    @foreach (collect($uae['sections'])->firstWhere('key', 'sponsor')['rows'] ?? [] as $row)
                                        <li class="flex items-start gap-2"><span class="w-4 h-4 shrink-0 flex items-center justify-center mt-0.5" aria-hidden="true"><span class="w-1.5 h-1.5 rounded-full bg-primary"></span></span><span>{{ $row['label'] }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                            @if ($uae['note'])
                                <p class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs text-amber-900"><strong>IMPORTANT NOTE:</strong> {{ $uae['note'] }}</p>
                            @endif
                        </div>
                    @endif

                </div>
            </div>
        </section>

        {{-- Step 1: Client --}}
        <section x-show="step === 1" @if ($startStep !== 1) style="display: none" @endif class="space-y-5" aria-labelledby="step-client" @click.outside="open = false">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-client" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Client</h3>
                <p class="text-[11px] text-dark/50 mt-0.5">Search registered clients by name, email, phone or passport, or type a new client's details: they are added to the client list when the file is saved.</p>
            </div>
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-dark/40 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="search" x-model="term" @input.debounce.250ms="search()" @focus="open = clients.length > 0" @keydown.escape="open = false" autocomplete="off"
                       placeholder="Search registered clients" aria-label="Search registered clients" class="{{ $field }} pl-11">
                <div x-show="open" x-cloak class="absolute z-20 left-0 right-0 mt-1.5 rounded-2xl border border-gray-200 bg-white shadow-lg overflow-hidden divide-y divide-gray-100">
                    <template x-for="found in clients" :key="found.id">
                        <button type="button" @click="pick(found)" class="w-full text-left px-4 py-2.5 hover:bg-gray-50 flex items-center justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block text-sm font-bold text-dark truncate" x-text="found.name"></span>
                                <span class="block text-xs text-dark/50 truncate" x-text="[found.email, found.phone, found.passport ? 'Passport ' + found.passport : null].filter(Boolean).join(' · ')"></span>
                            </span>
                            <span class="text-xs font-bold text-primary shrink-0">Use</span>
                        </button>
                    </template>
                    <p x-show="searched && ! clients.length" class="px-4 py-3 text-sm text-dark/60">No registered client matches &ldquo;<span x-text="term.trim()"></span>&rdquo;. Type their details below.</p>
                </div>
            </div>
            <div x-show="pickedId" x-cloak class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5">
                <p class="text-sm text-emerald-900"><span class="font-bold" x-text="name"></span> &middot; registered client</p>
                <button type="button" @click="clearClient()" class="text-xs font-bold text-primary hover:underline">Clear</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="client_name" class="{{ $label }}">Full name *</label>
                    <input id="client_name" type="text" name="client_name" x-model="name" maxlength="255" class="{{ $field }}" :class="problems.client_name && 'border-rose-400'">
                    <p x-show="problems.client_name" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.client_name"></p>
                </div>
                <div>
                    <label for="client_email" class="{{ $label }}">Email</label>
                    <input id="client_email" type="email" name="client_email" x-model="email" maxlength="255" class="{{ $field }}">
                    <p class="mt-1 text-[11px] text-dark/50">Needed to email the client updates.</p>
                </div>
                <div>
                    <label for="client_phone" class="{{ $label }}">Phone</label>
                    <input id="client_phone" type="text" name="client_phone" x-model="phone" maxlength="50" class="{{ $field }}">
                </div>
            </div>
        </section>

        {{-- Step 2: Country & Visa Type --}}
        <section x-show="step === 1" @if ($startStep !== 1) style="display: none" @endif class="space-y-5 pt-6 border-t border-gray-100" aria-labelledby="step-country">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-country" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Country &amp; Visa Type</h3>
                <p class="text-[11px] text-dark/50 mt-0.5">The destination sets everything after, and the visa type decides the requirement list.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="destination_choice" class="{{ $label }}">Destination country *</label>
                    <select id="destination_choice" x-model="choice" @change="countryChanged()" class="{{ $field }}" :class="problems.destination && 'border-rose-400'">
                        <option value="">Select a country</option>
                        <template x-for="rate in countryRates" :key="rate.country">
                            <option :value="rate.country" x-text="rate.country" :selected="choice === rate.country"></option>
                        </template>
                    </select>
                    <input type="hidden" name="destination_country" :value="destinationValue">
                    <p x-show="problems.destination" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.destination"></p>
                    <p class="mt-1 text-[11px] text-dark/50">Only the destinations with the office's own flow and checklist are offered.</p>
                </div>
                <div>
                    <label class="{{ $label }}" x-text="typeOptions.length ? 'Visa type *' : 'Purpose *'">Purpose *</label>
                    {{-- A destination with checklists offers its visa types (which set the purpose); any other asks for a plain purpose. --}}
                    <select name="checklist_key" x-model="checklistKey" x-show="typeOptions.length" :disabled="! typeOptions.length" aria-label="Visa type" class="{{ $field }}" :class="problems.type && 'border-rose-400'">
                        <option value="">Select the visa type</option>
                        <template x-for="option in typeOptions" :key="option.key">
                            <option :value="option.key" x-text="option.label" :selected="option.key === checklistKey"></option>
                        </template>
                    </select>
                    <select name="purpose" x-model="purpose" x-show="! typeOptions.length" :disabled="typeOptions.length > 0" aria-label="Purpose" class="{{ $field }}" :class="problems.type && 'border-rose-400'">
                        <option value="">Select a purpose</option>
                        @foreach (\App\Models\VisaApplication::PURPOSES as $purpose)
                            <option value="{{ $purpose }}">{{ ucfirst($purpose) }}</option>
                        @endforeach
                    </select>
                    <p x-show="problems.type" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.type"></p>
                </div>
                {{-- A destination priced by visa duration (the UAE): the duration sets the price. --}}
                <div x-show="durationOptions.length" x-cloak>
                    <label for="visa_duration_days" class="{{ $label }}">Visa duration *</label>
                    <select id="visa_duration_days" name="visa_duration_days" x-model="duration" @change="countryChanged()" :disabled="! durationOptions.length" class="{{ $field }}" :class="problems.duration && 'border-rose-400'">
                        <option value="">Select the duration</option>
                        <template x-for="[days, text] in durationOptions" :key="days">
                            <option :value="days" x-text="text" :selected="String(days) === duration"></option>
                        </template>
                    </select>
                    <p x-show="problems.duration" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.duration"></p>
                </div>
                {{-- A destination applied for by entries (China): single, double or multiple. --}}
                <div x-show="entryOptions.length" x-cloak>
                    <label for="entry_type" class="{{ $label }}">Entry type *</label>
                    <select id="entry_type" name="entry_type" x-model="entryType" :disabled="! entryOptions.length" class="{{ $field }}" :class="problems.entry && 'border-rose-400'">
                        <option value="">Select the entry type</option>
                        <template x-for="[key, text] in entryOptions" :key="key">
                            <option :value="key" x-text="text" :selected="key === entryType"></option>
                        </template>
                    </select>
                    <p x-show="problems.entry" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.entry"></p>
                </div>
                {{-- Who pays the visa fee (Japan, Korea, China, the UAE): decides the payment step at Submission. --}}
                <fieldset x-show="asksPayer" x-cloak :disabled="! asksPayer" data-visa-payer>
                    <legend class="{{ $label }}">Visa payment: who pays the visa fee? *</legend>
                    <div class="flex flex-wrap gap-5 text-sm">
                        @foreach (\App\Models\VisaApplication::VISA_PAYERS as $value => $text)
                            <label class="inline-flex items-center gap-2"><input type="radio" name="visa_payer" value="{{ $value }}" x-model="visaPayer" @change="payerChanged()" class="text-primary focus:ring-primary"> {{ $text }}</label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-[11px] text-dark/55" x-text="{ amega: 'AMEGA pays it after the admin approves the payment.', third_party: 'We pay it through a third party and keep the receipt.', client: 'The client pays it directly, so it is not on our bill.' }[visaPayer] || ''"></p>
                    <p x-show="problems.payer" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.payer"></p>
                    @error('visa_payer') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </fieldset>
                {{-- New or Renew, for every destination. --}}
                <fieldset>
                    <legend class="{{ $label }}">New or Renew? *</legend>
                    <div class="flex gap-5 text-sm">
                        @foreach (\App\Models\VisaApplication::APPLICATION_KINDS as $value => $text)
                            <label class="inline-flex items-center gap-2"><input type="radio" name="application_kind" value="{{ $value }}" x-model="applicationKind" class="text-primary focus:ring-primary"> {{ $text }}</label>
                        @endforeach
                    </div>
                    <p x-show="problems.kind" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.kind"></p>
                    @error('application_kind') <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p> @enderror
                </fieldset>
                {{-- The same answer as Step 0's inviter question: this is the field that is saved. --}}
                <div x-show="asksInviter" x-cloak>
                    <label for="has_inviter" class="{{ $label }}">Does the client have an inviter? *</label>
                    <select id="has_inviter" name="has_inviter" x-model="hasInviter" :disabled="! asksInviter" class="{{ $field }}" :class="problems.inviter && 'border-rose-400'">
                        <option value="">Select</option>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                    <p x-show="problems.inviter" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.inviter"></p>
                </div>
            </div>

            <div x-show="destinationValue" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="rounded-2xl bg-gray-50 border border-gray-100 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Checklist</p>
                        <a x-show="checklistKey" x-cloak :href="{{ Js::from(route('visa.checklists.blank', '__KEY__')) }}.replace('__KEY__', checklistKey)" target="_blank" rel="noopener"
                           class="text-[11px] font-bold text-primary hover:underline">Print blank checklist</a>
                    </div>
                    <p x-show="typeOptions.length && ! checklistKey" class="mt-2 text-xs text-dark/60">Choose the visa type to see its checklist.</p>
                    <ul class="mt-2 space-y-1.5 text-xs text-dark/80">
                        <li x-show="! typeOptions.length" class="flex items-start gap-2"><i data-lucide="file-check" class="w-4 h-4 shrink-0 text-primary"></i><span>Passport copy, for each traveller</span></li>
                        <template x-for="row in (checklistPreview[checklistKey] || [])" :key="row.label">
                            <li class="flex items-start gap-2" :class="row.indent ? 'pl-5 text-dark/60' : ''"><span class="w-4 h-4 shrink-0 flex items-center justify-center" aria-hidden="true"><span class="w-1.5 h-1.5 rounded-full bg-primary"></span></span><span x-text="row.label"></span></li>
                        </template>
                    </ul>
                    <div x-show="applicationForms[checklistKey]" x-cloak class="mt-3 pt-3 border-t border-gray-200">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Application form</p>
                        <p class="mt-1 text-xs text-dark/80" x-text="(applicationForms[checklistKey] || {}).name"></p>
                        <a :href="(applicationForms[checklistKey] || {}).url" target="_blank" rel="noopener"
                           class="mt-1 inline-flex items-center gap-1.5 text-[11px] font-bold text-primary hover:underline"><i data-lucide="external-link" class="w-3.5 h-3.5"></i> Official link</a>
                    </div>
                </div>
                <div class="rounded-2xl bg-gray-50 border border-gray-100 p-4" x-show="(assessments[destinationValue] || []).length">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Assessment checks</p>
                    <ul class="mt-2 space-y-1.5 text-xs text-dark/80">
                        <template x-for="check in (assessments[destinationValue] || [])" :key="check">
                            <li class="flex items-start gap-2"><span class="w-4 h-4 shrink-0 flex items-center justify-center" aria-hidden="true"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span></span><span x-text="check"></span></li>
                        </template>
                    </ul>
                    <p class="mt-2 text-[11px] text-dark/50">For the agent to confirm with the client.</p>
                </div>
            </div>
        </section>

        {{-- Step 3: Fees & Payment --}}
        <section x-show="step === 3" @if ($startStep !== 3) style="display: none" @endif class="space-y-5" aria-labelledby="step-fees">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-fees" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Fees &amp; Payment</h3>
                <p class="text-[11px] text-dark/50 mt-0.5">Filled from the country's fee &times; the travellers. Adjust any amount if needed.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label for="pax" class="{{ $label }}">Travellers</label>
                    <input id="pax" type="number" min="1" max="50" name="pax" x-model.number="pax" @input="applyRates()" class="{{ $field }}">
                </div>
                <div>
                    <label for="processing_speed" class="{{ $label }}">Processing</label>
                    <select id="processing_speed" name="processing_speed" x-model="speed" class="{{ $field }}">
                        <option value="regular">Regular, 1-3 weeks</option>
                        <option value="rush">Rush, 1-5 days</option>
                    </select>
                </div>
                <div>
                    <label for="service_fee" class="{{ $label }}">Service fee (PHP)</label>
                    <input id="service_fee" type="number" step="0.01" min="0" name="service_fee" x-model.number="serviceFee" class="{{ $field }}">
                </div>
                <div>
                    <label for="visa_fee" class="{{ $label }}">Visa fee (PHP)</label>
                    <input id="visa_fee" type="number" step="0.01" min="0" name="visa_fee" x-model.number="visaFee" :readonly="clientPaysVisa" class="{{ $field }}">
                    <p x-show="clientPaysVisa" x-cloak class="mt-1 text-[11px] text-dark/55">The client pays it directly.</p>
                </div>
            </div>
            <input type="hidden" name="insurance_fee" value="0">
            <input type="hidden" name="etravel_fee" value="0">

            {{-- The country's whole fee, as on the service agreement: the service fee and visa fee above add up to it. --}}
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-gray-50 border border-gray-100 px-4 py-3" data-fee-summary>
                <p class="text-xs text-dark/70" x-text="rate ? destinationValue + ': PHP ' + money(rate.service_fee + (clientPaysVisa ? 0 : rate.visa_fee)) + ' per person × ' + travellers + (speed === 'rush' ? ', plus PHP ' + money(rushFee) + ' rush' : '') : 'This country is not on the price list: enter the fees.'"></p>
                <p class="text-sm font-bold text-dark" x-text="'Total PHP ' + money(total)"></p>
            </div>

            <div>
                <label for="remarks" class="{{ $label }}">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3" maxlength="2000" class="{{ $field }} h-auto py-2.5">{{ old('remarks') }}</textarea>
            </div>
        </section>

        {{-- Step 4: Draft Form (the destination's application form; it must be filled in before the file can be sent) --}}
        <section x-show="step === 4" @if ($startStep !== 4) style="display: none" @endif class="space-y-5" aria-labelledby="step-draft">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-draft" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Draft Form</h3>
                <p class="text-[11px] text-dark/50 mt-0.5">Fill in the destination's application form now: it is saved as the client's draft form, and must be done before the file is sent to the admin.</p>
            </div>
            <p x-show="problems.draftForm" x-cloak class="text-xs font-semibold text-rose-600" x-text="problems.draftForm"></p>

            <div x-ref="draftForm">
                <div x-show="! draftWorksheetKey" x-cloak class="rounded-2xl bg-gray-50 border border-gray-100 p-6 text-sm text-dark/70">
                    This destination has no application form yet. There is nothing to fill in here; continue to {{ $lastTitle }}.
                </div>
                @foreach ($worksheetKeys as $worksheetKey)
                    {{-- Each possible destination form gets its own field prefix (form_KEY), so an unseen,
                         hidden panel's blank fields can never overwrite what was typed into the visible one. --}}
                    <div x-show="draftWorksheetKey === {{ Js::from($worksheetKey) }}" x-cloak>
                        @include('shared._form-details', [
                            'prefix' => 'form_'.$worksheetKey,
                            'sections' => \App\Support\VisaWorksheets::sections($worksheetKey),
                            'details' => [],
                            'title' => 'Draft form: '.\App\Support\VisaWorksheets::TITLES[$worksheetKey],
                            'intro' => 'Enter what the application form asks. This is saved as the client\'s draft form now, and prints once the admin approves the file.',
                        ])
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Step 5: Review, then open the file: it goes to the admin for approval, unless the person is the only approver --}}
        <section x-show="step === 5" @if ($startStep !== 5) style="display: none" @endif class="space-y-5" aria-labelledby="step-send">
            <div class="border-b border-gray-100 pb-2">
                <h3 id="step-send" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">{{ $lastTitle }}</h3>
                @if ($sendsToAdmin)
                    <p class="text-[11px] text-dark/50 mt-0.5">Check the details, then send the draft form to the admin. The admin approves it or returns it with remarks; once approved, the booking agreement prints and the file goes to the cashier.</p>
                @else
                    <p class="text-[11px] text-dark/50 mt-0.5">Check the details, then continue. Your file is approved as you open it: the booking agreement prints next, and the file goes to the cashier.</p>
                @endif
            </div>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div><dt class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Client</dt><dd class="font-bold text-dark" x-text="name || '—'"></dd><dd class="text-xs text-dark/50" x-text="[email, phone].filter(Boolean).join(' · ')"></dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Destination</dt><dd class="font-bold text-dark" x-text="destinationValue || '—'"></dd><dd class="text-xs text-dark/50" x-text="typeLabel + (durationOptions.length && duration ? ' · ' + duration + ' days' : '') + (entryOptions.length && entryType ? ' · ' + ((entries[destinationValue] || {})[entryType] || '') : '') + (applicationKind ? ' · ' + (applicationKind === 'renew' ? 'Renew' : 'New') : '') + (asksPayer && visaPayer ? ' · Visa fee: ' + ({ amega: 'AMEGA', third_party: 'third party', client: 'client' }[visaPayer]) : '') + (asksInviter && hasInviter !== '' ? ' · ' + (hasInviter === '1' ? 'With inviter' : 'No inviter') : '')"></dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Travellers</dt><dd class="font-bold text-dark" x-text="travellers + (speed === 'rush' ? ' · Rush' : ' · Regular')"></dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-wider text-dark/50">Estimated total</dt><dd class="font-bold text-dark" x-text="'PHP ' + money(total)"></dd></div>
            </dl>

            <label class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50/60 p-4 cursor-pointer">
                <input type="checkbox" x-model="acknowledged" class="w-4 h-4 mt-0.5 rounded text-primary">
                <span class="text-xs font-semibold text-dark leading-relaxed">
                    I acknowledge that the client's details, the destination, the visa type and the fees are correct.
                    @if ($sendsToAdmin)
                        <span class="block font-normal text-dark/60 mt-0.5">It goes to the admin for approval. Its forms print once it is approved.</span>
                    @else
                        <span class="block font-normal text-dark/60 mt-0.5">The file is opened and approved on the spot, since you are the only approver.</span>
                    @endif
                </span>
            </label>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-3 pt-4 border-t border-gray-100">
                @include('partials._save-pending', ['desk' => 'visa', 'title' => $serviceLabel.' file', 'class' => 'px-6 py-3 rounded-full bg-white border border-amber-300 text-amber-800 font-bold text-xs hover:bg-amber-50 inline-flex items-center justify-center gap-2'])
                <button type="submit" data-send :disabled="! acknowledged || sending" :class="(! acknowledged || sending) && 'opacity-50 cursor-not-allowed'"
                        class="px-6 py-3 rounded-full bg-primary text-white font-bold text-xs hover:bg-primary-dark shadow-md inline-flex items-center justify-center gap-2">
                    <i data-lucide="{{ $sendsToAdmin ? 'send' : 'arrow-right' }}" class="w-4 h-4"></i>
                    <span x-text="sending ? 'Sending…' : @js($sendsToAdmin ? 'Send to Admin' : 'Continue')">{{ $sendsToAdmin ? 'Send to Admin' : 'Continue' }}</span>
                </button>
            </div>
        </section>

        <!-- Back / Continue, as on the Immigration counter -->
        <div x-show="step < titles.length - 1" class="flex items-center justify-between gap-3 pt-6 border-t border-gray-100">
            <button type="button" @click="go(step - 1)" x-show="step > 0" style="display: none"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gray-100 hover:bg-gray-200 text-dark font-heading font-bold text-xs transition-colors cursor-pointer">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Back</span>
            </button>
            <span x-show="step === 0"></span>
            <button type="button" @click="go(step + 1)"
                    class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-primary text-white font-heading font-bold text-xs hover:bg-navy transition-colors shadow-md cursor-pointer">
                {{-- The last step is the review: nothing is sent until its own Send to Admin button, so this one just says Continue. --}}
                {{-- Step 0 ends the inquiry: the next press starts the client's application. --}}
                <span x-text="step === 0 ? 'Start Application' : ((step === 1 ? 3 : step + 1) === titles.length - 1 ? 'Continue' : 'Continue to ' + titles[step === 1 ? 3 : step + 1])">Continue</span>
                <i data-lucide="arrow-right" class="w-4 h-4"></i>
            </button>
        </div>
        <div x-show="step === titles.length - 1" style="display: none" class="flex items-center justify-start pt-6 border-t border-gray-100">
            <button type="button" @click="go(step - 1)"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gray-100 hover:bg-gray-200 text-dark font-heading font-bold text-xs transition-colors cursor-pointer">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Back</span>
            </button>
        </div>
        </div>
    </form>
</div>

<script>
    // The Non-Immigrant wizard: the client lookup, the country's visa types and price, and a check before each step.
    function visaWizard(state, startStep, titles) {
        const rates = state.countryRates || [];
        const listed = rates.some(rate => rate.country === state.destination);

        return {
            ...state,
            titles,
            step: startStep,
            // Set once the form is submitted, so a second press does not send it again.
            sending: false,
            choice: listed ? state.destination : '',
            // A file already open on a destination no longer offered keeps it until another is picked.
            otherDestination: listed ? '' : state.destination,
            speed: state.rush ? 'rush' : 'regular',
            term: '',
            clients: [],
            open: false,
            searched: false,
            requestId: 0,
            acknowledged: false,
            problems: {},
            get asksInviter() { return (this.inviterCountries || []).includes(this.destinationValue); },

            init() {
                if (this.asksPayer && ! this.visaPayer) this.visaPayer = this.payerDefaults[this.destinationValue];
                if (this.serviceFee === null || this.visaFee === null) {
                    this.serviceFee = 0;
                    this.visaFee = 0;
                    this.applyRates();
                }
                this.$watch('destinationValue', () => {
                    if (! this.typeOptions.some(option => option.key === this.checklistKey)) this.checklistKey = '';
                    if (! this.durationOptions.some(([days]) => String(days) === this.duration)) this.duration = '';
                    if (! this.entryOptions.some(([key]) => key === this.entryType)) this.entryType = '';
                    // Each country starts on its usual payer.
                    this.visaPayer = (this.payerDefaults || {})[this.destinationValue] || '';
                    this.payerChanged();
                });
            },

            get asksPayer() { return !! (this.payerDefaults || {})[this.destinationValue]; },
            get clientPaysVisa() { return this.asksPayer && this.visaPayer === 'client'; },
            // The client pays the visa fee directly: it leaves our bill, and comes back when another payer is picked.
            payerChanged() {
                if (this.clientPaysVisa) this.visaFee = 0;
                else if (this.rate) this.visaFee = this.rate.visa_fee * this.travellers;
            },

            get entryOptions() { return Object.entries((this.entries || {})[this.destinationValue] || {}); },
            get typeOptions() { return (this.variants || {})[this.destinationValue] || []; },
            get typeLabel() {
                const option = this.typeOptions.find(o => o.key === this.checklistKey);
                return option ? option.label : (this.purpose ? this.purpose.charAt(0).toUpperCase() + this.purpose.slice(1) : '');
            },
            get durationOptions() { return Object.entries((this.durations || {})[this.destinationValue] || {}); },
            // A destination priced by duration takes the chosen duration's price; the others, the country's.
            get rate() {
                const byDuration = (this.durationRates || {})[this.choice];
                if (byDuration) return byDuration[this.duration] || null;

                return rates.find(rate => rate.country === this.choice) || null;
            },
            get destinationValue() { return this.choice || (this.otherDestination || '').trim(); },
            // The destination's application form, Australia's business visa form for a business trip: mirrors
            // VisaWorksheets::resolve() so the Draft Form step shows the same form the file is saved with.
            get draftWorksheetKey() {
                const key = (this.countryWorksheet || {})[this.destinationValue];
                if (! key) return null;
                const business = this.checklistKey.includes('business') || this.purpose === 'business';

                return key === 'australia_tourist' && business ? 'australia_business' : key;
            },
            get travellers() { return Math.max(1, parseInt(this.pax, 10) || 1); },
            get total() {
                return (parseFloat(this.serviceFee) || 0) + (parseFloat(this.visaFee) || 0) + (this.speed === 'rush' ? this.rushFee : 0);
            },

            applyRates() {
                if (! this.rate) return;
                this.serviceFee = this.rate.service_fee * this.travellers;
                this.visaFee = this.clientPaysVisa ? 0 : this.rate.visa_fee * this.travellers;
            },

            // A new country replaces the old one's fees; one off the price list starts empty, not on the last country's.
            countryChanged() {
                this.serviceFee = 0;
                this.visaFee = 0;
                this.applyRates();
            },

            // What stops this step, by field; empty when it may move on.
            check(step) {
                const problems = {};
                if (step === 1 && ! this.name.trim()) problems.client_name = 'Enter the client\'s full name.';
                if (step === 1 && ! this.destinationValue) problems.destination = 'Choose the destination country.';
                if (step === 1 && this.destinationValue && ! (this.typeOptions.length ? this.checklistKey : this.purpose)) {
                    problems.type = this.typeOptions.length ? 'Choose the visa type.' : 'Choose the purpose of the trip.';
                }
                if (step === 1 && this.durationOptions.length && ! this.duration) problems.duration = 'Choose the visa duration.';
                if (step === 1 && this.entryOptions.length && ! this.entryType) problems.entry = 'Choose the entry type.';
                if (step === 1 && this.asksPayer && ! this.visaPayer) problems.payer = 'Choose who pays the visa fee.';
                if (step === 1 && ! this.applicationKind) problems.kind = 'Choose New or Renew.';
                if (step === 1 && this.asksInviter && this.hasInviter === '') problems.inviter = 'Answer whether the client has an inviter.';
                // The draft form must be filled in (at least one answer) before the file can move on to be sent.
                if (step === 4 && this.draftWorksheetKey && this.$refs.draftForm) {
                    const filled = Array.from(this.$refs.draftForm.querySelectorAll('[name^="form_"]'))
                        .some(field => field.offsetParent !== null && (field.value || '').trim() !== '');
                    if (! filled) problems.draftForm = 'Fill in the draft form before continuing: it is required before the file can be sent to the admin.';
                }
                return problems;
            },

            go(target) {
                if (target < 0 || target >= this.titles.length) return;
                // Country & Visa Type (2) is part of the Client step: skip over it.
                if (target === 2) target = this.step < 2 ? 3 : 1;
                // Forward: every step before the target must be complete.
                for (let s = this.step; s < target; s++) {
                    const problems = this.check(s);
                    if (Object.keys(problems).length) {
                        this.problems = problems;
                        this.step = s;
                        return;
                    }
                }
                this.problems = {};
                this.step = target;
            },

            async search() {
                const term = this.term.trim();
                const id = ++this.requestId;
                if (term.length < 2) { this.clients = []; this.open = false; this.searched = false; return; }
                try {
                    const response = await fetch(this.lookupUrl + (this.lookupUrl.includes('?') ? '&q=' : '?q=') + encodeURIComponent(term), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (! response.ok || response.redirected) return;
                    const data = await response.json();
                    if (id !== this.requestId) return;
                    this.clients = data.clients || [];
                    this.searched = true;
                    this.open = true;
                } catch (e) {
                    // Network hiccup: the details can still be typed by hand.
                }
            },

            pick(found) {
                this.name = found.name || '';
                this.email = found.email || '';
                this.phone = found.phone || '';
                this.pickedId = found.id;
                this.term = '';
                this.clients = [];
                this.open = false;
                this.problems = {};
            },

            clearClient() {
                this.name = this.email = this.phone = '';
                this.pickedId = null;
            },

            money(value) {
                return (parseFloat(value) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },
        };
    }
</script>
@endsection
