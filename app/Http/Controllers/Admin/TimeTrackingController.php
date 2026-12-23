<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\EmployeeScheduleOverride;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\TimeEntryChange;
use App\Models\User;
use App\Services\TimeClockService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin → Time Tracking: settings, who clocks in, and each employee's approved schedule. */
class TimeTrackingController extends Controller
{
    public function __construct(private TimeClockService $clock) {}

    public function index()
    {
        $settings  = collect(TimeClockService::SETTING_DEFAULTS)->map(fn ($d, $k) => TimeClockService::setting($k))->all();
        $employees = Employee::with(['user', 'schedules'])->orderBy('first_name')->orderBy('last_name')->get();
        $users     = User::orderBy('name')->get(['id', 'name', 'email']);
        $period    = $this->clock->payPeriodFor();

        $pending = $this->pendingCounts();

        return view('admin.time-tracking.index', compact('settings', 'employees', 'users', 'period', 'pending'));
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'time_break_paid'       => ['required', 'in:0,1'],
            'time_pay_period_end'   => ['required', 'date'],
            'time_rounding_minutes' => ['required', 'integer', 'min:0', 'max:30'],
        ]);

        $data['time_pay_period_end'] = Carbon::parse($data['time_pay_period_end'])->toDateString();
        foreach ($data as $key => $value) {
            Setting::set($key, (string) $value);
        }

        return back()->with('success', 'Time tracking settings saved.');
    }

    public function updateEmployee(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'tracks_time' => ['nullable', 'boolean'],
            'user_id'     => ['nullable', 'integer', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($employee->id)],
        ], [
            'user_id.unique' => 'That login is already linked to another employee.',
        ]);

        $tracks = $request->boolean('tracks_time');
        if ($tracks && empty($data['user_id'])) {
            return back()->with('error', "Pick the login {$employee->full_name} uses before turning on time tracking.");
        }

        $employee->forceFill([
            'tracks_time' => $tracks,
            'user_id'     => $data['user_id'] ?: null,
        ])->save();

        return back()->with('success', "{$employee->full_name}: " . ($tracks ? 'time tracking on.' : 'time tracking off.'));
    }

    public function schedule(Employee $employee)
    {
        $employee->load('schedules');
        $byDay     = $employee->schedules->keyBy('weekday');
        $overrides = $employee->scheduleOverrides()->whereDate('date', '>=', now()->subDays(30)->toDateString())->get();

        return view('admin.time-tracking.schedule', compact('employee', 'byDay', 'overrides'));
    }

    public function updateSchedule(Request $request, Employee $employee)
    {
        $request->validate([
            'days'                 => ['array'],
            'days.*.works'         => ['nullable', 'boolean'],
            'days.*.start_time'    => ['nullable', 'date_format:H:i'],
            'days.*.end_time'      => ['nullable', 'date_format:H:i'],
            'days.*.break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
        ]);

        $rows = [];
        foreach (range(0, 6) as $wd) {
            $day = $request->input("days.$wd", []);
            if (empty($day['works'])) {
                continue;
            }
            $name = EmployeeSchedule::WEEKDAYS[$wd];
            if (empty($day['start_time']) || empty($day['end_time'])) {
                return back()->withInput()->with('error', "$name: enter a start and end time, or untick it as a day off.");
            }
            if ($day['end_time'] <= $day['start_time']) {
                return back()->withInput()->with('error', "$name: the end time must be after the start time.");
            }
            $rows[$wd] = [
                'start_time'    => $day['start_time'],
                'end_time'      => $day['end_time'],
                'break_minutes' => (int) ($day['break_minutes'] ?? 0),
            ];
        }

        DB::transaction(function () use ($employee, $rows) {
            EmployeeSchedule::where('employee_id', $employee->id)->whereNotIn('weekday', array_keys($rows))->delete();
            foreach ($rows as $wd => $row) {
                EmployeeSchedule::updateOrCreate(['employee_id' => $employee->id, 'weekday' => $wd], $row);
            }
        });

        return back()->with('success', "Schedule saved for {$employee->full_name}.");
    }

    public function storeOverride(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'date'          => ['required', 'date'],
            'is_off'        => ['nullable', 'boolean'],
            'start_time'    => ['nullable', 'required_unless:is_off,1', 'date_format:H:i'],
            'end_time'      => ['nullable', 'required_unless:is_off,1', 'date_format:H:i', 'after:start_time'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'note'          => ['nullable', 'string', 'max:255'],
        ], [
            'start_time.required_unless' => 'Enter the hours for that day, or tick "Day off".',
            'end_time.required_unless'   => 'Enter the hours for that day, or tick "Day off".',
        ]);

        $off = $request->boolean('is_off');
        EmployeeScheduleOverride::updateOrCreate(
            ['employee_id' => $employee->id, 'date' => Carbon::parse($data['date'])->toDateString()],
            [
                'is_off'        => $off,
                'start_time'    => $off ? null : $data['start_time'],
                'end_time'      => $off ? null : $data['end_time'],
                'break_minutes' => $off ? 0 : (int) ($data['break_minutes'] ?? 0),
                'note'          => $data['note'] ?? null,
                'created_by'    => auth()->id(),
            ]
        );

        return back()->with('success', 'Schedule change saved for ' . Carbon::parse($data['date'])->format('D M j, Y') . '.');
    }

    public function destroyOverride(Employee $employee, EmployeeScheduleOverride $override)
    {
        abort_unless($override->employee_id === $employee->id, 404);
        $override->delete();

        return back()->with('success', 'Schedule change removed.');
    }

    // ── Approvals ─────────────────────────────────────────────────

    public function approvals()
    {
        return view('admin.time-tracking.approvals', $this->pendingItems());
    }

    /** Extra time, overtime and forgotten clock-outs waiting for an admin, in open pay periods. */
    private function pendingItems(): array
    {
        $extra = TimeEntry::with('employee')
            ->whereNotNull('clock_out_at')->where('extra_status', 'pending')
            ->orderBy('work_date')->orderBy('clock_in_at')->get()
            ->reject(fn ($e) => $this->clock->isLockedDate($e->work_date));

        $autoClosed = TimeEntry::with('employee')->where('auto_closed', true)
            ->orderBy('work_date')->get()
            ->reject(fn ($e) => $this->clock->isLockedDate($e->work_date));

        // Overtime: the current and two previous pay periods that aren't locked
        $overtime = collect();
        $period   = $this->clock->payPeriodFor();
        for ($i = 0; $i < 3; $i++) {
            if (! $this->clock->lockFor($period)) {
                foreach ($this->clock->trackedEmployees(true) as $employee) {
                    foreach ($this->clock->periodSummary($employee, $period)['days'] as $day) {
                        if ($day['ot_pending'] > 0) {
                            $overtime->push(['employee' => $employee, 'day' => $day]);
                        }
                    }
                }
            }
            $period = $this->clock->payPeriodFor($period['start']->copy()->subDay());
        }
        $overtime = $overtime->sortBy(fn ($o) => $o['day']['date']->toDateString())->values();

        return compact('extra', 'autoClosed', 'overtime');
    }

    private function pendingCounts(): array
    {
        $items = $this->pendingItems();

        return [
            'extra'    => $items['extra']->count(),
            'overtime' => $items['overtime']->count(),
            'auto'     => $items['autoClosed']->count(),
            'total'    => $items['extra']->count() + $items['overtime']->count() + $items['autoClosed']->count(),
        ];
    }

    public function reviewExtra(Request $request, TimeEntry $entry)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:all,part,none'],
            'minutes'  => ['nullable', 'required_if:decision,part', 'integer', 'min:0'],
            'note'     => ['nullable', 'string', 'max:500'],
        ], ['minutes.required_if' => 'Enter how many minutes to approve.']);

        $minutes = match ($data['decision']) {
            'all'  => (int) $entry->extra_minutes,
            'part' => (int) $data['minutes'],
            'none' => 0,
        };

        try {
            $this->clock->reviewExtra($entry, $minutes, $data['note'] ?? null, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $entry->employee->full_name . ', ' . $entry->work_date->format('D M j') . ': extra time ' . ($minutes > 0 ? 'approved (' . TimeClockService::hm($minutes) . ').' : 'declined.'));
    }

    public function reviewOvertime(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'date'      => ['required', 'date'],
            'overtime'  => ['required', 'integer', 'min:1'],
            'decision'  => ['required', 'in:all,part,none'],
            'minutes'   => ['nullable', 'required_if:decision,part', 'integer', 'min:0'],
            'note'      => ['nullable', 'string', 'max:500'],
        ], ['minutes.required_if' => 'Enter how many minutes to approve.']);

        $minutes = match ($data['decision']) {
            'all'  => (int) $data['overtime'],
            'part' => (int) $data['minutes'],
            'none' => 0,
        };

        try {
            $this->clock->reviewOvertime($employee, $data['date'], (int) $data['overtime'], $minutes, $data['note'] ?? null, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $employee->full_name . ', ' . Carbon::parse($data['date'])->format('D M j') . ': overtime ' . ($minutes > 0 ? 'approved (' . TimeClockService::hm($minutes) . ').' : 'declined.'));
    }

    public function confirmAutoClosed(Request $request, TimeEntry $entry)
    {
        try {
            $this->clock->confirmAutoClosed($entry, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kept the shift as closed by the system.');
    }

    // ── Timesheets ────────────────────────────────────────────────

    public function timesheets(Request $request)
    {
        $period    = $this->clock->payPeriodFor($this->dateParam($request));
        $rows      = $this->clock->trackedEmployees(true)
            ->map(fn ($e) => ['employee' => $e, 'totals' => $this->clock->periodSummary($e, $period)['totals']])
            ->filter(fn ($r) => $r['employee']->status === 'active' || $r['totals']['worked'] + $r['totals']['pending_extra'] > 0)
            ->values();
        $lock      = $this->clock->lockFor($period);
        $blockers  = $lock ? [] : $this->clock->lockBlockers($period);

        return view('admin.time-tracking.timesheets', [
            'period'   => $period,
            'rows'     => $rows,
            'lock'     => $lock,
            'blockers' => $blockers,
            'prevDate' => $period['start']->copy()->subDay()->toDateString(),
            'nextDate' => $period['end']->copy()->addDay()->toDateString(),
        ]);
    }

    public function employeeTimesheet(Request $request, Employee $employee)
    {
        $period  = $this->clock->payPeriodFor($this->dateParam($request));
        $summary = $this->clock->periodSummary($employee, $period);
        $changes = TimeEntryChange::with('user')
            ->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$period['start']->toDateString(), $period['end']->toDateString()])
            ->whereNotIn('action', ['period_locked', 'period_unlocked'])
            ->latest()->get();

        return view('admin.time-tracking.employee-timesheet', [
            'employee' => $employee,
            'summary'  => $summary,
            'changes'  => $changes,
            'prevDate' => $period['start']->copy()->subDay()->toDateString(),
            'nextDate' => $period['end']->copy()->addDay()->toDateString(),
        ]);
    }

    public function updateEntry(Request $request, TimeEntry $entry)
    {
        $data = $request->validate([
            'clock_in'  => ['required', 'date_format:H:i'],
            'clock_out' => ['required', 'date_format:H:i'],
            'reason'    => ['required', 'string', 'max:500'],
        ], ['reason.required' => 'Give a reason for the change.']);

        $day = $entry->work_date->toDateString();
        try {
            $this->clock->editEntry($entry, Carbon::parse("$day {$data['clock_in']}"), Carbon::parse("$day {$data['clock_out']}"), $data['reason'], $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Shift updated.' . ($entry->extra_minutes > 0 ? ' Its extra time is waiting for approval again.' : ''));
    }

    public function storeEntry(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'date'      => ['required', 'date', 'before_or_equal:today'],
            'clock_in'  => ['required', 'date_format:H:i'],
            'clock_out' => ['required', 'date_format:H:i'],
            'reason'    => ['required', 'string', 'max:500'],
        ], ['reason.required' => 'Give a reason for adding this shift.']);

        $day = Carbon::parse($data['date'])->toDateString();
        try {
            $this->clock->addEntry($employee, Carbon::parse("$day {$data['clock_in']}"), Carbon::parse("$day {$data['clock_out']}"), $data['reason'], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Shift added for ' . Carbon::parse($day)->format('D M j') . '.');
    }

    public function destroyEntry(Request $request, TimeEntry $entry)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Give a reason for deleting this shift.']);

        try {
            $this->clock->deleteEntry($entry, $data['reason'], $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Shift deleted.');
    }

    public function lockPeriod(Request $request)
    {
        $period = $this->clock->payPeriodFor($this->dateParam($request));
        try {
            $this->clock->lockPeriod($period, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pay period ' . $period['start']->format('M j') . ' – ' . $period['end']->format('M j') . ' approved and locked.');
    }

    public function unlockPeriod(Request $request)
    {
        $data   = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Give a reason for unlocking.']);
        $period = $this->clock->payPeriodFor($this->dateParam($request));
        $this->clock->unlockPeriod($period, $request->user(), $data['reason']);

        return back()->with('success', 'Pay period unlocked.');
    }

    /** Payroll CSV: one row per employee, or one row per employee per day with ?detail=1. */
    public function export(Request $request)
    {
        $period = $this->clock->payPeriodFor($this->dateParam($request));
        $detail = $request->boolean('detail');
        $locked = (bool) $this->clock->lockFor($period);
        $hours  = fn ($m) => number_format($m / 60, 2, '.', '');

        $lines = [];
        if ($detail) {
            $lines[] = ['Employee #', 'Employee', 'Date', 'Regular hours', 'Overtime 1.5x hours', 'Overtime 2x hours', 'Paid hours', 'Not yet approved hours'];
        } else {
            $lines[] = ['Employee #', 'Employee', 'Period start', 'Period end', 'Regular hours', 'Overtime 1.5x hours', 'Overtime 2x hours', 'Paid hours', 'Not yet approved hours', 'Status'];
        }

        foreach ($this->clock->trackedEmployees(true) as $employee) {
            $summary = $this->clock->periodSummary($employee, $period);
            $t       = $summary['totals'];
            if ($employee->status !== 'active' && $t['worked'] + $t['pending_extra'] === 0) {
                continue;
            }
            if ($detail) {
                foreach ($summary['days'] as $day) {
                    if ($day['entries']->isEmpty()) {
                        continue;
                    }
                    $lines[] = [$employee->employee_number, $employee->full_name, $day['date']->toDateString(),
                        $hours($day['regular']), $hours($day['ot15']), $hours($day['ot2']), $hours($day['paid']),
                        $hours($day['pending_extra'] + $day['ot_pending'])];
                }
            } else {
                $lines[] = [$employee->employee_number, $employee->full_name, $period['start']->toDateString(), $period['end']->toDateString(),
                    $hours($t['regular']), $hours($t['ot15']), $hours($t['ot2']), $hours($t['paid']),
                    $hours($t['pending_extra'] + $t['ot_pending']), $locked ? 'Approved' : 'Not approved yet'];
            }
        }

        $name = 'payroll-' . $period['start']->format('Y-m-d') . '-to-' . $period['end']->format('Y-m-d') . ($detail ? '-daily' : '') . '.csv';

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            foreach ($lines as $line) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $line), ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    private function dateParam(Request $request): Carbon
    {
        try {
            return $request->filled('date') ? Carbon::parse($request->input('date')) : now();
        } catch (\Throwable) {
            return now();
        }
    }
}
