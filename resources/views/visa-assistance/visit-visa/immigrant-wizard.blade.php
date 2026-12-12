@extends('layouts.visa-assistance')

@section('title', 'New Immigrant File - AMEGA')

{{--
    A new Immigrant file (config/immigrant_visas.php): Step 0 the visa type and what to check with the client, Step 1 the
    client, the petitioner and any dependents. Saving opens the file (visa.applications.store) on Step 2, the service
    agreement and fees. Expects $picked (?array, a client from the lookup), $serviceType, $serviceLabel.
--}}
@php
    $visas = config('immigrant_visas');
    $label = 'block text-[10px] font-bold uppercase tracking-wider text-dark/50 mb-1';
    $field = 'w-full h-11 px-3.5 rounded-xl bg-white border border-gray-200 text-dark text-sm placeholder:text-dark/40 focus:outline-none focus:ring-2 focus:ring-primary';
    $startStep = $errors->any() ? 1 : 0;
    $blankMember = ['client_id' => '', 'first_name' => '', 'last_name' => '', 'date_of_birth' => '', 'nationality' => '', 'passport_number' => '', 'passport_expiry_date' => ''];
    $copied = old('copy_from') ? max(0, (\App\Models\VisaApplication::withCount('applicants')->find((int) old('copy_from'))?->applicants_count ?? 0) - 1) : 0;
    $state = [
        'name' => old('client_name', $picked['name'] ?? ''),
        'email' => old('client_email', $picked['email'] ?? ''),
        'phone' => old('client_phone', $picked['phone'] ?? ''),
        'pickedId' => $picked['id'] ?? null,
        'visaType' => array_key_exists((string) old('purpose', ''), $visas) ? old('purpose') : '',
        'petitioner' => old('us_citizen_parent', ''),
        'members' => array_values(array_map(fn ($member) => array_merge($blankMember, array_map('strval', array_intersect_key((array) $member, $blankMember))), (array) old('members', []))),
        'copied' => $copied,
        'visas' => collect($visas)->map(fn (array $visa, string $key): array => [
            'label' => $visa['label'], 'country' => $visa['country'], 'petitioner' => $visa['petitioner'],
            'steps' => array_slice(\App\Models\VisaApplication::IMMIGRANT_STEPS, 0, 4) + array_combine([4, 5, 6, 7], $visa['steps']),
            'prices' => \App\Support\ImmigrantPrices::for($key),
        ])->all(),
    ];
    $documentLabel = fn (string|array $row): string => is_array($row) ? $row['label'] : $row;
@endphp

@section('content')
<div class="max-w-5xl mx-auto">
    <form method="POST" action="{{ route('visa.applications.store') }}" novalidate
          x-data="immigrantWizard({{ Js::from($state) }}, {{ $startStep }})"
          x-init="$watch('step', () => { window.scrollTo({ top: 0, behavior: 'instant' }); $nextTick(() => window.lucide && lucide.createIcons()); })"
          class="space-y-6">
        @csrf
        {{-- One file per submission: a second press while the first is still saving is refused (VisaApplicationController::store). --}}
        <input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
        @include('visa-assistance.visit-visa._copied-from')
        <input type="hidden" name="service_type" value="{{ $serviceType }}">
        <input type="hidden" name="purpose" :value="visaType">
        <input type="hidden" name="applicant_type" :value="members.length ? 'group' : 'individual'">

        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card">
            @include('visa-assistance.visit-visa._stepper', [
                'current' => $startStep,
                'alpine' => 'step',
                'processSteps' => \App\Models\VisaApplication::IMMIGRANT_STEPS,
                'processLabel' => $serviceLabel,
                'pill' => $serviceLabel.' · '.($picked['name'] ?? 'New client'),
                'pillAlpine' => "'".$serviceLabel." · ' + (name.trim() || 'New client')",
            ])
        </div>

        @if ($errors->any())
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4" role="alert">
                <p class="text-xs font-bold text-rose-800 mb-1">Please correct the following:</p>
                <ul class="list-disc list-inside text-[11px] text-rose-700 space-y-0.5">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card space-y-6">

            {{-- Step 0: the visa type, and what to go through with the client --}}
            <section x-show="step === 0" @if ($startStep !== 0) style="display: none" @endif class="space-y-6" aria-labelledby="im-step-type">
                <div class="border-b border-gray-100 pb-2">
                    <h3 id="im-step-type" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Visa Type &amp; What to Check</h3>
                    <p class="text-[11px] text-dark/50 mt-0.5">Choose the visa type, then go through what it needs with the client.</p>
                </div>

                <div class="space-y-4" role="radiogroup" aria-label="Visa type">
                    @foreach (collect($visas)->groupBy('country', true) as $country => $types)
                        <div>
                            <h4 class="{{ $label }}">{{ $country }}</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach ($types as $key => $visa)
                                    <label class="flex items-start gap-3 p-3.5 rounded-xl bg-white border cursor-pointer" :class="visaType === '{{ $key }}' ? 'border-primary ring-2 ring-primary/20' : 'border-gray-200 hover:border-gray-300'">
                                        <input type="radio" value="{{ $key }}" x-model="visaType" @change="problems = {}" class="mt-0.5 w-4 h-4 text-primary border-gray-300 focus:ring-primary">
                                        <span>
                                            <span class="block text-xs font-bold text-dark">{{ $visa['label'] }}</span>
                                            @if (($fee = $state['visas'][$key]['prices']['applicant']) !== null)
                                                <span class="block text-[11px] text-dark/50 mt-0.5">Service fee PHP {{ number_format((float) $fee, 2) }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <p x-show="problems.type" x-cloak class="text-[11px] font-semibold text-rose-600" x-text="problems.type"></p>

                @foreach ($visas as $key => $visa)
                    @php $prices = $state['visas'][$key]['prices']; @endphp
                    <div x-show="visaType === '{{ $key }}'" @if ($state['visaType'] !== $key) style="display: none" @endif class="space-y-6 pt-2" data-visa-guide="{{ $key }}">
                        <div class="rounded-2xl bg-primary/5 border border-primary/20 p-4">
                            <h4 class="text-sm font-bold text-dark">Check first</h4>
                            <ul class="mt-2 space-y-1.5 text-sm text-dark/80 leading-relaxed list-disc list-inside">
                                @foreach ($visa['check'] as $check)<li>{{ $check }}</li>@endforeach
                            </ul>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <h4 class="text-sm font-bold text-dark">Our service fee</h4>
                                <p class="mt-2 text-sm text-dark/80">
                                    @if ($prices['applicant'] !== null)
                                        PHP {{ number_format((float) $prices['applicant'], 2) }}@if ($prices['dependent'] !== null), and PHP {{ number_format((float) $prices['dependent'], 2) }} for each dependent @endif.
                                    @else
                                        Not on the price list: enter it at Step 2.
                                    @endif
                                </p>
                            </div>
                            <div>
                                <h4 class="text-sm font-bold text-dark">Not included: the client pays these</h4>
                                <dl class="mt-2 divide-y divide-gray-100 text-xs">
                                    @foreach ($visa['excluded'] as [$particular, $fee])
                                        <div class="flex justify-between gap-4 py-1.5"><dt class="text-dark/70">{{ $particular }}</dt><dd class="font-semibold text-dark text-right">{{ $fee }}</dd></div>
                                    @endforeach
                                </dl>
                                <p class="mt-1 text-[11px] text-dark/50">Amounts from the office's sheet. Check the official site, as these change.</p>
                            </div>
                        </div>

                        <div>
                            <h4 class="text-sm font-bold text-dark">Documents to prepare</h4>
                            @if (! empty($visa['form']))
                                <p class="mt-1 text-xs"><a href="{{ route('visa.worksheets.blank', $visa['form']) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 font-bold text-primary hover:underline"><i data-lucide="printer" class="w-3.5 h-3.5"></i> Print the blank {{ \App\Support\VisaWorksheets::TITLES[$visa['form']] }}</a> <span class="text-dark/50">for the client to fill in.</span></p>
                            @endif
                            <div class="mt-2 grid grid-cols-1 lg:grid-cols-3 gap-4">
                                @foreach ($visa['documents'] as $section => $rows)
                                    <details class="rounded-xl border border-gray-200 p-3">
                                        <summary class="text-xs font-bold text-dark cursor-pointer">{{ \App\Models\VisaApplication::immigrantSection($visa, $section) }} ({{ count($rows) }})</summary>
                                        <ul class="mt-2 space-y-1 text-xs text-dark/75 list-disc list-inside">
                                            @foreach ($rows as $row)<li>{{ $documentLabel($row) }}</li>@endforeach
                                        </ul>
                                    </details>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <h4 class="text-sm font-bold text-dark">How the file goes</h4>
                            <ol class="mt-2 space-y-2.5">
                                @foreach ($state['visas'][$key]['steps'] as $number => $title)
                                    <li class="flex items-start gap-3 text-sm text-dark/80 leading-relaxed">
                                        <span class="w-6 h-6 rounded-full bg-primary/10 text-primary font-heading font-extrabold text-xs flex items-center justify-center shrink-0">{{ $number }}</span>
                                        <span class="pt-0.5"><strong class="text-dark">{{ $title }}</strong>@if ($number === 6): the service fee is fully paid before this step @endif</span>
                                    </li>
                                @endforeach
                            </ol>
                            @foreach ($visa['reminders'] as $reminder)
                                <p class="mt-3 text-[11px] text-dark/60 flex items-start gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 shrink-0 mt-0.5"></i><span>{{ $reminder }}</span></p>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>

            {{-- Step 1: the client, the petitioner and any dependents --}}
            <section x-show="step === 1" @if ($startStep !== 1) style="display: none" @endif class="space-y-5" aria-labelledby="im-step-client">
                <div class="border-b border-gray-100 pb-2">
                    <h3 id="im-step-client" class="font-heading text-sm font-bold text-dark uppercase tracking-wider">Client Information</h3>
                    <p class="text-[11px] text-dark/50 mt-0.5" x-text="visa ? visa.country + ' · ' + visa.label : ''"></p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="client_name" class="{{ $label }}">Applicant's full name *</label>
                        <input id="client_name" type="text" name="client_name" x-model="name" maxlength="255" class="{{ $field }}" :class="problems.name && 'border-rose-400'">
                        <p x-show="problems.name" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.name"></p>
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
                    <div>
                        <label for="us_citizen_parent" class="{{ $label }}"><span x-text="visa ? visa.petitioner : 'Petitioner'">Petitioner</span>: full name *</label>
                        <input id="us_citizen_parent" type="text" name="us_citizen_parent" x-model="petitioner" maxlength="255" class="{{ $field }}" :class="problems.petitioner && 'border-rose-400'">
                        <p x-show="problems.petitioner" x-cloak class="mt-1 text-[11px] font-semibold text-rose-600" x-text="problems.petitioner"></p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="remarks" class="{{ $label }}">Remarks</label>
                        <input id="remarks" type="text" name="remarks" maxlength="2000" value="{{ old('remarks') }}" class="{{ $field }}">
                    </div>
                </div>

                <div class="space-y-3 pt-2">
                    <div>
                        <h4 class="text-sm font-bold text-dark">Dependents (if any)</h4>
                        <p class="text-[11px] text-dark/50">Anyone else applying on this file, such as children. Search the client list, or type them by hand.</p>
                        <p x-show="copied > 0" x-cloak class="mt-1 text-[11px] font-semibold text-primary" x-text="copied + (copied === 1 ? ' dependent is' : ' dependents are') + ' copied from the earlier file when you save. Add only new people here.'"></p>
                    </div>
                    <div @client-picked="addClient($event.detail)">
                        @include('visa-assistance.partials._client-picker', ['pickerId' => 'im-member-search'])
                    </div>
                    <p x-show="memberNotice" x-cloak class="text-[11px] font-semibold text-amber-800" x-text="memberNotice"></p>
                    <template x-for="(member, i) in members" :key="i">
                        <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4">
                            <div class="flex items-center justify-between gap-3 mb-3">
                                <p class="text-xs font-bold text-dark"><span x-text="'Dependent ' + (i + 1 + copied)"></span><span x-show="member.client_id" class="ml-2 font-semibold text-emerald-700">From the client list</span></p>
                                <input type="hidden" :name="'members[' + i + '][client_id]'" :value="member.client_id">
                                <button type="button" @click="members.splice(i, 1)" class="text-[11px] font-bold text-rose-600 hover:underline">Remove</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                @foreach (['first_name' => ['First name *', 'text'], 'last_name' => ['Last name *', 'text'], 'date_of_birth' => ['Date of birth', 'date'], 'nationality' => ['Nationality', 'text'], 'passport_number' => ['Passport no.', 'text'], 'passport_expiry_date' => ['Passport expiry', 'date']] as $key => [$text, $type])
                                    <label class="block"><span class="{{ $label }}">{{ $text }}</span>
                                        <input type="{{ $type }}" :name="'members[' + i + '][{{ $key }}]'" x-model="member.{{ $key }}" class="{{ $field }}"></label>
                                @endforeach
                            </div>
                        </div>
                    </template>
                    <button type="button" @click="addMember()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 text-dark/70 font-bold text-xs rounded-xl hover:border-primary hover:text-primary transition-all">
                        <i data-lucide="user-plus" class="w-4 h-4"></i> Type a dependent not in the client list
                    </button>
                    <p x-show="problems.members" x-cloak class="text-[11px] font-semibold text-rose-600" x-text="problems.members"></p>
                </div>

                <p class="rounded-xl bg-gray-50 border border-gray-200 px-4 py-3 text-xs text-dark/75" data-fee-preview x-text="feeLine"></p>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" data-send @click="submit($event)" :disabled="sending" :class="sending && 'opacity-50 cursor-not-allowed'"
                            class="px-6 py-3 rounded-full bg-primary text-white font-bold text-xs hover:bg-primary-dark shadow-md inline-flex items-center justify-center gap-2">
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        <span x-text="sending ? 'Saving…' : 'Save & continue to Service Agreement & Fees'">Save &amp; continue to Service Agreement &amp; Fees</span>
                    </button>
                </div>
            </section>

            <div class="flex items-center justify-between gap-3 pt-6 border-t border-gray-100">
                <button type="button" @click="step = 0" x-show="step === 1" style="display: none"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gray-100 hover:bg-gray-200 text-dark font-heading font-bold text-xs transition-colors cursor-pointer">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i><span>Back</span>
                </button>
                <span x-show="step === 0"></span>
                <button type="button" @click="next()" x-show="step === 0"
                        class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-primary text-white font-heading font-bold text-xs hover:bg-navy transition-colors shadow-md cursor-pointer">
                    <span>Continue to Client Information</span><i data-lucide="arrow-right" class="w-4 h-4"></i>
                </button>
            </div>
        </div>
    </form>
</div>

<script>
    // The Immigrant wizard: the visa type first, then a check of Step 1 before the file is opened.
    function immigrantWizard(state, startStep) {
        return {
            // Set once the form is submitted, so a second press does not send it again.
            sending: false,
            ...state,
            step: startStep,
            problems: {},
            memberNotice: '',
            get visa() { return this.visas[this.visaType] || null; },
            // What Step 2 starts with: the applicant's price and each dependent's, from the Fees page.
            get feeLine() {
                if (! this.visa) return '';
                const { applicant, dependent } = this.visa.prices, people = this.members.length + this.copied;
                const money = value => 'PHP ' + Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                if (applicant === null) return 'This visa type is not on the price list: enter the service fee at Step 2.';
                if (! people) return 'Service fee: ' + money(applicant) + '. You can change it at Step 2.';
                if (dependent === null) return 'Service fee for the applicant: ' + money(applicant) + '. The price list has none for a dependent of this visa type: enter the total at Step 2.';
                return 'Service fee: ' + money(applicant) + ' + ' + people + ' × ' + money(dependent) + ' = ' + money(Number(applicant) + people * Number(dependent)) + '. You can change it at Step 2.';
            },
            next() {
                this.problems = this.visa ? {} : { type: 'Choose the visa type.' };
                if (this.visa) this.step = 1;
            },
            addMember() { this.memberNotice = ''; this.members.push(@js($blankMember)); },
            // Someone picked from the client list: filled from their record, once each.
            addClient(client) {
                this.memberNotice = '';
                if (String(client.id) === String(this.pickedId) || this.members.some(member => String(member.client_id) === String(client.id))) {
                    this.memberNotice = client.name + ' is already on this file.';
                    return;
                }
                this.members.push({ ...@js($blankMember), ...client.details, client_id: String(client.id) });
            },
            submit(event) {
                if (this.sending) return;
                this.problems = {};
                if (! this.visa) { this.problems.type = 'Choose the visa type.'; this.step = 0; return; }
                if (! this.name.trim()) this.problems.name = "Enter the applicant's full name.";
                if (! this.petitioner.trim()) this.problems.petitioner = 'Enter this name.';
                if (this.members.some(member => ! member.first_name.trim() || ! member.last_name.trim())) this.problems.members = 'Enter the first and last name of every dependent, or remove the empty one.';
                if (Object.keys(this.problems).length) return;
                this.sending = true;
                event.target.closest('form').submit();
            },
        };
    }
</script>
@endsection
