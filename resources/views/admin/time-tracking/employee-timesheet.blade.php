<x-app-layout>
    @php
        $hm     = fn ($m) => \App\Services\TimeClockService::hm((int) $m);
        $p      = $summary['period'];
        $t      = $summary['totals'];
        $locked = $summary['locked'];
        $actionLabels = [
            'edited' => 'Shift changed', 'added' => 'Shift added', 'deleted' => 'Shift deleted',
            'extra_reviewed' => 'Extra time reviewed', 'overtime_reviewed' => 'Overtime reviewed',
            'auto_closed' => 'Closed by the system (forgot to clock out)', 'auto_close_confirmed' => 'Forgotten clock-out kept',
        ];
    @endphp
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $employee->full_name }}</h1>
                    <p class="text-sm text-gray-500">Timesheet · {{ $p['start']->format('M j') }} – {{ $p['end']->format('M j, Y') }}
                        @if ($locked) · <span style="color:#15803d;">locked</span> @endif</p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$employee, 'date' => $prevDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">&larr; Previous</a>
                    <a href="{{ route('admin.time-tracking.employee-timesheet', [$employee, 'date' => $nextDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Next &rarr;</a>
                    <a href="{{ route('admin.time-tracking.timesheets', ['date' => $p['end']->toDateString()]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">All timesheets</a>
                </div>
            </div>

            {{-- Totals --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
                    <div class="text-xs text-gray-500">Paid</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $hm($t['paid']) }}</div>
                    <div class="text-xs text-gray-400">of {{ $hm($t['scheduled']) }} scheduled</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
                    <div class="text-xs text-gray-500">Regular</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $hm($t['regular']) }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
                    <div class="text-xs text-gray-500">Approved overtime</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $hm($t['ot15'] + $t['ot2']) }}</div>
                    <div class="text-xs text-gray-400">1.5× {{ $hm($t['ot15']) }} · 2× {{ $hm($t['ot2']) }}</div>
                </div>
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
                    <div class="text-xs text-gray-500">Waiting for approval</div>
                    <div class="text-lg font-bold" style="color:{{ $t['pending_extra'] + $t['ot_pending'] > 0 ? '#b45309' : 'inherit' }}">{{ $hm($t['pending_extra'] + $t['ot_pending']) }}</div>
                    <div class="text-xs text-gray-400">Extra {{ $hm($t['pending_extra']) }} · overtime {{ $hm($t['ot_pending']) }}</div>
                </div>
            </div>

            {{-- Add a missed shift --}}
            @unless ($locked)
                <form method="POST" action="{{ route('admin.time-tracking.entries.store', $employee) }}"
                      class="bg-white border border-gray-200 rounded-xl shadow-sm p-4 flex flex-wrap items-end gap-3 dark:bg-gray-800 dark:border-gray-700">
                    @csrf
                    <div class="text-sm font-semibold text-gray-800 dark:text-white w-full">Add a missed shift</div>
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">Date</label>
                        <input type="date" name="date" value="{{ old('date') }}" required min="{{ $p['start']->toDateString() }}" max="{{ min($p['end'], now())->toDateString() }}" class="border border-gray-300 rounded-lg p-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">In</label>
                        <input type="time" name="clock_in" value="{{ old('clock_in') }}" required class="border border-gray-300 rounded-lg p-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">Out</label>
                        <input type="time" name="clock_out" value="{{ old('clock_out') }}" required class="border border-gray-300 rounded-lg p-2 text-sm">
                    </div>
                    <div class="flex-1" style="min-width:200px">
                        <label class="block text-xs text-gray-600 mb-1">Reason</label>
                        <input type="text" name="reason" value="{{ old('reason') }}" required placeholder="e.g. Phone was dead, confirmed with manager" class="w-full border border-gray-300 rounded-lg p-2 text-sm">
                    </div>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">Add shift</button>
                </form>
            @endunless

            {{-- Days --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
                @foreach ($summary['days'] as $day)
                    @if ($day['entries']->isNotEmpty() || $day['schedule'])
                        <div class="px-4 py-3 text-sm space-y-2">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="font-medium text-gray-900 dark:text-white">{{ $day['date']->format('D M j') }}</div>
                                    <div class="text-xs text-gray-500">
                                        @if ($day['schedule']) Scheduled {{ $day['schedule']['start']->format('g:i A') }} – {{ $day['schedule']['end']->format('g:i A') }}@if ($day['schedule']['break']) · {{ $day['schedule']['break'] }} min break @endif @if ($day['schedule']['note']) · {{ $day['schedule']['note'] }} @endif
                                        @else Not scheduled @endif
                                    </div>
                                </div>
                                <div class="text-right text-xs">
                                    <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $day['entries']->isNotEmpty() ? $hm($day['paid']) . ' paid' : 'No time' }}</div>
                                    @if ($day['break'])<div class="text-gray-400">{{ $day['break'] }} min unpaid break</div>@endif
                                    @if ($day['ot_approved'])<div style="color:#15803d;">{{ $hm($day['ot_approved']) }} overtime approved</div>@endif
                                    @if ($day['ot_declined'])<div style="color:#b91c1c;">{{ $hm($day['ot_declined']) }} overtime declined</div>@endif
                                </div>
                            </div>

                            @foreach ($day['entries'] as $entry)
                                <div class="rounded-lg border border-gray-100 dark:border-gray-700 px-3 py-2" x-data="{ edit: false, del: false }">
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <div class="text-gray-700 dark:text-gray-200">
                                            <strong>{{ $entry->clock_in_at->format('g:i A') }} – {{ $entry->clock_out_at ? $entry->clock_out_at->format('g:i A') : 'still clocked in' }}</strong>
                                            @unless ($entry->isOpen())
                                                · counted {{ $hm($entry->counted_minutes) }}
                                                @if ($entry->extra_minutes > 0)
                                                    · {{ $hm($entry->extra_minutes) }} extra
                                                    @switch($entry->extra_status)
                                                        @case('pending') <span style="color:#b45309;">waiting</span> @break
                                                        @case('approved') <span style="color:#15803d;">{{ $hm($entry->extra_approved_minutes) }} approved</span> @break
                                                        @case('declined') <span style="color:#b91c1c;">declined</span> @break
                                                    @endswitch
                                                @endif
                                            @endunless
                                            @if ($entry->source === 'admin') · <span class="text-gray-400">added by admin</span> @endif
                                            @if ($entry->auto_closed) · <span style="color:#b91c1c;">forgot to clock out: closed by the system</span> @endif
                                        </div>
                                        @unless ($locked || $entry->isOpen())
                                            <div class="flex gap-3">
                                                @if ($entry->auto_closed)
                                                    <form method="POST" action="{{ route('admin.time-tracking.entries.confirm-auto-closed', $entry) }}">@csrf<button type="submit" class="text-blue-600 hover:underline">Keep as is</button></form>
                                                @endif
                                                <button type="button" @click="edit = !edit; del = false" class="text-blue-600 hover:underline">Edit</button>
                                                <button type="button" @click="del = !del; edit = false" class="hover:underline" style="color:#b91c1c;">Delete</button>
                                            </div>
                                        @endunless
                                    </div>

                                    @if (! $locked && ! $entry->isOpen() && $entry->extra_status === 'pending')
                                        <div class="mt-2">@include('admin.time-tracking.partials.review-extra', ['entry' => $entry])</div>
                                    @endif

                                    @unless ($locked || $entry->isOpen())
                                        <form x-show="edit" x-cloak method="POST" action="{{ route('admin.time-tracking.entries.update', $entry) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                            @csrf @method('PUT')
                                            <input type="time" name="clock_in" value="{{ $entry->clock_in_at->format('H:i') }}" required class="border border-gray-300 rounded-lg p-1.5 text-xs">
                                            <input type="time" name="clock_out" value="{{ $entry->clock_out_at->format('H:i') }}" required class="border border-gray-300 rounded-lg p-1.5 text-xs">
                                            <input type="text" name="reason" required placeholder="Reason for the change" class="border border-gray-300 rounded-lg p-1.5 text-xs flex-1" style="min-width:200px">
                                            <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background:#2563eb;">Save</button>
                                        </form>
                                        <form x-show="del" x-cloak method="POST" action="{{ route('admin.time-tracking.entries.destroy', $entry) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                            @csrf @method('DELETE')
                                            <input type="text" name="reason" required placeholder="Reason for deleting" class="border border-gray-300 rounded-lg p-1.5 text-xs flex-1" style="min-width:200px">
                                            <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background:#dc2626;">Delete shift</button>
                                        </form>
                                    @endunless
                                </div>
                            @endforeach

                            @if (! $locked && $day['ot_pending'] > 0)
                                <div class="rounded-lg px-3 py-2" style="background:#fffbeb;">
                                    <div class="text-xs mb-2" style="color:#92400e;">{{ $hm($day['ot_pending']) }} overtime waiting for approval (worked {{ $hm($day['worked']) }})</div>
                                    @include('admin.time-tracking.partials.review-overtime', ['employee' => $employee, 'day' => $day])
                                </div>
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>

            {{-- Change log --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                <h2 class="text-sm font-semibold text-gray-800 dark:text-white mb-2">Changes this period</h2>
                @forelse ($changes as $c)
                    <div class="text-xs text-gray-600 dark:text-gray-300 py-1.5 border-t border-gray-100 dark:border-gray-700">
                        <span class="text-gray-400">{{ $c->created_at->format('M j, g:i A') }}</span>
                        · {{ $c->user?->name ?? 'System' }}
                        · {{ $actionLabels[$c->action] ?? $c->action }}
                        @if ($c->work_date) for {{ $c->work_date->format('D M j') }} @endif
                        @if ($c->before && isset($c->before['clock_in_at'])) · was {{ \Carbon\Carbon::parse($c->before['clock_in_at'])->format('g:i A') }}–{{ $c->before['clock_out_at'] ? \Carbon\Carbon::parse($c->before['clock_out_at'])->format('g:i A') : 'open' }} @endif
                        @if ($c->after && isset($c->after['clock_in_at'])) · now {{ \Carbon\Carbon::parse($c->after['clock_in_at'])->format('g:i A') }}–{{ $c->after['clock_out_at'] ? \Carbon\Carbon::parse($c->after['clock_out_at'])->format('g:i A') : 'open' }} @endif
                        @if ($c->after && isset($c->after['approved_minutes'])) · {{ $hm($c->after['approved_minutes']) }} of {{ $hm($c->after['reviewed_minutes']) }} approved @endif
                        @if ($c->after && isset($c->after['extra_approved_minutes']) && $c->action === 'extra_reviewed') · {{ $hm($c->after['extra_approved_minutes']) }} approved @endif
                        @if ($c->reason) · “{{ $c->reason }}” @endif
                    </div>
                @empty
                    <p class="text-xs text-gray-400">No changes.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
