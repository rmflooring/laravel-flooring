<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\EmployeeScheduleOverride;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\TimeEntryChange;
use App\Models\TimeOvertimeDecision;
use App\Models\TimePayPeriod;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Employee time tracking.
 *
 * Counting rules (per shift):
 *  - A punch within the rounding window (default 5 min) of the scheduled start/end snaps to it.
 *  - Time inside the schedule counts (counted_minutes).
 *  - Time outside it (early start, late finish, unscheduled day) is extra_minutes and only
 *    counts once an admin approves it.
 * Per day: unpaid breaks (an admin setting) come off when more than 5 hours were worked.
 * Overtime (BC): over 8 h/day or 40 h/week at 1.5×, over 12 h/day at 2× — it needs approval.
 */
class TimeClockService
{
    public const SETTING_DEFAULTS = [
        'time_break_paid'        => '0',          // '1' = scheduled breaks are paid
        'time_pay_period_end'    => '2027-01-02', // any pay period end date; periods repeat every 14 days
        'time_rounding_minutes'  => '5',
    ];

    public const PERIOD_DAYS        = 14;
    public const DAILY_OT_AFTER     = 8 * 60;
    public const DAILY_DOUBLE_AFTER = 12 * 60;
    public const WEEKLY_OT_AFTER    = 40 * 60;
    public const BREAK_AFTER        = 5 * 60;

    public static function setting(string $key): string
    {
        return (string) Setting::get($key, self::SETTING_DEFAULTS[$key] ?? null);
    }

    public function breakPaid(): bool
    {
        return self::setting('time_break_paid') === '1';
    }

    public function roundingMinutes(): int
    {
        return max(0, (int) self::setting('time_rounding_minutes'));
    }

    // ── Who clocks in ─────────────────────────────────────────────

    /** The time-tracked employee for this login, or null if they don't clock in. */
    public function employeeFor(?User $user): ?Employee
    {
        if (! $user) {
            return null;
        }

        return Employee::where('user_id', $user->id)->where('tracks_time', true)->where('status', 'active')->first();
    }

    public function openEntry(Employee $employee): ?TimeEntry
    {
        return TimeEntry::where('employee_id', $employee->id)->whereNull('clock_out_at')->latest('clock_in_at')->first();
    }

    // ── Schedules ─────────────────────────────────────────────────

    /**
     * The approved hours for a date: ['start' => Carbon, 'end' => Carbon, 'break' => int,
     * 'override' => bool, 'note' => ?string], or null for a day off / no schedule.
     */
    public function scheduleFor(Employee $employee, Carbon|CarbonImmutable $date): ?array
    {
        $day = Carbon::parse($date->toDateString());

        $override = EmployeeScheduleOverride::where('employee_id', $employee->id)->whereDate('date', $day)->first();
        if ($override) {
            if ($override->is_off || ! $override->start_time || ! $override->end_time) {
                return null;
            }

            return $this->window($day, $override->start_time, $override->end_time, (int) $override->break_minutes, true, $override->note);
        }

        $row = EmployeeSchedule::where('employee_id', $employee->id)->where('weekday', $day->dayOfWeek)->first();

        return $row ? $this->window($day, $row->start_time, $row->end_time, (int) $row->break_minutes, false, null) : null;
    }

    private function window(Carbon $day, string $start, string $end, int $break, bool $override, ?string $note): array
    {
        return [
            'start'    => $day->copy()->setTimeFromTimeString($start),
            'end'      => $day->copy()->setTimeFromTimeString($end),
            'break'    => $break,
            'override' => $override,
            'note'     => $note,
        ];
    }

    // ── Clocking ──────────────────────────────────────────────────

    /** @throws \RuntimeException with a message for the employee */
    public function clockIn(Employee $employee, ?User $user, string $source = 'web'): TimeEntry
    {
        if ($open = $this->openEntry($employee)) {
            throw new \RuntimeException('You are already clocked in (since ' . $open->clock_in_at->format('D M j, g:i A') . ').');
        }

        $now   = now()->startOfMinute();
        $sched = $this->scheduleFor($employee, $now);

        $entry = TimeEntry::create([
            'employee_id'         => $employee->id,
            'user_id'             => $user?->id,
            'work_date'           => $now->toDateString(),
            'clock_in_at'         => $now,
            'sched_start'         => $sched['start'] ?? null,
            'sched_end'           => $sched['end'] ?? null,
            'sched_break_minutes' => $sched['break'] ?? 0,
            'status'              => 'open',
            'source'              => $source,
        ]);

        Log::info('[TimeClock] clock in', ['employee_id' => $employee->id, 'entry_id' => $entry->id, 'source' => $source]);

        return $entry;
    }

    /** @throws \RuntimeException */
    public function clockOut(Employee $employee, string $source = 'web'): TimeEntry
    {
        $entry = $this->openEntry($employee);
        if (! $entry) {
            throw new \RuntimeException('You are not clocked in.');
        }

        $entry->clock_out_at = now()->startOfMinute();
        if ($entry->clock_out_at->lt($entry->clock_in_at)) {
            $entry->clock_out_at = $entry->clock_in_at->copy();
        }

        $calc = $this->calculate($entry);
        $entry->fill([
            'counted_minutes' => $calc['counted'],
            'extra_minutes'   => $calc['extra'],
            'extra_status'    => $calc['extra'] > 0 ? 'pending' : 'none',
            'status'          => 'closed',
        ])->save();

        Log::info('[TimeClock] clock out', ['employee_id' => $employee->id, 'entry_id' => $entry->id, 'source' => $source, 'counted' => $calc['counted'], 'extra' => $calc['extra']]);

        return $entry;
    }

    /**
     * Counted / extra minutes for a shift (an open shift is measured to now), plus the
     * rounded start and end used.
     */
    public function calculate(TimeEntry $entry): array
    {
        $in  = $entry->clock_in_at->copy()->startOfMinute();
        $out = ($entry->clock_out_at ?? now())->copy()->startOfMinute();
        if ($out->lt($in)) {
            $out = $in->copy();
        }

        $s = $entry->sched_start;
        $e = $entry->sched_end;
        $r = $this->roundingMinutes();

        if ($s && $e) {
            if (abs($in->diffInMinutes($s, false)) <= $r) {
                $in = $s->copy();
            }
            if (abs($out->diffInMinutes($e, false)) <= $r) {
                $out = $e->copy();
            }
            if ($out->lt($in)) {
                $out = $in->copy();
            }
        }

        $total = (int) $in->diffInMinutes($out);

        $counted = 0;
        if ($s && $e) {
            $from    = $in->gt($s) ? $in : $s;
            $to      = $out->lt($e) ? $out : $e;
            $counted = $to->gt($from) ? (int) $from->diffInMinutes($to) : 0;
        }

        return [
            'counted'       => $counted,
            'extra'         => max(0, $total - $counted),
            'rounded_start' => $in,
            'rounded_end'   => $out,
        ];
    }

    // ── Pay periods ───────────────────────────────────────────────

    /** ['start' => Carbon, 'end' => Carbon] of the bi-weekly pay period holding $date. */
    public function payPeriodFor(Carbon|CarbonImmutable|null $date = null): array
    {
        $date   = Carbon::parse(($date ?? now())->toDateString());
        $anchor = Carbon::parse(self::setting('time_pay_period_end'))->startOfDay();

        $diff = (int) $anchor->diffInDays($date, false);
        $k    = (int) ceil($diff / self::PERIOD_DAYS);
        $end  = $anchor->copy()->addDays($k * self::PERIOD_DAYS);

        return ['start' => $end->copy()->subDays(self::PERIOD_DAYS - 1), 'end' => $end];
    }

    // ── Summaries ─────────────────────────────────────────────────

    /**
     * Day-by-day hours for a pay period, with the BC overtime split. Minutes throughout.
     * Overtime is shown but marked as needing approval.
     */
    public function periodSummary(Employee $employee, array $period): array
    {
        $entries = TimeEntry::where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period['start']->toDateString(), $period['end']->toDateString()])
            ->orderBy('clock_in_at')
            ->get()
            ->groupBy(fn ($e) => $e->work_date->toDateString());

        $decisions = TimeOvertimeDecision::where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period['start']->toDateString(), $period['end']->toDateString()])
            ->get()
            ->keyBy(fn ($d) => $d->work_date->toDateString());

        $breakPaid = $this->breakPaid();
        $days      = [];
        $totals    = array_fill_keys([
            'counted', 'approved_extra', 'pending_extra', 'break', 'worked', 'paid', 'regular',
            'ot15', 'ot2', 'ot_total', 'ot_approved', 'ot_pending', 'ot_declined', 'scheduled', 'open', 'auto_closed',
        ], 0);
        $weekReg   = 0;

        for ($d = $period['start']->copy(), $i = 0; $d->lte($period['end']); $d->addDay(), $i++) {
            if ($i % 7 === 0) {
                $weekReg = 0;
            }

            /** @var Collection $list */
            $list  = $entries->get($d->toDateString(), collect());
            $sched = $this->scheduleFor($employee, $d);

            $counted = $approved = $pending = 0;
            foreach ($list as $entry) {
                if ($entry->isOpen()) {
                    $calc     = $this->calculate($entry);
                    $counted += $calc['counted'];
                    $pending += $calc['extra'];
                } else {
                    $counted  += (int) $entry->counted_minutes;
                    $approved += $entry->approvedExtraMinutes();
                    $pending  += $entry->pendingExtraMinutes();
                }
            }

            $gross    = $counted + $approved;
            $breakMin = (int) ($list->first()?->sched_break_minutes ?? 0);
            $deduct   = (! $breakPaid && $breakMin > 0 && $gross > self::BREAK_AFTER) ? min($breakMin, $gross) : 0;
            $worked   = $gross - $deduct;

            $regular = min($worked, self::DAILY_OT_AFTER);
            $ot15    = min(max($worked - self::DAILY_OT_AFTER, 0), self::DAILY_DOUBLE_AFTER - self::DAILY_OT_AFTER);
            $ot2     = max($worked - self::DAILY_DOUBLE_AFTER, 0);

            // Weekly: regular time past 40 h in the week becomes 1.5×
            if ($weekReg + $regular > self::WEEKLY_OT_AFTER) {
                $over     = $weekReg + $regular - self::WEEKLY_OT_AFTER;
                $regular -= $over;
                $ot15    += $over;
            }
            $weekReg += $regular;

            // Overtime counts only once approved. Approved minutes go to 1.5× first, then 2×.
            $otTotal    = $ot15 + $ot2;
            $decision   = $decisions->get($d->toDateString());
            $reviewed   = $decision ? min((int) $decision->reviewed_minutes, $otTotal) : 0;
            $otApproved = $decision ? min((int) $decision->approved_minutes, $reviewed) : 0;
            $otPending  = $otTotal - $reviewed;
            $otDeclined = $reviewed - $otApproved;
            $a15        = min($otApproved, $ot15);
            $a2         = $otApproved - $a15;
            $paid       = $regular + $otApproved;

            $scheduled = $sched ? max(0, (int) $sched['start']->diffInMinutes($sched['end']) - ($breakPaid ? 0 : $sched['break'])) : 0;

            $day = [
                'date'           => $d->copy(),
                'schedule'       => $sched,
                'entries'        => $list,
                'scheduled'      => $scheduled,
                'counted'        => $counted,
                'approved_extra' => $approved,
                'pending_extra'  => $pending,
                'break'          => $deduct,
                'worked'         => $worked,          // before overtime approval
                'paid'           => $paid,            // regular + approved overtime
                'regular'        => $regular,
                'ot15'           => $a15,             // approved 1.5×
                'ot2'            => $a2,              // approved 2×
                'ot_total'       => $otTotal,
                'ot_approved'    => $otApproved,
                'ot_pending'     => $otPending,
                'ot_declined'    => $otDeclined,
                'ot_decision'    => $decision,
                'open'           => $list->filter->isOpen()->count(),
                'auto_closed'    => $list->where('auto_closed', true)->count(),
            ];
            $days[] = $day;

            foreach ($totals as $k => $_) {
                $totals[$k] += $day[$k];
            }
        }

        return [
            'period'     => $period,
            'days'       => $days,
            'totals'     => $totals,
            'break_paid' => $breakPaid,
            'locked'     => $this->lockFor($period),
        ];
    }

    // ── Locking ───────────────────────────────────────────────────

    public function lockFor(array $period): ?TimePayPeriod
    {
        return TimePayPeriod::whereDate('end_date', $period['end']->toDateString())->first();
    }

    public function isLockedDate(Carbon|CarbonImmutable|string $date): bool
    {
        $d = Carbon::parse(is_string($date) ? $date : $date->toDateString())->toDateString();

        return TimePayPeriod::whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->exists();
    }

    /** @throws \RuntimeException */
    private function assertUnlocked(Carbon|CarbonImmutable|string $date): void
    {
        if ($this->isLockedDate($date)) {
            throw new \RuntimeException('That pay period is locked. Unlock it first to make changes.');
        }
    }

    /** Reasons a period can't be locked yet (empty = ready). */
    public function lockBlockers(array $period): array
    {
        $reasons = [];
        if ($period['end']->gte(now()->startOfDay())) {
            $reasons[] = 'The pay period hasn\'t ended yet.';
        }

        $pending = ['open' => 0, 'extra' => 0, 'ot' => 0, 'auto' => 0];
        foreach ($this->trackedEmployees(true) as $employee) {
            $t = $this->periodSummary($employee, $period)['totals'];
            $pending['open']  += $t['open'];
            $pending['extra'] += $t['pending_extra'] > 0 ? 1 : 0;
            $pending['ot']    += $t['ot_pending'] > 0 ? 1 : 0;
            $pending['auto']  += $t['auto_closed'];
        }
        if ($pending['open'])  $reasons[] = "{$pending['open']} shift(s) still clocked in.";
        if ($pending['extra']) $reasons[] = "{$pending['extra']} employee(s) have extra time waiting for approval.";
        if ($pending['ot'])    $reasons[] = "{$pending['ot']} employee(s) have overtime waiting for approval.";
        if ($pending['auto'])  $reasons[] = "{$pending['auto']} forgotten clock-out(s) need review.";

        return $reasons;
    }

    /** @throws \RuntimeException */
    public function lockPeriod(array $period, User $admin): TimePayPeriod
    {
        if ($this->lockFor($period)) {
            throw new \RuntimeException('This pay period is already locked.');
        }
        if ($blockers = $this->lockBlockers($period)) {
            throw new \RuntimeException('Can\'t lock yet: ' . implode(' ', $blockers));
        }

        $lock = TimePayPeriod::create([
            'start_date' => $period['start']->toDateString(),
            'end_date'   => $period['end']->toDateString(),
            'locked_by'  => $admin->id,
            'locked_at'  => now(),
        ]);
        foreach ($this->trackedEmployees(true) as $employee) {
            $this->log($employee->id, null, $period['end'], 'period_locked', null, ['start' => $period['start']->toDateString(), 'end' => $period['end']->toDateString()], null, $admin);
        }

        return $lock;
    }

    public function unlockPeriod(array $period, User $admin, string $reason): void
    {
        $lock = $this->lockFor($period);
        if (! $lock) {
            return;
        }
        $lock->delete();
        foreach ($this->trackedEmployees(true) as $employee) {
            $this->log($employee->id, null, $period['end'], 'period_unlocked', null, ['start' => $period['start']->toDateString(), 'end' => $period['end']->toDateString()], $reason, $admin);
        }
    }

    // ── Admin corrections and approvals ───────────────────────────

    /** Employees who track time (with inactive ones too when $includeInactive, for past periods). */
    public function trackedEmployees(bool $includeInactive = false): Collection
    {
        return Employee::where('tracks_time', true)
            ->when(! $includeInactive, fn ($q) => $q->where('status', 'active'))
            ->orderBy('first_name')->orderBy('last_name')
            ->get();
    }

    /** Recalculate counted / extra after a time change. Extra goes back to waiting for approval. */
    public function recompute(TimeEntry $entry): void
    {
        $calc = $this->calculate($entry);
        $entry->counted_minutes        = $calc['counted'];
        $entry->extra_minutes          = $calc['extra'];
        $entry->extra_status           = $calc['extra'] > 0 ? 'pending' : 'none';
        $entry->extra_approved_minutes = null;
        $entry->reviewed_by            = null;
        $entry->reviewed_at            = null;
        $entry->review_note            = null;
    }

    /** @throws \RuntimeException */
    public function reviewExtra(TimeEntry $entry, int $approvedMinutes, ?string $note, User $admin): void
    {
        $this->assertUnlocked($entry->work_date);
        if ($entry->isOpen() || $entry->extra_minutes <= 0) {
            throw new \RuntimeException('This shift has no extra time to approve.');
        }

        $approvedMinutes = max(0, min($approvedMinutes, (int) $entry->extra_minutes));
        $before = $entry->only(['extra_status', 'extra_approved_minutes']);
        $entry->fill([
            'extra_status'           => $approvedMinutes > 0 ? 'approved' : 'declined',
            'extra_approved_minutes' => $approvedMinutes,
            'reviewed_by'            => $admin->id,
            'reviewed_at'            => now(),
            'review_note'            => $note,
        ])->save();

        $this->log($entry->employee_id, $entry->id, $entry->work_date, 'extra_reviewed', $before, $entry->only(['extra_status', 'extra_approved_minutes']), $note, $admin);
    }

    /** @throws \RuntimeException */
    public function reviewOvertime(Employee $employee, Carbon|string $date, int $overtimeMinutes, int $approvedMinutes, ?string $note, User $admin): void
    {
        $date = Carbon::parse(is_string($date) ? $date : $date->toDateString());
        $this->assertUnlocked($date);

        $approvedMinutes = max(0, min($approvedMinutes, $overtimeMinutes));
        $existing = TimeOvertimeDecision::where('employee_id', $employee->id)->whereDate('work_date', $date)->first();
        $before   = $existing?->only(['reviewed_minutes', 'approved_minutes']);

        $decision = TimeOvertimeDecision::updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $date->toDateString()],
            ['reviewed_minutes' => $overtimeMinutes, 'approved_minutes' => $approvedMinutes, 'reviewed_by' => $admin->id, 'note' => $note]
        );

        $this->log($employee->id, null, $date, 'overtime_reviewed', $before, $decision->only(['reviewed_minutes', 'approved_minutes']), $note, $admin);
    }

    /** @throws \RuntimeException */
    public function editEntry(TimeEntry $entry, Carbon $in, Carbon $out, string $reason, User $admin): void
    {
        $this->assertUnlocked($entry->work_date);
        if ($out->lte($in)) {
            throw new \RuntimeException('The clock-out time must be after the clock-in time.');
        }

        $before = $this->snapshot($entry);
        $entry->clock_in_at  = $in->copy()->startOfMinute();
        $entry->clock_out_at = $out->copy()->startOfMinute();
        $entry->status       = 'closed';
        $entry->auto_closed  = false;
        $this->recompute($entry);
        $entry->save();

        $this->log($entry->employee_id, $entry->id, $entry->work_date, 'edited', $before, $this->snapshot($entry), $reason, $admin);
    }

    /** @throws \RuntimeException */
    public function addEntry(Employee $employee, Carbon $in, Carbon $out, string $reason, User $admin): TimeEntry
    {
        $this->assertUnlocked($in);
        if ($out->lte($in)) {
            throw new \RuntimeException('The clock-out time must be after the clock-in time.');
        }

        $sched = $this->scheduleFor($employee, $in);
        $entry = new TimeEntry([
            'employee_id'         => $employee->id,
            'user_id'             => $admin->id,
            'work_date'           => $in->toDateString(),
            'clock_in_at'         => $in->copy()->startOfMinute(),
            'clock_out_at'        => $out->copy()->startOfMinute(),
            'sched_start'         => $sched['start'] ?? null,
            'sched_end'           => $sched['end'] ?? null,
            'sched_break_minutes' => $sched['break'] ?? 0,
            'status'              => 'closed',
            'source'              => 'admin',
            'note'                => $reason,
        ]);
        $this->recompute($entry);
        $entry->save();

        $this->log($employee->id, $entry->id, $entry->work_date, 'added', null, $this->snapshot($entry), $reason, $admin);

        return $entry;
    }

    /** @throws \RuntimeException */
    public function deleteEntry(TimeEntry $entry, string $reason, User $admin): void
    {
        $this->assertUnlocked($entry->work_date);
        $this->log($entry->employee_id, $entry->id, $entry->work_date, 'deleted', $this->snapshot($entry), null, $reason, $admin);
        $entry->delete();
    }

    /** An admin confirms a forgotten clock-out that the system closed is right as it is. */
    public function confirmAutoClosed(TimeEntry $entry, User $admin): void
    {
        $this->assertUnlocked($entry->work_date);
        $entry->forceFill(['auto_closed' => false])->save();
        $this->log($entry->employee_id, $entry->id, $entry->work_date, 'auto_close_confirmed', null, $this->snapshot($entry), null, $admin);
    }

    // ── Forgotten clock-outs ──────────────────────────────────────

    /**
     * Remind an hour after the scheduled end (or 9 hours after clocking in if not scheduled),
     * and close shifts still open after their day is over: at the scheduled end, or at the
     * clock-in time when not scheduled. Closed shifts are flagged for admin review.
     * Returns ['reminded' => n, 'closed' => n].
     */
    public function handleForgottenClockOuts(bool $dryRun = false): array
    {
        $now    = now();
        $result = ['reminded' => 0, 'closed' => 0];
        $push   = app(PushNotificationService::class);

        foreach (TimeEntry::whereNull('clock_out_at')->with('employee')->get() as $entry) {
            $dayOver = $now->gte($entry->work_date->copy()->endOfDay());

            if ($dayOver) {
                $result['closed']++;
                if ($dryRun) {
                    continue;
                }
                $closeAt = $entry->sched_end && $entry->sched_end->gt($entry->clock_in_at) ? $entry->sched_end : $entry->clock_in_at;
                $entry->clock_out_at = $closeAt->copy();
                $entry->status       = 'closed';
                $entry->auto_closed  = true;
                $this->recompute($entry);
                $entry->save();
                $this->log($entry->employee_id, $entry->id, $entry->work_date, 'auto_closed', null, $this->snapshot($entry), 'Forgot to clock out', null);
                Log::info('[TimeClock] auto-closed forgotten clock-out', ['entry_id' => $entry->id, 'employee_id' => $entry->employee_id]);

                continue;
            }

            $remindAt = $entry->sched_end ? $entry->sched_end->copy()->addHour() : $entry->clock_in_at->copy()->addHours(9);
            if (! $entry->reminded_at && $now->gte($remindAt) && $entry->employee?->user_id) {
                $result['reminded']++;
                if ($dryRun) {
                    continue;
                }
                $push->notifyUsers([$entry->employee->user_id], 'time_clock', 'Still clocked in',
                    'You clocked in at ' . $entry->clock_in_at->format('g:i A') . '. Clock out if you\'re done for the day.',
                    route('mobile.time-clock.my-hours'), 'time-clock-' . $entry->id);
                $entry->forceFill(['reminded_at' => $now])->save();
            }
        }

        return $result;
    }

    // ── Helpers ───────────────────────────────────────────────────

    private function snapshot(TimeEntry $entry): array
    {
        return [
            'clock_in_at'  => $entry->clock_in_at?->format('Y-m-d H:i'),
            'clock_out_at' => $entry->clock_out_at?->format('Y-m-d H:i'),
            'counted'      => (int) $entry->counted_minutes,
            'extra'        => (int) $entry->extra_minutes,
            'extra_status' => $entry->extra_status,
        ];
    }

    private function log(int $employeeId, ?int $entryId, $date, string $action, ?array $before, ?array $after, ?string $reason, ?User $user): void
    {
        TimeEntryChange::create([
            'employee_id'   => $employeeId,
            'time_entry_id' => $entryId,
            'work_date'     => $date ? Carbon::parse(is_string($date) ? $date : $date->toDateString())->toDateString() : null,
            'action'        => $action,
            'before'        => $before,
            'after'         => $after,
            'reason'        => $reason,
            'user_id'       => $user?->id,
        ]);
    }

    public static function hm(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $minutes = abs($minutes);

        return $sign . intdiv($minutes, 60) . ':' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
