<x-app-layout>
    <div class="py-6">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @php
                $first         = $items->first();
                $openItems     = $items->filter(fn ($i) => $i->returned_at === null);
                $allReturned   = $openItems->isEmpty();
                $anyOverdue    = $openItems->contains(fn ($i) => $i->is_overdue);
            @endphp

            {{-- Header --}}
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white font-mono">{{ $checkoutNumber }}</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        Checked out to <span class="font-medium text-gray-700 dark:text-gray-300">{{ $first->borrower_name }}</span>
                        on {{ $first->checked_out_at?->format('M j, Y') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @can('manage sample checkouts')
                        <a href="{{ route('pages.samples.checkout.form', ['add_to' => $checkoutNumber]) }}"
                           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">
                            + Add Items
                        </a>
                    @endcan
                    <a href="{{ route('pages.samples.checkouts.receipt', $checkoutNumber) }}" target="_blank"
                       class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"/>
                        </svg>
                        Print Receipt
                    </a>
                    <a href="{{ route('pages.samples.checkouts.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                        ← All Checkouts
                    </a>
                </div>
            </div>

            @if (session('success'))
                <div class="p-4 text-sm text-green-800 rounded-lg bg-green-50 border border-green-200">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="p-4 text-sm text-red-800 rounded-lg bg-red-50 border border-red-200">{{ session('error') }}</div>
            @endif

            {{-- Summary --}}
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm p-6">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                    <div>
                        <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Type</div>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $first->checkout_type === 'staff' ? 'bg-purple-100 text-purple-700' : 'bg-green-100 text-green-700' }}">
                            {{ ucfirst($first->checkout_type) }}
                        </span>
                    </div>
                    <div>
                        <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Due Back</div>
                        <div class="{{ $anyOverdue ? 'text-red-600 font-semibold' : 'text-gray-900 dark:text-white' }}">
                            {{ $first->due_back_at?->format('M j, Y') ?? '—' }}
                            @if ($anyOverdue) <span class="text-xs font-normal">(overdue)</span> @endif
                        </div>
                    </div>
                    @if ($first->checkout_type === 'customer')
                        <div>
                            <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Phone</div>
                            <div class="text-gray-900 dark:text-white">{{ $first->customer_phone ?: '—' }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Email</div>
                            <div class="text-gray-900 dark:text-white">{{ $first->customer_email ?: '—' }}</div>
                        </div>
                    @else
                        <div class="sm:col-span-2">
                            <div class="text-xs text-gray-400 uppercase tracking-wide mb-1">Destination / Notes</div>
                            <div class="text-gray-900 dark:text-white">{{ $first->destination ?: '—' }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Card held as security --}}
            @php
                $isAdmin    = auth()->user()?->hasRole(['admin', 'Admin', 'administrator']);
                $canManage  = auth()->user()?->can('manage sample checkouts');
                $lastPurge  = $cardEvents->firstWhere('action', 'purged');
                $actionText = [
                    'added' => 'Card added', 'replaced' => 'Card replaced', 'viewed' => 'Full card viewed',
                    'view_denied' => 'View attempt — wrong password', 'removed' => 'Card deleted',
                    'purged' => 'Card deleted automatically (all items returned)',
                ];
            @endphp
            @if ($card || $first->checkout_type === 'customer' || $cardEvents->isNotEmpty())
                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm"
                     x-data="cardPanel()">
                    <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Card on File</h2>
                        @if ($cardEvents->isNotEmpty())
                            <button type="button" @click="showLog = ! showLog" class="text-xs text-blue-600 hover:underline dark:text-blue-400"
                                    x-text="showLog ? 'Hide history' : 'History'"></button>
                        @endif
                    </div>

                    <div class="p-6 space-y-4">
                        @if ($card)
                            <div class="flex flex-wrap items-center justify-between gap-4">
                                <div>
                                    <div class="text-lg font-mono font-semibold text-gray-900 dark:text-white">{{ $card->masked }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        Added {{ $card->updated_at?->format('M j, Y g:i A') }}@if ($card->enteredBy) by {{ $card->enteredBy->name }}@endif
                                        · deleted automatically once everything is returned
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($isAdmin)
                                        <button type="button" x-show="! revealed && ! asking" @click="asking = true; $nextTick(() => $refs.pw.focus())"
                                                class="text-sm font-medium text-gray-700 bg-white border border-gray-300 px-3 py-1.5 rounded-lg hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                                            Show Card
                                        </button>
                                    @endif
                                    @if ($canManage && ! $allReturned)
                                        <button type="button" @click="replacing = ! replacing"
                                                class="text-sm font-medium text-gray-700 bg-white border border-gray-300 px-3 py-1.5 rounded-lg hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">
                                            Replace
                                        </button>
                                    @endif
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('pages.samples.checkouts.card.remove', $checkoutNumber) }}"
                                              onsubmit="return confirm('Delete this card from Floor Manager? This cannot be undone.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-medium text-red-700 bg-red-50 border border-red-200 px-3 py-1.5 rounded-lg hover:bg-red-100">
                                                Delete
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            @if ($isAdmin)
                                {{-- Password prompt --}}
                                <form x-show="asking" x-cloak @submit.prevent="reveal()" class="flex flex-wrap items-end gap-3 rounded-lg bg-gray-50 dark:bg-gray-700/50 p-4">
                                    <div class="flex-1" style="min-width:14rem">
                                        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Enter your password to view the card</label>
                                        <input type="password" x-ref="pw" x-model="password" autocomplete="current-password"
                                               class="bg-white border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:text-white dark:border-gray-600">
                                        <p x-show="error" x-text="error" class="mt-1 text-xs text-red-600"></p>
                                    </div>
                                    <button type="submit" :disabled="busy || ! password"
                                            class="px-4 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 disabled:opacity-50">
                                        <span x-text="busy ? 'Checking…' : 'View'"></span>
                                    </button>
                                    <button type="button" @click="cancel()" class="px-4 py-2.5 text-sm font-medium text-gray-600 hover:underline">Cancel</button>
                                </form>

                                {{-- Revealed card (hidden again automatically) --}}
                                <div x-show="revealed" x-cloak class="rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 p-4">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                                        <div>
                                            <div class="text-xs text-gray-500 uppercase tracking-wide mb-1">Card Number</div>
                                            <div class="font-mono text-base font-semibold text-gray-900 dark:text-white" x-text="card.number"></div>
                                        </div>
                                        <div>
                                            <div class="text-xs text-gray-500 uppercase tracking-wide mb-1">Expiry</div>
                                            <div class="font-mono text-base font-semibold text-gray-900 dark:text-white" x-text="card.expiry"></div>
                                        </div>
                                        <div>
                                            <div class="text-xs text-gray-500 uppercase tracking-wide mb-1">Name on Card</div>
                                            <div class="text-base font-semibold text-gray-900 dark:text-white" x-text="card.name"></div>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex items-center justify-between text-xs text-amber-800 dark:text-amber-300">
                                        <span>Hides in <span x-text="countdown"></span>s. This view has been logged.</span>
                                        <button type="button" @click="hide()" class="font-medium hover:underline">Hide now</button>
                                    </div>
                                </div>
                            @endif
                        @elseif ($allReturned)
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                @if ($lastPurge)
                                    Everything was returned, so the card was deleted on {{ $lastPurge->created_at->format('M j, Y') }}.
                                @else
                                    No card on file. Everything on this checkout has been returned.
                                @endif
                            </p>
                        @else
                            <p class="text-sm text-gray-500 dark:text-gray-400">No card on file for this checkout.</p>
                        @endif

                        {{-- Add / replace --}}
                        @if ($canManage && ! $allReturned)
                            @if ($cardVaultReady)
                                <form method="POST" action="{{ route('pages.samples.checkouts.card.store', $checkoutNumber) }}"
                                      x-show="{{ $card ? 'replacing' : 'true' }}" @if ($card) x-cloak @endif
                                      class="space-y-3 {{ $card ? 'border-t border-gray-100 dark:border-gray-700 pt-4' : '' }}">
                                    @csrf
                                    @include('pages.samples.partials.card-fields')
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-xs text-gray-500 dark:text-gray-400">Stored encrypted. Don't record the CVC.</p>
                                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">
                                            {{ $card ? 'Replace Card' : 'Save Card' }}
                                        </button>
                                    </div>
                                </form>
                            @else
                                <p class="text-sm text-gray-500 bg-gray-50 dark:bg-gray-700 rounded-lg px-3 py-2">
                                    Card storage isn't set up on this server yet (an admin needs to add CARD_ENCRYPTION_KEY).
                                </p>
                            @endif
                        @endif

                        {{-- History (no card data beyond the last 4) --}}
                        @if ($cardEvents->isNotEmpty())
                            <ul x-show="showLog" x-cloak class="border-t border-gray-100 dark:border-gray-700 pt-3 space-y-1 text-xs text-gray-500 dark:text-gray-400">
                                @foreach ($cardEvents as $event)
                                    <li>
                                        {{ $event->created_at?->format('M j, Y g:i A') }} —
                                        {{ $actionText[$event->action] ?? $event->action }}
                                        @if ($event->card_last_four) (•••• {{ $event->card_last_four }}) @endif
                                        @if ($event->user) by {{ $event->user->name }} @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <script>
                    function cardPanel() {
                        return {
                            showLog: false, asking: false, replacing: {{ $errors->hasAny(['card_number', 'card_expiry', 'card_name']) ? 'true' : 'false' }},
                            password: '', busy: false, error: '',
                            revealed: false, card: { number: '', expiry: '', name: '' }, countdown: 0, timer: null,

                            async reveal() {
                                this.busy = true; this.error = '';
                                try {
                                    const res = await fetch(@js(route('pages.samples.checkouts.card.reveal', $checkoutNumber)), {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                                        body: JSON.stringify({ password: this.password }),
                                    });
                                    const data = await res.json().catch(() => ({}));
                                    this.password = '';
                                    if (! res.ok) {
                                        this.error = res.status === 429 ? 'Too many attempts. Wait a minute and try again.' : (data.message || 'Could not show the card.');
                                        return;
                                    }
                                    this.card = { number: (data.number || '').replace(/(.{4})/g, '$1 ').trim(), expiry: data.expiry, name: data.name };
                                    this.asking = false; this.revealed = true; this.countdown = 60;
                                    this.timer = setInterval(() => { if (--this.countdown <= 0) this.hide(); }, 1000);
                                } catch (e) {
                                    this.error = 'Could not reach the server.';
                                } finally {
                                    this.busy = false;
                                }
                            },
                            hide() {
                                clearInterval(this.timer);
                                this.revealed = false;
                                this.card = { number: '', expiry: '', name: '' };
                            },
                            cancel() { this.asking = false; this.password = ''; this.error = ''; },
                        };
                    }
                </script>
            @endif

            {{-- Items --}}
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">
                        Items
                        <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                            {{ $items->count() }}
                        </span>
                    </h2>
                    @can('manage sample checkouts')
                        @if (! $allReturned)
                            <form method="POST" action="{{ route('pages.samples.checkouts.return-all', $checkoutNumber) }}"
                                  onsubmit="return confirm('Mark every sample in this checkout as returned?')">
                                @csrf
                                <button type="submit"
                                        class="text-sm font-medium text-green-700 bg-green-50 px-3 py-1.5 rounded-lg hover:bg-green-100 border border-green-200">
                                    Return All
                                </button>
                            </form>
                        @endif
                    @endcan
                </div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs uppercase text-gray-500 bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                            <th class="px-6 py-2 text-left">Sample</th>
                            <th class="px-6 py-2 text-left">Style</th>
                            <th class="px-6 py-2 text-right">Qty</th>
                            <th class="px-6 py-2 text-left">Status</th>
                            <th class="px-6 py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($items as $item)
                            @php
                                $style        = $item->sample?->productStyle;
                                $manufacturer = $item->sampleSet ? $item->sampleSet->productLine?->manufacturer : $style?->productLine?->manufacturer;
                                $styleName    = $item->sampleSet ? $item->sampleSet->name : $style?->name;
                            @endphp
                            <tr class="{{ $item->is_overdue ? 'bg-red-50 dark:bg-red-900/10' : '' }}">
                                <td class="px-6 py-3 font-medium text-gray-900 dark:text-white">
                                    @if ($item->sample)
                                        <a href="{{ route('pages.samples.show', $item->sample) }}" class="hover:underline">{{ $item->sample->sample_id }}</a>
                                    @elseif ($item->sampleSet)
                                        <a href="{{ route('pages.sample-sets.show', $item->sampleSet) }}" class="hover:underline">{{ $item->sampleSet->set_id }}</a>
                                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-indigo-100 text-indigo-700">SET</span>
                                    @elseif ($item->is_manual)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 text-amber-800"
                                              title="Typed in at checkout — this sample hasn't been entered into the system yet">NOT IN SYSTEM</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-gray-600 dark:text-gray-400">
                                    @if ($item->is_manual)
                                        <span class="text-gray-900 dark:text-white">{{ $item->manual_description }}</span>
                                        @if ($item->manual_details)<div class="text-xs">{{ $item->manual_details }}</div>@endif
                                    @else
                                        {{ $manufacturer }} {{ $styleName }}
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-right">{{ $item->sampleSet ? '—' : $item->qty_checked_out }}</td>
                                <td class="px-6 py-3">
                                    @if ($item->returned_at)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-700">
                                            Returned {{ $item->returned_at->format('M j') }}
                                        </span>
                                    @elseif ($item->is_overdue)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700">
                                            Overdue {{ $item->days_overdue }}d
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">
                                            Out
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-right">
                                    @can('manage sample checkouts')
                                        @if (! $item->returned_at && $item->sample)
                                            <form method="POST" action="{{ route('pages.samples.checkouts.return', [$item->sample, $item]) }}"
                                                  onsubmit="return confirm('Mark this sample as returned?')">
                                                @csrf
                                                <button type="submit" class="text-xs px-3 py-1.5 font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100 border border-green-200">
                                                    Mark Returned
                                                </button>
                                            </form>
                                        @elseif (! $item->returned_at && $item->is_manual)
                                            <form method="POST" action="{{ route('pages.samples.checkouts.return-manual', $item) }}"
                                                  onsubmit="return confirm('Mark this item as returned?')">
                                                @csrf
                                                <button type="submit" class="text-xs px-3 py-1.5 font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100 border border-green-200">
                                                    Mark Returned
                                                </button>
                                            </form>
                                        @elseif (! $item->returned_at && $item->sampleSet)
                                            <form method="POST" action="{{ route('pages.sample-sets.checkouts.return', [$item->sampleSet, $item]) }}"
                                                  onsubmit="return confirm('Mark this set as returned?')">
                                                @csrf
                                                <button type="submit" class="text-xs px-3 py-1.5 font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100 border border-green-200">
                                                    Mark Returned
                                                </button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</x-app-layout>
