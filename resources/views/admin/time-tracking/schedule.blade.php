<x-app-layout>
    <div class="py-6">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Schedule: {{ $employee->full_name }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        The approved hours. Time worked outside them needs admin approval before it counts.
                    </p>
                </div>
                <a href="{{ route('admin.time-tracking.index') }}"
                   class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">
                    Back
                </a>
            </div>

            {{-- Weekly schedule --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700 p-6">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white mb-4">Weekly schedule</h2>
                <form method="POST" action="{{ route('admin.time-tracking.schedule.update', $employee) }}">
                    @csrf
                    @method('PUT')
                    <table class="w-full text-sm">
                        <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                            <tr>
                                <th class="text-left py-2">Day</th>
                                <th class="text-left py-2">Works</th>
                                <th class="text-left py-2">Start</th>
                                <th class="text-left py-2">End</th>
                                <th class="text-left py-2">Break (min)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(\App\Models\EmployeeSchedule::WEEKDAYS as $wd => $name)
                                @php $row = $byDay->get($wd); @endphp
                                <tr class="border-t border-gray-100 dark:border-gray-700">
                                    <td class="py-2 pr-4 font-medium text-gray-900 dark:text-white">{{ $name }}</td>
                                    <td class="py-2 pr-4">
                                        <input type="checkbox" name="days[{{ $wd }}][works]" value="1" class="rounded border-gray-300"
                                               @checked(old("days.$wd.works", $row ? 1 : 0))>
                                    </td>
                                    <td class="py-2 pr-4">
                                        <input type="time" name="days[{{ $wd }}][start_time]" value="{{ old("days.$wd.start_time", $row ? substr($row->start_time, 0, 5) : '') }}"
                                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </td>
                                    <td class="py-2 pr-4">
                                        <input type="time" name="days[{{ $wd }}][end_time]" value="{{ old("days.$wd.end_time", $row ? substr($row->end_time, 0, 5) : '') }}"
                                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    </td>
                                    <td class="py-2">
                                        <input type="number" min="0" max="240" name="days[{{ $wd }}][break_minutes]" value="{{ old("days.$wd.break_minutes", $row->break_minutes ?? 0) }}"
                                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width:90px">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="mt-4 flex justify-end">
                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">Save schedule</button>
                    </div>
                </form>
            </div>

            {{-- One-off changes --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700 p-6" x-data="{ off: {{ old('is_off') ? 'true' : 'false' }} }">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white mb-1">Changes for a specific day</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">A day off, or different hours, that replaces the weekly schedule for that date.</p>

                <form method="POST" action="{{ route('admin.time-tracking.overrides.store', $employee) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Date</label>
                        <input type="date" name="date" value="{{ old('date') }}" required
                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm pb-2">
                        <input type="checkbox" name="is_off" value="1" x-model="off" class="rounded border-gray-300"> Day off
                    </label>
                    <div x-show="!off">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Start</label>
                        <input type="time" name="start_time" value="{{ old('start_time') }}"
                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                    <div x-show="!off">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">End</label>
                        <input type="time" name="end_time" value="{{ old('end_time') }}"
                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                    <div x-show="!off">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Break (min)</label>
                        <input type="number" min="0" max="240" name="break_minutes" value="{{ old('break_minutes', 0) }}"
                               class="bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width:90px">
                    </div>
                    <div class="flex-1" style="min-width:160px">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Note</label>
                        <input type="text" name="note" value="{{ old('note') }}" placeholder="e.g. Stat holiday"
                               class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2 text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">Add</button>
                </form>

                <div class="mt-5 divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse($overrides as $o)
                        <div class="flex items-center justify-between py-2 text-sm">
                            <div>
                                <span class="font-medium text-gray-900 dark:text-white">{{ $o->date->format('D M j, Y') }}</span>
                                <span class="text-gray-600 dark:text-gray-300">
                                    — @if($o->is_off) Day off @else {{ \Carbon\Carbon::parse($o->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($o->end_time)->format('g:i A') }}@if($o->break_minutes) · {{ $o->break_minutes }} min break @endif @endif
                                </span>
                                @if($o->note)<span class="text-gray-500"> · {{ $o->note }}</span>@endif
                            </div>
                            <form method="POST" action="{{ route('admin.time-tracking.overrides.destroy', [$employee, $o]) }}" onsubmit="return confirm('Remove this schedule change?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs">Remove</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 py-2">No changes in the last 30 days or coming up.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
