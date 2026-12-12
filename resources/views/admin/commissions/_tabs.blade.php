{{-- The two Agent Commissions pages: the transactions to add a commission to, and what each agent earned. --}}
<nav class="flex flex-wrap gap-2" aria-label="Agent commissions">
    @foreach (['admin.commissions.transactions' => ['Transactions', 'list-checks'], 'admin.commissions.index' => ['What agents earned', 'badge-dollar-sign']] as $route => [$text, $icon])
        @php $current = request()->routeIs($route); @endphp
        <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border {{ $current ? 'bg-navy-700 border-navy-700 text-white' : 'bg-white border-gray-200 text-dark/70 hover:text-dark hover:bg-gray-50' }}">
            <i data-lucide="{{ $icon }}" class="w-4 h-4"></i> {{ $text }}
        </a>
    @endforeach
</nav>
