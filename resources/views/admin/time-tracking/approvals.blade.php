<x-app-layout>
    @php $hm = fn ($m) => \App\Services\TimeClockService::hm((int) $m); @endphp
    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Time Approvals</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Time outside an employee's schedule and all overtime count only once approved. Approve extra time first: approving it can create overtime.
                    </p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('admin.time-tracking.timesheets') }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Timesheets</a>
                    <a href="{{ route('admin.time-tracking.index') }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Back</a>
                </div>
            </div>

            {{-- Forgotten clock-outs --}}
            @if ($autoClosed->isNotEmpty())
                <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-6 dark:bg-gray-800 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white">Forgotten clock-outs ({{ $autoClosed->count() }})</h2>
                    <p class="text-sm text-gray-500 mb-3">The system closed these at the scheduled end (or at the clock-in time when not scheduled). Fix the time, or keep it.</p>
                    <div class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($autoClosed as $entry)
                            <div class="py-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                                <div>
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $entry->employee->full_name }}</span>
                                    · {{ $entry->work_date->format('D M j') }} · {{ $entry->clock_in_at->format('g:i A') }} – {{ $entry->clock_out_at->format('g:i A') }}
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$entry->employee, 'date' => $entry->work_date->toDateString()]) }}" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Fix the time</a>
                                    <form method="POST" action="{{ route('admin.time-tracking.entries.confirm-auto-closed', $entry) }}">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background:#2563eb;">Keep as is</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Extra time --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-6 dark:bg-gray-800 dark:border-gray-700">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white mb-3">Extra time ({{ $extra->count() }})</h2>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($extra as $entry)
                        <div class="py-3 text-sm space-y-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <div>
                                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$entry->employee, 'date' => $entry->work_date->toDateString()]) }}" class="font-medium text-gray-900 dark:text-white hover:underline">{{ $entry->employee->full_name }}</a>
                                    · {{ $entry->work_date->format('D M j') }}
                                </div>
                                <div class="text-xs text-gray-500">
                                    Clocked {{ $entry->clock_in_at->format('g:i A') }} – {{ $entry->clock_out_at->format('g:i A') }}
                                    · @if ($entry->sched_start) scheduled {{ $entry->sched_start->format('g:i A') }} – {{ $entry->sched_end->format('g:i A') }} @else not scheduled @endif
                                    · counted {{ $hm($entry->counted_minutes) }}
                                    · <strong style="color:#b45309;">{{ $hm($entry->extra_minutes) }} extra</strong>
                                    @if ($entry->auto_closed) · <span style="color:#b91c1c;">forgot to clock out</span> @endif
                                </div>
                            </div>
                            @include('admin.time-tracking.partials.review-extra', ['entry' => $entry])
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">Nothing waiting.</p>
                    @endforelse
                </div>
            </div>

            {{-- Overtime --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-6 dark:bg-gray-800 dark:border-gray-700">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white mb-1">Overtime ({{ $overtime->count() }})</h2>
                <p class="text-sm text-gray-500 mb-3">BC rules: over 8 hours a day or 40 a week at 1.5×, over 12 hours a day at 2×. From the current and the two previous pay periods.</p>
                <div class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($overtime as $item)
                        @php $employee = $item['employee']; $day = $item['day']; @endphp
                        <div class="py-3 text-sm space-y-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <div>
                                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$employee, 'date' => $day['date']->toDateString()]) }}" class="font-medium text-gray-900 dark:text-white hover:underline">{{ $employee->full_name }}</a>
                                    · {{ $day['date']->format('D M j') }}
                                </div>
                                <div class="text-xs text-gray-500">
                                    Worked {{ $hm($day['worked']) }} · <strong style="color:#b45309;">{{ $hm($day['ot_pending']) }} overtime waiting</strong>
                                    @if ($day['ot_decision']) · earlier decision: {{ $hm($day['ot_approved']) }} approved @endif
                                </div>
                            </div>
                            @include('admin.time-tracking.partials.review-overtime', ['employee' => $employee, 'day' => $day])
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">Nothing waiting.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
