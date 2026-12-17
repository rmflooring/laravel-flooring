{{-- Check out samples on the phone: scan labels (or search) into a list, pick who, save --}}
<x-mobile-layout title="Check out samples">

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 space-y-1">
            @foreach ($errors->all() as $e)
                <p class="text-sm font-medium text-red-800">{{ $e }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('mobile.samples.checkout.new.store') }}" x-data="mobileCheckout()"
          @qr-scanned="addCode($event.detail.text)" @submit="if (!cart.length) { $event.preventDefault(); note = 'Add at least one sample first.'; }"
          class="space-y-4">
        @csrf

        {{-- 1. What's going out --}}
        <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm p-4 space-y-3">
            <p class="text-xs font-bold uppercase tracking-wide text-gray-400">1. Samples going out</p>

            @include('mobile.samples.partials.qr-scanner', ['label' => 'Scan a sample label'])

            <div class="relative">
                <input type="text" x-model="q" @input.debounce.300ms="search()" placeholder="…or search sample ID, style, colour"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
                <div x-show="results.length" x-cloak @click.outside="results = []"
                     class="absolute z-20 mt-1 w-full max-h-72 overflow-y-auto rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-lg">
                    <template x-for="r in results" :key="r.cart_key">
                        <button type="button" @click="add(r); results = []; q = ''"
                                class="block w-full text-left px-4 py-2.5 border-b last:border-b-0 border-gray-100 dark:border-gray-700">
                            <span class="text-sm font-semibold font-mono text-gray-900 dark:text-white" x-text="r.display_id + (r.type === 'set' ? ' (Set)' : '')"></span>
                            <span class="block text-xs text-gray-500 truncate" x-text="[r.manufacturer, r.style_name].filter(Boolean).join(' ')"></span>
                        </button>
                    </template>
                </div>
            </div>

            <p x-show="note" x-cloak class="text-sm" :style="noteBad ? 'color:#b91c1c' : 'color:#15803d'" x-text="note"></p>

            <template x-for="(item, i) in cart" :key="item.cart_key">
                <div class="flex items-center gap-3 rounded-lg border border-gray-200 dark:border-gray-700 px-3 py-2">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold font-mono text-gray-900 dark:text-white" x-text="item.display_id + (item.type === 'set' ? ' (Set)' : '')"></p>
                        <p class="text-xs text-gray-500 truncate" x-text="[item.manufacturer, item.style_name].filter(Boolean).join(' ')"></p>
                    </div>
                    <template x-if="item.type === 'sample'">
                        <div class="flex items-center gap-1">
                            <input type="hidden" name="sample_ids[]" :value="item.id">
                            <input type="number" :name="'qty[' + item.id + ']'" x-model.number="item.qty" min="1" :max="item.available_qty"
                                   class="w-14 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm text-center">
                        </div>
                    </template>
                    <template x-if="item.type === 'set'">
                        <input type="hidden" name="set_ids[]" :value="item.id">
                    </template>
                    <button type="button" @click="cart.splice(i, 1)" class="p-1 text-gray-400" aria-label="Remove">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </template>
            <p x-show="!cart.length" class="text-sm text-gray-400">Nothing added yet.</p>
        </div>

        {{-- 2. Who's taking them --}}
        <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm p-4 space-y-3">
            <p class="text-xs font-bold uppercase tracking-wide text-gray-400">2. Who's taking them</p>
            <input type="hidden" name="checkout_type" :value="type">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="type = 'customer'" class="rounded-lg border-2 py-2 text-sm font-semibold"
                        :style="type === 'customer' ? 'border-color:#d97706;background:#fffbeb;color:#92400e' : ''">Customer</button>
                <button type="button" @click="type = 'staff'" class="rounded-lg border-2 py-2 text-sm font-semibold"
                        :style="type === 'staff' ? 'border-color:#d97706;background:#fffbeb;color:#92400e' : ''">Staff</button>
            </div>

            <div x-show="type === 'customer'" class="space-y-2">
                <input type="hidden" name="customer_id" :value="customerId">
                <div class="relative">
                    <input type="text" x-model="custQ" @input.debounce.300ms="searchCustomers()" placeholder="Find an existing customer (optional)"
                           class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
                    <div x-show="custResults.length" x-cloak @click.outside="custResults = []"
                         class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-lg">
                        <template x-for="c in custResults" :key="c.id">
                            <button type="button" @click="pickCustomer(c)" class="block w-full text-left px-4 py-2.5 border-b last:border-b-0 border-gray-100 dark:border-gray-700">
                                <span class="text-sm font-semibold text-gray-900 dark:text-white" x-text="c.label"></span>
                                <span class="block text-xs text-gray-500" x-text="c.phone || ''"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <p x-show="customerId" x-cloak class="text-xs text-gray-500">Linked to an existing customer. <button type="button" class="text-blue-600 font-semibold" @click="customerId = ''">Unlink</button></p>
                <input type="text" name="customer_name" x-model="name" placeholder="Name *" value="{{ old('customer_name') }}"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
                <input type="tel" name="customer_phone" x-model="phone" placeholder="Phone" value="{{ old('customer_phone') }}"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
                <input type="email" name="customer_email" x-model="email" placeholder="Email" value="{{ old('customer_email') }}"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
            </div>

            <div x-show="type === 'staff'" x-cloak class="space-y-2">
                <select name="user_id" :disabled="type !== 'staff'" class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
                    @foreach ($staffUsers as $u)
                        <option value="{{ $u->id }}" @selected(old('user_id', auth()->id()) == $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="destination" placeholder="Where are they going? (optional)" value="{{ old('destination') }}"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
            </div>

            <div>
                <label class="block text-xs text-gray-500 mb-1">Due back</label>
                <input type="date" name="due_back_at" min="{{ now()->toDateString() }}"
                       value="{{ old('due_back_at', now()->addDays($defaultDays)->toDateString()) }}"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
            </div>
            <p class="text-xs text-gray-400">To hold a card as security, add it from the checkout on the computer afterwards.</p>
        </div>

        <button type="submit"
                class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-white bg-amber-600 rounded-xl hover:bg-amber-700 shadow-sm">
            <span x-text="cart.length ? 'Check out ' + cart.length + (cart.length === 1 ? ' item' : ' items') : 'Check out'">Check out</span>
        </button>
    </form>

    <script>
        function mobileCheckout() {
            return {
                cart: [], q: '', results: [], note: '', noteBad: false,
                type: @json(old('checkout_type', 'customer')),
                customerId: @json(old('customer_id', '')), custQ: '', custResults: [],
                name: @json(old('customer_name', '')), phone: @json(old('customer_phone', '')), email: @json(old('customer_email', '')),
                add(item) {
                    if (this.cart.some(c => c.cart_key === item.cart_key)) { this.say(item.display_id + ' is already on the list.', true); return; }
                    this.cart.push({ ...item, qty: 1 });
                    this.say(item.display_id + ' added.', false);
                },
                say(msg, bad) { this.note = msg; this.noteBad = bad; },
                async addCode(text) {
                    const r = await fetch(@json(route('mobile.samples.checkout.lookup')) + '?code=' + encodeURIComponent(text), { headers: { Accept: 'application/json' } });
                    const data = await r.json().catch(() => ({ error: 'Couldn\'t read that code.' }));
                    if (!r.ok) { this.say(data.error || 'Couldn\'t add that.', true); return; }
                    this.add(data);
                },
                async search() {
                    if (this.q.trim().length < 2) { this.results = []; return; }
                    const r = await fetch(@json(route('mobile.samples.checkout.search')) + '?q=' + encodeURIComponent(this.q), { headers: { Accept: 'application/json' } });
                    this.results = r.ok ? await r.json() : [];
                },
                async searchCustomers() {
                    if (this.custQ.trim().length < 2) { this.custResults = []; return; }
                    const r = await fetch(@json(route('mobile.samples.checkout.customers')) + '?q=' + encodeURIComponent(this.custQ), { headers: { Accept: 'application/json' } });
                    this.custResults = r.ok ? await r.json() : [];
                },
                pickCustomer(c) {
                    this.customerId = c.id; this.name = c.label; this.phone = c.phone || ''; this.email = c.email || '';
                    this.custResults = []; this.custQ = '';
                },
            };
        }
    </script>
</x-mobile-layout>
