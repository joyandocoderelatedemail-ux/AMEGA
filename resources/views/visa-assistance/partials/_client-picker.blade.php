{{--
    Search the registered clients and pick one: dispatches "client-picked" with the client (name, contact and their
    passport details). Used for the people of a group E-Visa. Expects $pickerId (unique on the page).
--}}
<div class="relative" @click.outside="open = false" @keydown.escape.stop="open = false"
     x-data="{
        term: '', found: [], open: false, loading: false, searched: false, failed: false, request: 0,
        async search() {
            const term = this.term.trim(), id = ++this.request;
            this.failed = false;
            if (term.length < 2) { this.found = []; this.searched = false; this.loading = false; return; }
            this.loading = true;
            try {
                const response = await fetch(@js(route('visa.lookup', ['service' => 'e_visa'])) + '&q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (! response.ok || response.redirected) throw new Error();
                const data = await response.json();
                if (id !== this.request) return;
                this.found = data.clients || [];
            } catch (e) {
                if (id !== this.request) return;
                this.found = [];
                this.failed = true;
            } finally {
                if (id === this.request) { this.loading = false; this.searched = true; this.open = true; }
            }
        },
        pick(client) { this.$dispatch('client-picked', client); this.request++; this.term = ''; this.found = []; this.searched = false; this.open = false; },
     }">
    <label for="{{ $pickerId }}" class="block text-[10px] font-bold uppercase tracking-wider text-dark/50 mb-1">Search clients</label>
    <i data-lucide="search" class="w-4 h-4 text-dark/40 absolute left-3.5 bottom-3.5 pointer-events-none" aria-hidden="true"></i>
    <input id="{{ $pickerId }}" type="search" x-model="term" @input.debounce.250ms="search()" @focus="open = searched" @keydown.enter.prevent="if (found.length) pick(found[0])"
           autocomplete="off" placeholder="Name, passport, email or phone"
           class="w-full h-11 pl-10 pr-3.5 rounded-xl bg-white border border-gray-200 text-dark text-sm placeholder:text-dark/40 focus:outline-none focus:ring-2 focus:ring-primary">
    <div x-show="open && searched" x-cloak class="absolute left-0 right-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-xl bg-white border border-gray-200 shadow-lg">
        <template x-for="client in found" :key="client.id">
            <button type="button" @click="pick(client)" class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50 border-b border-gray-100 last:border-b-0">
                <span class="min-w-0">
                    <span class="block text-sm font-bold text-dark truncate" x-text="client.name"></span>
                    <span class="block text-xs text-dark/50 truncate" x-text="[client.passport ? 'Passport ' + client.passport : null, client.email, client.phone].filter(Boolean).join(' · ') || 'No contact on file'"></span>
                </span>
                <span class="shrink-0 text-xs font-bold text-primary">Add</span>
            </button>
        </template>
        <p x-show="! found.length && ! failed" class="px-4 py-3 text-xs text-dark/60">No client matches. Type their details by hand instead.</p>
        <p x-show="failed" class="px-4 py-3 text-xs text-rose-600">The search did not work. Try again, or type their details by hand.</p>
    </div>
</div>
