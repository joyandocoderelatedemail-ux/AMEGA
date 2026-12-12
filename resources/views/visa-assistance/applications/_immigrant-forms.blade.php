{{--
    An Immigrant file's application form (App\Support\ImmigrantForms), one for each person who needs one: filled in here,
    printed once the admin approves the file, or printed blank for the client. Nothing shows for a visa type with no form.
    Expects $application, $label, $secondary.
--}}
@php
    $form = \App\Support\VisaWorksheets::forFile($application);
    $canPrint = $application->printBlockerFor(auth()->user()) === null;
@endphp
@if ($form)
    <div class="mb-4 rounded-xl border {{ $application->draftFormsMissing() === [] ? 'border-gray-100' : 'border-amber-200 bg-amber-50/40' }} p-4" data-immigrant-forms>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-bold text-dark">{{ \App\Support\VisaWorksheets::TITLES[$form] }}</p>
            <a href="{{ route('visa.worksheets.blank', $form) }}" target="_blank" rel="noopener" class="text-[11px] font-bold text-primary hover:underline">Print a blank form for the client</a>
        </div>
        <ul class="mt-2 divide-y divide-gray-100">
            @foreach ($application->formApplicants() as $applicant)
                @php $filled = filled($applicant->form_details); @endphp
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="flex items-center gap-2 text-xs font-semibold text-dark">
                        <i data-lucide="{{ $filled ? 'check-circle-2' : 'circle-dashed' }}" class="w-4 h-4 {{ $filled ? 'text-emerald-600' : 'text-amber-600' }}"></i>
                        {{ $applicant->full_name }}
                        <span class="font-normal {{ $filled ? 'text-emerald-700' : 'text-amber-700' }}">{{ $filled ? 'Filled in' : 'Not filled in yet' }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-2">
                        @unless ($application->isReleasedLocked())
                            <a href="{{ route('visa.worksheets.edit', [$application, $applicant]) }}" class="{{ $secondary }}"><i data-lucide="square-pen" class="w-4 h-4"></i> {{ $filled ? 'Edit form' : 'Fill in form' }}</a>
                        @endunless
                        @if ($filled && $canPrint)
                            <a href="{{ route('visa.worksheets.print', [$application, $applicant]) }}" target="_blank" rel="noopener" class="{{ $secondary }}"><i data-lucide="printer" class="w-4 h-4"></i> Print</a>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
