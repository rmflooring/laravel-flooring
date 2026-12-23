{{-- One pay period, day by day. Needs $summary, $prevDate, $nextDate, $isCurrent, $hoursRoute. --}}
@php
    $hm = fn ($m) => \App\Services\TimeClockService::hm((int) $m);
    $t  = $summary['totals'];
    $p  = $summary['period'];
@endphp

<div class="flex items-center justify-between gap-2">
    <a href="{{ route($hoursRoute, ['date' => $prevDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">&larr; Previous</a>
    <div class="text-center">
        <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $p['start']->format('M j') }} – {{ $p['end']->format('M j, Y') }}</div>
        <div class="text-xs text-gray-500">{{ $isCurrent ? 'Current pay period' : 'Pay period' }}@if ($summary['locked']) · <span style="color:#15803d;">approved</span>@endif</div>
    </div>
    @if ($isCurrent)
        <span class="px-3 py-1.5 text-sm text-gray-300 border border-gray-200 rounded-lg dark:border-gray-700">Next &rarr;</span>
    @else
        <a href="{{ route($hoursRoute, ['date' => $nextDate]) }}" class="px-3 py-1.5 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">Next &rarr;</a>
    @endif
</div>

{{-- Totals --}}
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-3">
        <div class="text-xs text-gray-500">Paid hours</div>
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

{{-- Days --}}
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
    @foreach ($summary['days'] as $day)
        @php $has = $day['entries']->isNotEmpty(); @endphp
        @if ($has || $day['schedule'])
            <div class="px-4 py-3 text-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="font-medium text-gray-900 dark:text-white">{{ $day['date']->format('D M j') }}</div>
                        <div class="text-xs text-gray-500">
                            @if ($day['schedule'])
                                Scheduled {{ $day['schedule']['start']->format('g:i A') }} – {{ $day['schedule']['end']->format('g:i A') }}
                                @if ($day['schedule']['note']) · {{ $day['schedule']['note'] }} @endif
                            @else
                                Not scheduled
                            @endif
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="font-semibold text-gray-900 dark:text-white">{{ $has ? $hm($day['paid']) : '—' }}</div>
                        @if ($day['break'] > 0)<div class="text-xs text-gray-400">{{ $day['break'] }} min break off</div>@endif
                        @if ($day['ot_approved'] > 0)<div class="text-xs" style="color:#15803d;">{{ $hm($day['ot_approved']) }} overtime approved</div>@endif
                        @if ($day['ot_pending'] > 0)<div class="text-xs" style="color:#b45309;">{{ $hm($day['ot_pending']) }} overtime · waiting for approval</div>@endif
                        @if ($day['ot_declined'] > 0)<div class="text-xs" style="color:#b91c1c;">{{ $hm($day['ot_declined']) }} overtime declined</div>@endif
                        @if ($day['auto_closed'] > 0)<div class="text-xs" style="color:#b91c1c;">Forgot to clock out</div>@endif
                    </div>
                </div>

                @foreach ($day['entries'] as $entry)
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                        <span>{{ $entry->clock_in_at->format('g:i A') }} – {{ $entry->clock_out_at ? $entry->clock_out_at->format('g:i A') : 'now' }}</span>
                        @if ($entry->isOpen())
                            <span style="color:#15803d;">Clocked in</span>
                        @else
                            <span>Counted {{ $hm($entry->counted_minutes) }}</span>
                            @if ($entry->extra_minutes > 0)
                                @switch($entry->extra_status)
                                    @case('pending')
                                        <span style="color:#b45309;">+{{ $hm($entry->extra_minutes) }} extra · waiting for approval</span>
                                        @break
                                    @case('approved')
                                        <span style="color:#15803d;">+{{ $hm($entry->extra_approved_minutes) }} extra approved</span>
                                        @break
                                    @case('declined')
                                        <span style="color:#b91c1c;">+{{ $hm($entry->extra_minutes) }} extra declined</span>
                                        @break
                                @endswitch
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach
</div>

<p class="text-xs text-gray-500 dark:text-gray-400">
    Clocking in or out within {{ \App\Services\TimeClockService::setting('time_rounding_minutes') }} minutes of your schedule counts as on time.
    Time outside your schedule, and any overtime, counts once an admin approves it.
    Breaks are {{ $summary['break_paid'] ? 'paid' : 'unpaid (taken off days over 5 hours)' }}.
</p>
