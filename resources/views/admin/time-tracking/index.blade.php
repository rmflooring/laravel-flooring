<x-app-layout>
    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Time Tracking</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Choose who clocks in, set their approved schedules, and how time is counted.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.time-tracking.approvals') }}"
                       class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                        Approvals
                        @if ($pending['total'] > 0)
                            <span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" style="background:#dc2626;">{{ $pending['total'] }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.time-tracking.timesheets') }}"
                       class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                        Timesheets
                    </a>
                    <a href="{{ route('admin.settings') }}"
                       class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                        Back
                    </a>
                </div>
            </div>

            @if ($pending['total'] > 0)
                <a href="{{ route('admin.time-tracking.approvals') }}" class="block rounded-lg border px-4 py-3 text-sm" style="background:#fffbeb;border-color:#fcd34d;color:#92400e;">
                    Waiting for you:
                    @if ($pending['extra']) {{ $pending['extra'] }} shift(s) with extra time @endif
                    @if ($pending['overtime']) · {{ $pending['overtime'] }} day(s) of overtime @endif
                    @if ($pending['auto']) · {{ $pending['auto'] }} forgotten clock-out(s) @endif
                    — review now &rarr;
                </a>
            @endif

            {{-- Settings --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700 p-6">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white mb-4">Settings</h2>
                <form method="POST" action="{{ route('admin.time-tracking.settings') }}">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Breaks</label>
                            <select name="time_break_paid" class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                <option value="0" @selected(old('time_break_paid', $settings['time_break_paid']) === '0')>Unpaid: taken off the day</option>
                                <option value="1" @selected(old('time_break_paid', $settings['time_break_paid']) === '1')>Paid: not taken off</option>
                            </select>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Each day's break length is set in the employee's schedule. An unpaid break comes off when they worked more than 5 hours that day.</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">A pay period end date</label>
                            <input type="date" name="time_pay_period_end" value="{{ old('time_pay_period_end', $settings['time_pay_period_end']) }}"
                                   class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Pay periods are every two weeks from this date. Current period:
                                <strong>{{ $period['start']->format('M j') }} – {{ $period['end']->format('M j, Y') }}</strong>.
                            </p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Rounding window (minutes)</label>
                            <input type="number" min="0" max="30" name="time_rounding_minutes" value="{{ old('time_rounding_minutes', $settings['time_rounding_minutes']) }}"
                                   class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">A clock-in or clock-out this close to the scheduled start or end counts as on time. Time outside the schedule needs admin approval.</p>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end">
                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">Save settings</button>
                    </div>
                </form>
            </div>

            {{-- Employees --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
                <div class="p-6 pb-3">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white">Employees</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Only employees with time tracking on see the Clock In button. Link each one to the login they use.
                        Add people under <a href="{{ route('admin.employees.index') }}" class="text-blue-600 hover:underline">People → Employees</a>.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left text-gray-600 dark:text-gray-300">
                        <thead class="text-xs uppercase bg-gray-50 text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                            <tr>
                                <th class="px-6 py-3">Employee</th>
                                <th class="px-6 py-3">Login</th>
                                <th class="px-6 py-3">Tracks time</th>
                                <th class="px-6 py-3">Schedule</th>
                                <th class="px-6 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($employees as $employee)
                                <tr class="border-t border-gray-100 dark:border-gray-700 align-top">
                                    <td class="px-6 py-4">
                                        <div class="font-medium text-gray-900 dark:text-white">{{ $employee->full_name }}</div>
                                        <div class="text-xs text-gray-500">{{ $employee->job_title }}@if($employee->status !== 'active') · {{ ucfirst($employee->status) }}@endif</div>
                                    </td>
                                    <td class="px-6 py-4" colspan="2">
                                        <form method="POST" action="{{ route('admin.time-tracking.employee', $employee) }}" class="flex flex-wrap items-center gap-3">
                                            @csrf
                                            @method('PUT')
                                            <select name="user_id" class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="min-width:200px">
                                                <option value="">— No login —</option>
                                                @foreach($users as $user)
                                                    <option value="{{ $user->id }}" @selected($employee->user_id === $user->id)>{{ $user->name }}</option>
                                                @endforeach
                                            </select>
                                            <label class="inline-flex items-center gap-2 text-sm">
                                                <input type="checkbox" name="tracks_time" value="1" @checked($employee->tracks_time) class="rounded border-gray-300">
                                                Clocks in
                                            </label>
                                            <button type="submit" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600">Save</button>
                                        </form>
                                    </td>
                                    <td class="px-6 py-4 text-xs">
                                        @forelse($employee->schedules as $row)
                                            <div>{{ substr(\App\Models\EmployeeSchedule::WEEKDAYS[$row->weekday], 0, 3) }}
                                                {{ \Carbon\Carbon::parse($row->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($row->end_time)->format('g:i A') }}@if($row->break_minutes) · {{ $row->break_minutes }} min break @endif</div>
                                        @empty
                                            <span class="text-gray-400">No schedule</span>
                                        @endforelse
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <a href="{{ route('admin.time-tracking.schedule', $employee) }}" class="text-blue-600 hover:underline text-sm whitespace-nowrap">Edit schedule</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-6 py-6 text-center text-gray-500">No employees yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
