<x-app-layout>
    <div class="max-w-4xl mx-auto py-4 space-y-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">My Hours</h1>

        @include('partials.time-clock-card')

        @include('partials.time-clock-period', ['hoursRoute' => 'pages.time-clock.my-hours'])
    </div>
</x-app-layout>
