<x-mobile-layout title="My Hours">
    <div class="flex items-center gap-2">
        <a href="{{ route('mobile.home') }}" class="text-sm text-blue-600 dark:text-blue-400">&larr; Home</a>
    </div>
    <h1 class="text-xl font-bold text-gray-900 dark:text-white">My Hours</h1>

    @include('partials.time-clock-card', ['mobile' => true])

    @include('partials.time-clock-period', ['hoursRoute' => 'mobile.time-clock.my-hours'])
</x-mobile-layout>
