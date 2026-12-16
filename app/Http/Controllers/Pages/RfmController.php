<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Installer;
use App\Models\Opportunity;
use App\Models\Rfm;
use App\Models\Setting;
use App\Services\RfmBookingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class RfmController extends Controller
{
    public function index(Request $request)
    {
        $q            = trim($request->input('q', ''));
        $status       = $request->input('status', '');
        $estimatorId  = $request->input('estimator_id', '');
        $flooringType = $request->input('flooring_type', '');
        $dateFrom     = $request->input('date_from', '');
        $dateTo       = $request->input('date_to', '');
        $sort         = $request->input('sort', '');
        $dir          = strtolower($request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['scheduled_at', 'status', 'site_city', 'customer_name'];

        $rfmsQuery = Rfm::with(['opportunity.projectManager', 'parentCustomer', 'jobSiteCustomer', 'estimator'])
            ->select('rfms.*')
            ->leftJoin('customers', 'customers.id', '=', 'rfms.parent_customer_id')
            ->when($q, function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('rfms.site_address', 'like', "%{$q}%")
                        ->orWhere('rfms.site_city', 'like', "%{$q}%")
                        ->orWhereHas('parentCustomer', fn ($cq) => $cq->where('company_name', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))
                        ->orWhereHas('estimator', fn ($eq) => $eq->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%"))
                        ->orWhereHas('opportunity', fn ($oq) => $oq->where('job_no', 'like', "%{$q}%"));
                });
            })
            ->when($status,       fn ($query) => $query->where('rfms.status', $status))
            ->when($estimatorId,  fn ($query) => $query->where('rfms.estimator_id', $estimatorId))
            ->when($flooringType, fn ($query) => $query->whereJsonContains('rfms.flooring_type', $flooringType))
            ->when($dateFrom,     fn ($query) => $query->whereDate('rfms.scheduled_at', '>=', $dateFrom))
            ->when($dateTo,       fn ($query) => $query->whereDate('rfms.scheduled_at', '<=', $dateTo));

        if ($sort === 'customer_name') {
            $rfmsQuery->orderByRaw("COALESCE(NULLIF(customers.company_name, ''), customers.name) {$dir}");
        } elseif ($sort && in_array($sort, $allowedSorts, true)) {
            $rfmsQuery->orderBy("rfms.{$sort}", $dir);
        } else {
            $rfmsQuery->orderByDesc('rfms.scheduled_at');
        }

        $rfms = $rfmsQuery->paginate(25)->withQueryString();

        $estimators   = Employee::orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name']);
        $statusOptions = Rfm::STATUSES;
        $flooringTypes = Rfm::FLOORING_TYPES;

        return view('pages.rfms.index', compact(
            'rfms', 'estimators', 'statusOptions', 'flooringTypes',
            'q', 'status', 'estimatorId', 'flooringType', 'dateFrom', 'dateTo',
            'sort', 'dir'
        ));
    }

    public function create(Opportunity $opportunity)
    {
        $estimators = Employee::orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'email', 'phone']);

        $installers = Installer::where('status', 'active')->orderBy('company_name')->get(['id', 'company_name', 'contact_name', 'email', 'mobile', 'phone']);

        $smsRfmBookedEnabled     = (bool) Setting::get('sms_enabled', '0') && (bool) Setting::get('sms_notify_rfm_booked', '0');
        $smsRfmBookedToCustomer  = $smsRfmBookedEnabled && in_array('customer', array_filter(explode(',', Setting::get('sms_rfm_booked_to', 'estimator,pm,installer'))));

        return view('pages.rfms.create', [
            'opportunity'               => $opportunity->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']),
            'estimators'                => $estimators,
            'installers'                => $installers,
            'flooringTypes'             => Rfm::FLOORING_TYPES,
            'emailNotificationsEnabled' => (bool) Setting::get('mail_notifications_enabled', '1'),
            'smsEnabled'                => (bool) Setting::get('sms_enabled', '0'),
            'smsRfmBookedEnabled'       => $smsRfmBookedEnabled,
            'smsRfmBookedToCustomer'    => $smsRfmBookedToCustomer,
        ]);
    }

    public function store(Opportunity $opportunity, Request $request)
    {
        $data = $request->validate([
            'estimator_id'        => ['required', 'integer', 'exists:employees,id'],
            'installer_id'        => ['nullable', 'integer', 'exists:installers,id'],
            'flooring_type'       => ['required', 'array', 'min:1'],
            'flooring_type.*'     => ['string', 'in:' . implode(',', Rfm::FLOORING_TYPES)],
            'scheduled_at'        => ['required', 'date'],
            'site_address'        => ['nullable', 'string', 'max:500'],
            'site_address2'       => ['nullable', 'string', 'max:500'],
            'site_city'           => ['nullable', 'string', 'max:255'],
            'site_province'       => ['nullable', 'string', 'max:100'],
            'site_postal_code'    => ['nullable', 'string', 'max:20'],
            'special_instructions'=> ['nullable', 'string'],
        ], [], ['flooring_type' => 'type', 'flooring_type.*' => 'type']);

        app(RfmBookingService::class)->create($opportunity, $data, $this->notifyFlags($request));

        return redirect()
            ->route('pages.opportunities.show', $opportunity->id)
            ->with('success', 'RFM created successfully.');
    }

    public function show(Opportunity $opportunity, Rfm $rfm)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        $rfm->load(['estimator', 'installer', 'parentCustomer', 'jobSiteCustomer', 'calendarEvent']);

        return view('pages.rfms.show', [
            'opportunity' => $opportunity->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']),
            'rfm'         => $rfm,
        ]);
    }

    public function pdf(Opportunity $opportunity, Rfm $rfm)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        $rfm->load(['estimator', 'installer', 'parentCustomer', 'jobSiteCustomer', 'opportunity.parentCustomer', 'opportunity.jobSiteCustomer', 'opportunity.projectManager']);

        $pdf      = Pdf::loadView('pdf.rfm', compact('rfm'));
        $filename = 'RFM-' . ($opportunity->job_no ? $opportunity->job_no . '-' : '') . $rfm->id . '.pdf';

        return response($pdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    public function edit(Opportunity $opportunity, Rfm $rfm)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        $estimators = Employee::orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'email', 'phone']);

        $installers = Installer::where('status', 'active')
            ->when($rfm->installer_id, fn ($q) => $q->orWhere('id', $rfm->installer_id))
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'contact_name', 'email', 'mobile', 'phone']);

        $smsRfmUpdatedEnabled    = (bool) Setting::get('sms_enabled', '0') && (bool) Setting::get('sms_notify_rfm_updated', '0');
        $smsRfmUpdatedToCustomer = $smsRfmUpdatedEnabled && in_array('customer', array_filter(explode(',', Setting::get('sms_rfm_updated_to', 'estimator,pm,installer'))));

        return view('pages.rfms.edit', [
            'opportunity'               => $opportunity->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']),
            'rfm'                       => $rfm,
            'estimators'                => $estimators,
            'installers'                => $installers,
            'flooringTypes'             => Rfm::FLOORING_TYPES,
            'emailNotificationsEnabled' => (bool) Setting::get('mail_notifications_enabled', '1'),
            'smsEnabled'                => (bool) Setting::get('sms_enabled', '0'),
            'smsRfmUpdatedEnabled'      => $smsRfmUpdatedEnabled,
            'smsRfmUpdatedToCustomer'   => $smsRfmUpdatedToCustomer,
        ]);
    }

    public function update(Opportunity $opportunity, Rfm $rfm, Request $request)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        $data = $request->validate([
            'estimator_id'        => ['required', 'integer', 'exists:employees,id'],
            'installer_id'        => ['nullable', 'integer', 'exists:installers,id'],
            'flooring_type'       => ['required', 'array', 'min:1'],
            'flooring_type.*'     => ['string', 'in:' . implode(',', Rfm::FLOORING_TYPES)],
            'scheduled_at'        => ['required', 'date'],
            'site_address'        => ['nullable', 'string', 'max:500'],
            'site_address2'       => ['nullable', 'string', 'max:500'],
            'site_city'           => ['nullable', 'string', 'max:255'],
            'site_province'       => ['nullable', 'string', 'max:100'],
            'site_postal_code'    => ['nullable', 'string', 'max:20'],
            'special_instructions'=> ['nullable', 'string'],
        ], [], ['flooring_type' => 'type', 'flooring_type.*' => 'type']);

        $rfm->setRelation('opportunity', $opportunity);
        app(RfmBookingService::class)->update($rfm, $data, $this->notifyFlags($request));

        return redirect()
            ->route('pages.opportunities.show', $opportunity->id)
            ->with('success', 'RFM updated.');
    }

    public function updateStatus(Opportunity $opportunity, Rfm $rfm, Request $request)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', Rfm::STATUSES)],
        ]);

        $rfm->setRelation('opportunity', $opportunity);
        app(RfmBookingService::class)->setStatus($rfm, $request->input('status'));

        return back()->with('success', 'RFM status updated.');
    }

    // ── Delete ───────────────────────────────────────────────────────

    public function destroy(Opportunity $opportunity, Rfm $rfm)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        app(RfmBookingService::class)->syncCalendarDelete($rfm);
        $rfm->delete();

        return redirect()
            ->route('pages.opportunities.show', $opportunity->id)
            ->with('success', 'RFM deleted.');
    }

    public function forceDestroy(Opportunity $opportunity, Rfm $rfm)
    {
        abort_if($rfm->opportunity_id !== $opportunity->id, 404);

        app(RfmBookingService::class)->forceDelete($rfm);

        return redirect()
            ->route('pages.opportunities.show', $opportunity->id)
            ->with('success', 'RFM permanently deleted.');
    }

    /** The form's notify checkboxes, in RfmBookingService's terms. */
    private function notifyFlags(Request $request): array
    {
        return [
            'email_estimator' => $request->boolean('notify_estimator'),
            'email_pm'        => $request->boolean('notify_pm'),
            'email_installer' => $request->boolean('notify_installer'),
            'sms_estimator'   => $request->boolean('sms_notify_estimator'),
            'sms_pm'          => $request->boolean('sms_notify_pm'),
            'sms_installer'   => $request->boolean('sms_notify_installer'),
            'sms_customer'    => $request->boolean('sms_notify_customer'),
        ];
    }
}
