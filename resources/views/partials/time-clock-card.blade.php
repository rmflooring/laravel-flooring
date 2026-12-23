{{-- Clock In / Clock Out card. Renders nothing for people who don't track time.
     $mobile = true on the mobile app (it posts to the mobile routes and shows its own messages). --}}
@php
    $tcService  = app(\App\Services\TimeClockService::class);
    $tcEmployee = $tcService->employeeFor(auth()->user());
    $tcMobile   = $mobile ?? false;
@endphp
@if ($tcEmployee)
    @php
        $tcOpen  = $tcService->openEntry($tcEmployee);
        $tcCalc  = $tcOpen ? $tcService->calculate($tcOpen) : null;
        $tcToday = $tcService->scheduleFor($tcEmployee, now());
        $tcIn    = route($tcMobile ? 'mobile.time-clock.in' : 'pages.time-clock.in');
        $tcOut   = route($tcMobile ? 'mobile.time-clock.out' : 'pages.time-clock.out');
        $tcHours = route($tcMobile ? 'mobile.time-clock.my-hours' : 'pages.time-clock.my-hours');
    @endphp

    @if ($tcMobile)
        @if (session('success'))
            <div class="rounded-xl border px-4 py-3 text-sm" style="background:#f0fdf4;border-color:#86efac;color:#166534;">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border px-4 py-3 text-sm" style="background:#fef2f2;border-color:#fca5a5;color:#991b1b;">{{ session('error') }}</div>
        @endif
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 px-5 py-4 shadow-sm">
        <div class="flex items-center justify-between gap-4">
            <div class="min-w-0">
                @if ($tcOpen)
                    <p class="text-sm font-semibold" style="color:#15803d;">
                        <span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:#16a34a;margin-right:6px;"></span>Clocked in
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Since {{ $tcOpen->clock_in_at->format($tcOpen->work_date->isToday() ? 'g:i A' : 'D M j, g:i A') }}
                        @if ($tcCalc['rounded_start']->ne($tcOpen->clock_in_at)) (counts from {{ $tcCalc['rounded_start']->format('g:i A') }}) @endif
                        · {{ \App\Services\TimeClockService::hm($tcCalc['counted'] + $tcCalc['extra']) }} so far
                    </p>
                    @unless ($tcOpen->work_date->isToday())
                        <p class="text-xs mt-1" style="color:#b45309;">You were still clocked in from {{ $tcOpen->work_date->format('l') }}. Clock out, and tell your manager the right time.</p>
                    @endunless
                @else
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">Not clocked in</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        @if ($tcToday)
                            Today: {{ $tcToday['start']->format('g:i A') }} – {{ $tcToday['end']->format('g:i A') }}
                        @else
                            Not scheduled today. Any time worked needs admin approval.
                        @endif
                    </p>
                @endif
                <a href="{{ $tcHours }}" class="text-xs text-blue-600 dark:text-blue-400 hover:underline mt-1 inline-block">My hours</a>
            </div>

            @if ($tcOpen)
                <form method="POST" action="{{ $tcOut }}" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <button type="submit" class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm" style="background:#dc2626;">Clock Out</button>
                </form>
            @else
                <form method="POST" action="{{ $tcIn }}" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <button type="submit" class="rounded-xl px-5 py-3 text-sm font-bold text-white shadow-sm" style="background:#16a34a;">Clock In</button>
                </form>
            @endif
        </div>
    </div>
@endif
