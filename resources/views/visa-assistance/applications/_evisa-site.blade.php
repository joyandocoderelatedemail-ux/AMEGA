{{--
    A guided E-Visa's Step 4 (Encoding on the Site), from config/evisa_countries.php: the official website as a button,
    what is entered on it, and how long processing takes. Expects $application.
--}}
@php $guide = $application->eVisaGuide(); @endphp
@if ($guide)
    <div class="mb-4 rounded-xl bg-primary/5 border border-primary/20 p-4 space-y-3" data-official-sites>
        @if (! empty($guide['portal']))
            <a href="{{ $guide['portal']['url'] }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-3 px-4 py-3 bg-primary text-white rounded-xl hover:bg-primary-light transition-all">
                <i data-lucide="external-link" class="w-4 h-4 shrink-0"></i>
                <span><span class="block text-sm font-bold">{{ $guide['portal']['label'] }}</span><span class="block text-xs text-white/80">{{ parse_url($guide['portal']['url'], PHP_URL_HOST) }}</span></span>
            </a>
        @endif
        @if (! empty($guide['details']))
            <div>
                <p class="text-xs font-bold text-dark">What to enter on the website</p>
                <ol class="mt-1.5 space-y-1 text-xs text-dark/75 list-decimal list-inside">
                    @foreach ($guide['details'] as $detail)
                        <li>{{ $detail }}</li>
                    @endforeach
                </ol>
            </div>
        @endif
        <p class="text-[11px] text-dark/60">
            @if ($application->eVisaTypeLabel()) Visa type: <span class="font-semibold text-dark">{{ $application->eVisaTypeLabel() }}</span>. @endif
            @if (! empty($guide['processing'])) Processing: <span class="font-semibold text-dark">{{ $guide['processing'] }}</span>. @endif
        </p>
    </div>
@endif
