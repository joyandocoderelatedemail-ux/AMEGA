{{--
    Remove one filed document (the scan and its stored file), after a confirmation. Expects $document; optional
    $withText shows the word beside the icon; optional $locked (the file is released and locked) saves a query per row. Hidden on a locked file.
--}}
@unless ($locked ?? $document->application?->isReleasedLocked())
    <form method="POST" action="{{ route('visa.documents.destroy', $document) }}" class="m-0 shrink-0"
          onsubmit="return confirm({{ Js::from('Remove '.($document->original_name ?: 'this document').'? This cannot be undone.') }})">
        @csrf
        @method('DELETE')
        <button type="submit" title="Remove {{ $document->original_name }}" aria-label="Remove {{ $document->original_name }}"
                class="inline-flex items-center gap-1.5 {{ ! empty($withText) ? 'px-3 py-1.5 text-[11px] font-bold' : 'p-1.5' }} rounded-lg text-dark/50 hover:text-rose-600 hover:bg-rose-50 transition-colors">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>@if (! empty($withText))<span>Remove</span>@endif
        </button>
    </form>
@endunless
