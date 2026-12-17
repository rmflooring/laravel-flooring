{{-- Return samples: scan the receipt or a sample label, or type the checkout number --}}
<x-mobile-layout title="Return samples">

    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">
            <span class="text-sm font-medium text-red-800">{{ session('error') }}</span>
        </div>
    @endif

    <form x-data method="GET" action="{{ route('mobile.samples.return.find') }}" x-ref="form"
          @qr-scanned="$refs.code.value = $event.detail.text; $refs.form.submit()"
          class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm p-5 space-y-4">
        <div>
            <h1 class="text-lg font-bold text-gray-900 dark:text-white">Return samples</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">Scan the QR code on the customer's receipt, or on any sample label in the bag.</p>
        </div>

        @include('mobile.samples.partials.qr-scanner', ['label' => 'Scan receipt or sample'])

        <div class="flex items-center gap-3 text-xs text-gray-400"><span class="flex-1 border-t border-gray-200 dark:border-gray-700"></span>or type it<span class="flex-1 border-t border-gray-200 dark:border-gray-700"></span></div>

        <div class="flex gap-2">
            <input x-ref="code" type="text" name="code" required autocapitalize="characters" placeholder="CO-0012 or SMP-0001"
                   class="flex-1 rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm">
            <button type="submit" class="px-4 rounded-xl bg-blue-600 text-white text-sm font-semibold">Find</button>
        </div>
    </form>

    <a href="{{ route('mobile.samples.index') }}" class="block text-center text-sm font-semibold text-blue-600">Or pick from what's checked out →</a>

</x-mobile-layout>
