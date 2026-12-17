<x-mobile-layout :title="'Checkout ' . $checkoutNumber">

    @php
        $open     = $items->whereNull('returned_at');
        $returned = $items->whereNotNull('returned_at');
        $label    = function ($item) {
            if ($item->is_manual) return 'Manual entry';
            return $item->sampleSet ? $item->sampleSet->set_id . ' (Set)' : ($item->sample?->sample_id ?? '—');
        };
    @endphp

    {{-- Flash --}}
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3">
            <span class="text-sm font-medium text-green-800">{{ session('success') }}</span>
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">
            <span class="text-sm font-medium text-red-800">{{ session('error') }}</span>
        </div>
    @endif

    {{-- Who / when --}}
    <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm p-5 space-y-3">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400 mb-0.5">Sample checkout</p>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white font-mono">{{ $checkoutNumber }}</h1>
            </div>
            @if ($open->isEmpty())
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">All returned</span>
            @elseif ($first->is_overdue)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Overdue</span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">{{ $open->count() }} out</span>
            @endif
        </div>
        <div class="border-t border-gray-100 dark:border-gray-700 pt-3 space-y-1 text-sm">
            <p class="font-semibold text-gray-900 dark:text-white">{{ $first->borrower_name }}</p>
            @if ($first->customer_phone)
                <p><a href="tel:{{ $first->customer_phone }}" class="text-blue-600">{{ $first->customer_phone }}</a></p>
            @endif
            <p class="text-gray-500 dark:text-gray-400">
                Out {{ $first->checked_out_at?->format('M j, Y') }}
                @if ($first->due_back_at) · due back {{ $first->due_back_at->format('M j, Y') }} @endif
            </p>
        </div>
    </div>

    @if ($open->isNotEmpty())
        <form method="POST" action="{{ route('mobile.samples.checkouts.return', $checkoutNumber) }}"
              x-data="{ picked: [], total: {{ $open->count() }} }" class="space-y-4">
            @csrf

            <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Still out ({{ $open->count() }})</p>
                    <button type="button" class="text-xs font-semibold text-blue-600"
                            @click="picked = picked.length === total ? [] : {{ json_encode($open->pluck('id')->map(fn ($id) => (string) $id)->values()) }}"
                            x-text="picked.length === total ? 'Clear' : 'Tick all'">Tick all</button>
                </div>
                @foreach ($open as $item)
                    <label class="flex items-center gap-3 px-4 py-3 border-b last:border-b-0 border-gray-100 dark:border-gray-700 cursor-pointer">
                        <input type="checkbox" name="items[]" value="{{ $item->id }}" x-model="picked"
                               class="w-6 h-6 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white font-mono">{{ $label($item) }}</p>
                            <p class="text-sm text-gray-600 dark:text-gray-300 truncate">{{ $item->item_description }}</p>
                        </div>
                        @if (! $item->sampleSet && $item->qty_checked_out > 1)
                            <span class="text-xs text-gray-500">× {{ $item->qty_checked_out }}</span>
                        @endif
                    </label>
                @endforeach
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wide text-gray-400 mb-1.5">Return note (optional)</label>
                <input type="text" name="return_notes" maxlength="1000" placeholder="e.g. one board chipped"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
            </div>

            <button type="submit" name="mode" value="selected" :disabled="picked.length === 0"
                    :style="picked.length === 0 ? 'opacity:.5' : ''"
                    class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-white bg-blue-600 rounded-xl hover:bg-blue-700 shadow-sm">
                <span x-text="picked.length ? 'Return ' + picked.length + ' ticked' : 'Tick items to return some'">Return ticked</span>
            </button>

            <button type="submit" name="mode" value="all"
                    onclick="return confirm('Mark all {{ $open->count() }} as returned?')"
                    class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-blue-700 bg-white border-2 border-blue-600 rounded-xl dark:bg-gray-800 dark:text-blue-300">
                Return all {{ $open->count() }}
            </button>
        </form>
    @endif

    @if ($returned->isNotEmpty())
        <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm overflow-hidden">
            <p class="px-4 py-3 border-b border-gray-100 dark:border-gray-700 text-xs font-bold uppercase tracking-wide text-gray-400">Returned ({{ $returned->count() }})</p>
            @foreach ($returned as $item)
                <div class="flex items-center gap-3 px-4 py-3 border-b last:border-b-0 border-gray-100 dark:border-gray-700" style="opacity:.65">
                    <svg class="w-5 h-5 shrink-0" style="color:#16a34a" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white font-mono">{{ $label($item) }}</p>
                        <p class="text-sm text-gray-600 dark:text-gray-300 truncate">{{ $item->item_description }}</p>
                        @if ($item->return_notes)<p class="text-xs text-gray-500">“{{ $item->return_notes }}”</p>@endif
                    </div>
                    <span class="text-xs text-gray-500 whitespace-nowrap">{{ $item->returned_at->format('M j') }}</span>
                </div>
            @endforeach
        </div>
    @endif

</x-mobile-layout>
