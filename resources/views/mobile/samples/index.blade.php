{{-- resources/views/mobile/samples/index.blade.php — Samples home: what's out, check out, return --}}
<x-mobile-layout title="Samples">

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3">
            <span class="text-sm font-medium text-green-800">{{ session('success') }}</span>
        </div>
    @endif

    @can('manage sample checkouts')
        <div class="grid grid-cols-2 gap-3">
            <a href="{{ route('mobile.samples.checkout.new') }}"
               class="flex flex-col items-center justify-center gap-2 rounded-2xl bg-amber-600 px-3 py-5 text-white shadow-sm">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                <span class="text-sm font-semibold">Check out samples</span>
            </a>
            <a href="{{ route('mobile.samples.return') }}"
               class="flex flex-col items-center justify-center gap-2 rounded-2xl bg-blue-600 px-3 py-5 text-white shadow-sm active:bg-blue-700">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                <span class="text-sm font-semibold">Return samples</span>
            </a>
        </div>
    @endcan

    <div class="flex items-center justify-between pt-1">
        <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Checked out ({{ $checkouts->count() }})</p>
        <a href="{{ route('mobile.samples.browse') }}" class="text-xs font-semibold text-blue-600">Browse all samples →</a>
    </div>

    @forelse ($checkouts as $c)
        <a href="{{ route('mobile.samples.checkouts.show', $c->number) }}"
           class="block rounded-xl border bg-white dark:bg-gray-800 shadow-sm px-4 py-3 active:bg-gray-50 {{ $c->overdue ? 'border-red-300' : 'border-gray-200 dark:border-gray-700' }}">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $c->first->borrower_name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 font-mono">{{ $c->number }}</p>
                </div>
                <div class="text-right shrink-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $c->overdue ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800' }}">
                        {{ $c->count }} out
                    </span>
                    @if ($c->due)
                        <p class="mt-1 text-xs {{ $c->overdue ? 'text-red-600 font-semibold' : 'text-gray-500 dark:text-gray-400' }}">
                            {{ $c->overdue ? 'Overdue · was due' : 'Due' }} {{ $c->due->format('M j') }}
                        </p>
                    @endif
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-600 dark:text-gray-300 truncate">
                {{ $c->lines->take(3)->map(fn ($l) => $l->sampleSet?->set_id ?? $l->sample?->sample_id ?? $l->manual_description)->filter()->join(', ') }}{{ $c->count > 3 ? ' +' . ($c->count - 3) . ' more' : '' }}
            </p>
        </a>
    @empty
        <div class="text-center py-10 text-gray-400 dark:text-gray-500">
            <p class="text-sm">Nothing is checked out right now.</p>
        </div>
    @endforelse

</x-mobile-layout>
