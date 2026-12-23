<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Services\TimeClockService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Clock in / out and My Hours, for employees an admin has set to track time. */
class TimeClockController extends Controller
{
    public function __construct(private TimeClockService $clock) {}

    public function clockIn(Request $request)
    {
        $employee = $this->clock->employeeFor($request->user());
        abort_unless($employee, 403, 'Time tracking is not turned on for your account.');

        try {
            $entry = $this->clock->clockIn($employee, $request->user(), $this->source($request));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = 'Clocked in at ' . $entry->clock_in_at->format('g:i A') . '.';
        if (! $entry->sched_start) {
            $msg .= ' You are not scheduled today, so this time needs admin approval.';
        }

        return back()->with('success', $msg);
    }

    public function clockOut(Request $request)
    {
        $employee = $this->clock->employeeFor($request->user());
        abort_unless($employee, 403, 'Time tracking is not turned on for your account.');

        try {
            $entry = $this->clock->clockOut($employee, $this->source($request));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = 'Clocked out at ' . $entry->clock_out_at->format('g:i A') . '. Counted ' . TimeClockService::hm($entry->counted_minutes) . '.';
        if ($entry->extra_minutes > 0) {
            $msg .= ' ' . TimeClockService::hm($entry->extra_minutes) . ' outside your schedule is waiting for admin approval.';
        }

        return back()->with('success', $msg);
    }

    public function myHours(Request $request)
    {
        $employee = $this->clock->employeeFor($request->user());
        abort_unless($employee, 403, 'Time tracking is not turned on for your account.');

        $data = $this->hoursData($employee, $request->query('date'));

        return view('pages.time-clock.my-hours', $data);
    }

    public function mobileHours(Request $request)
    {
        $employee = $this->clock->employeeFor($request->user());
        abort_unless($employee, 403, 'Time tracking is not turned on for your account.');

        return view('mobile.my-hours', $this->hoursData($employee, $request->query('date')));
    }

    private function hoursData($employee, ?string $date): array
    {
        try {
            $day = $date ? Carbon::parse($date) : now();
        } catch (\Throwable) {
            $day = now();
        }

        $period  = $this->clock->payPeriodFor($day);
        $summary = $this->clock->periodSummary($employee, $period);
        $open    = $this->clock->openEntry($employee);

        return [
            'employee' => $employee,
            'summary'  => $summary,
            'open'     => $open,
            'openCalc' => $open ? $this->clock->calculate($open) : null,
            'today'    => $this->clock->scheduleFor($employee, now()),
            'prevDate' => $period['start']->copy()->subDay()->toDateString(),
            'nextDate' => $period['end']->copy()->addDay()->toDateString(),
            'isCurrent'=> $period['end']->gte(now()->startOfDay()) && $period['start']->lte(now()),
        ];
    }

    private function source(Request $request): string
    {
        return $request->routeIs('mobile.*') ? 'mobile' : 'web';
    }
}
