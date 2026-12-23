<x-app-layout>
    @php $hm = fn ($m) => \App\Services\TimeClockService::hm((int) $m); $date = $period['end']->toDateString(); @endphp
    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Timesheets</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Paid hours count approved time only. Lock a period once everything is approved, then export it for payroll.</p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('admin.time-tracking.approvals') }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Approvals</a>
                    <a href="{{ route('admin.time-tracking.index') }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Back</a>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2">
                <a href="{{ route('admin.time-tracking.timesheets', ['date' => $prevDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">&larr; Previous</a>
                <div class="text-center">
                    <div class="text-base font-semibold text-gray-900 dark:text-white">{{ $period['start']->format('M j') }} – {{ $period['end']->format('M j, Y') }}</div>
                    <div class="text-xs">
                        @if ($lock)
                            <span style="color:#15803d;">Approved and locked by {{ $lock->locker?->name ?? 'admin' }}, {{ $lock->locked_at->format('M j, g:i A') }}</span>
                        @else
                            <span class="text-gray-500">Open</span>
                        @endif
                    </div>
                </div>
                <a href="{{ route('admin.time-tracking.timesheets', ['date' => $nextDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Next &rarr;</a>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700 overflow-x-auto">
                <table class="w-full text-sm text-left text-gray-600 dark:text-gray-300">
                    <thead class="text-xs uppercase bg-gray-50 text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-3">Employee</th>
                            <th class="px-4 py-3 text-right">Scheduled</th>
                            <th class="px-4 py-3 text-right">Regular</th>
                            <th class="px-4 py-3 text-right">OT 1.5×</th>
                            <th class="px-4 py-3 text-right">OT 2×</th>
                            <th class="px-4 py-3 text-right">Paid</th>
                            <th class="px-4 py-3">Waiting</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php $t = $row['totals']; @endphp
                            <tr class="border-t border-gray-100 dark:border-gray-700">
                                <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $row['employee']->full_name }}</td>
                                <td class="px-4 py-3 text-right">{{ $hm($t['scheduled']) }}</td>
                                <td class="px-4 py-3 text-right">{{ $hm($t['regular']) }}</td>
                                <td class="px-4 py-3 text-right">{{ $hm($t['ot15']) }}</td>
                                <td class="px-4 py-3 text-right">{{ $hm($t['ot2']) }}</td>
                                <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">{{ $hm($t['paid']) }}</td>
                                <td class="px-4 py-3 text-xs" style="color:#b45309;">
                                    @if ($t['pending_extra']) <div>{{ $hm($t['pending_extra']) }} extra</div> @endif
                                    @if ($t['ot_pending']) <div>{{ $hm($t['ot_pending']) }} overtime</div> @endif
                                    @if ($t['open']) <div>Clocked in now</div> @endif
                                    @if ($t['auto_closed']) <div style="color:#b91c1c;">{{ $t['auto_closed'] }} forgotten clock-out</div> @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$row['employee'], 'date' => $date]) }}" class="text-blue-600 hover:underline whitespace-nowrap">View</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">Nobody tracks time yet. Turn it on in Time Tracking.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex gap-2">
                    <a href="{{ route('admin.time-tracking.export', ['date' => $date]) }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Export CSV</a>
                    <a href="{{ route('admin.time-tracking.export', ['date' => $date, 'detail' => 1]) }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Export daily CSV</a>
                </div>

                <div class="text-right">
                    @if ($lock)
                        <form method="POST" action="{{ route('admin.time-tracking.unlock') }}" class="flex flex-wrap items-center justify-end gap-2"
                              onsubmit="return confirm('Unlock this pay period? Hours can then be changed again.')">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            <input type="text" name="reason" required placeholder="Reason for unlocking" class="border border-gray-300 rounded-lg p-2 text-sm" style="width:220px">
                            <button type="submit" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Unlock</button>
                        </form>
                    @elseif ($blockers)
                        <button type="button" disabled class="px-4 py-2 text-sm font-medium text-white rounded-lg" style="background:#9ca3af;">Approve and lock</button>
                        <ul class="mt-2 text-xs text-gray-500 space-y-0.5">
                            @foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach
                        </ul>
                    @else
                        <form method="POST" action="{{ route('admin.time-tracking.lock') }}" onsubmit="return confirm('Approve and lock this pay period? Hours can\'t be changed after this unless it is unlocked.')">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            <button type="submit" class="px-4 py-2 text-sm font-semibold text-white rounded-lg" style="background:#16a34a;">Approve and lock</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
