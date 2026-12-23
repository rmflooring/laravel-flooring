<?php

use App\Http\Controllers\TwilioSmsWebhookController;
use App\Http\Controllers\MicrosoftCalendarConnectController;
use App\Http\Controllers\Pages\Settings\Integrations\MicrosoftIntegrationController;
use App\Http\Controllers\UserCalendarPreferenceController;
use App\Http\Controllers\CalendarEventController;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

use App\Http\Controllers\ProfileController;

use App\Http\Controllers\Pages\OpportunityController;
use App\Http\Controllers\Pages\OpportunityNoteController;
use App\Http\Controllers\Pages\JobSiteCustomerController;
use App\Http\Controllers\Pages\RfmController;

use App\Http\Controllers\OpportunityDocumentController;
use App\Http\Controllers\Pages\OpportunityMediaController;
use App\Http\Controllers\Pages\OpportunityShareController;
use App\Http\Controllers\SharedMediaController;

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerContactController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\VendorRepController;
use App\Http\Controllers\Admin\InstallerController;
use App\Http\Controllers\Admin\OpportunityDocumentLabelController;
use App\Http\Controllers\Admin\OpportunityDocumentTagController;
use App\Http\Controllers\Admin\OpportunitySourceController;
use App\Http\Controllers\Admin\ProjectManagerController;
use App\Http\Controllers\Admin\LabourTypeController;
use App\Http\Controllers\Admin\LabourItemController;
use App\Http\Controllers\Admin\UnitMeasureController;
use App\Http\Controllers\Admin\CustomerTypeController;

use App\Http\Controllers\Admin\AccountTypeController;
use App\Http\Controllers\Admin\DetailTypeController;
use App\Http\Controllers\Admin\TaxAgencyController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Controllers\Admin\TaxGroupController;
use App\Http\Controllers\Admin\GLAccountController;

use App\Http\Controllers\Admin\ProductTypeController;
use App\Http\Controllers\Admin\ProductLineController;
use App\Http\Controllers\Admin\ProductStyleController;
use App\Http\Controllers\Admin\ProductStylePhotoController;
use App\Http\Controllers\Admin\ProductCatalogController;

use App\Http\Controllers\Admin\EstimateController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Api\EstimateLabourTypeController;
use App\Http\Controllers\Pages\PurchaseOrderController;
use App\Http\Controllers\Pages\SaleStatusController;
use App\Http\Controllers\Pages\WorkOrderController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// Twilio inbound SMS webhook — no auth, no CSRF
Route::post('/webhook/twilio/sms', [TwilioSmsWebhookController::class, 'handle'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('webhook.twilio.sms');

// QuickBooks Online webhook — no auth, no CSRF (verified via intuit-signature header)
Route::post('/webhook/quickbooks', [\App\Http\Controllers\QuickBooksWebhookController::class, 'handle'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('webhook.quickbooks');

// VoIP.ms inbound SMS webhook (shop's main line) — no auth; GET request, so no CSRF
// exemption needed. Authenticity verified via the secret path segment instead.
Route::get('/webhook/voipms/sms/{secret}', [\App\Http\Controllers\VoipMsSmsWebhookController::class, 'handle'])
    ->name('webhook.voipms.sms');

// Public legal pages (no auth required — needed for QBO integration approval)
Route::get('/legal/eula', fn () => view('legal.eula'))->name('legal.eula');
Route::get('/legal/privacy', fn () => view('legal.privacy'))->name('legal.privacy');

// Email tracking pixel — public, no auth
Route::get('/t/{token}', [\App\Http\Controllers\EmailTrackingController::class, 'pixel'])
    ->name('email.tracking.pixel');

// Public QR scan pages — no auth required
Route::get('/scan/line/{productLine}', [\App\Http\Controllers\PublicProductLineController::class, 'show'])
    ->name('scan.product-line');

Route::get('/scan/{sampleId}', [\App\Http\Controllers\PublicSampleController::class, 'show'])
    ->name('scan.sample');

// Public shared media links — no auth required
Route::get('/share/{token}', [SharedMediaController::class, 'show'])
    ->name('share.show');

Route::get('/review/{token}', [\App\Http\Controllers\ReviewController::class, 'show'])
    ->name('review.show');
Route::post('/review/{token}', [\App\Http\Controllers\ReviewController::class, 'submit'])
    ->name('review.submit');

// Showroom visit — customer "manage my appointment" link (no auth; token is the key)
Route::get('/visit/{token}', [\App\Http\Controllers\PublicShowroomVisitController::class, 'show'])
    ->name('showroom-visit.public.show');
Route::post('/visit/{token}/cancel', [\App\Http\Controllers\PublicShowroomVisitController::class, 'cancel'])
    ->middleware('throttle:10,1,visit-cancel')
    ->name('showroom-visit.public.cancel');
Route::post('/visit/{token}/request-change', [\App\Http\Controllers\PublicShowroomVisitController::class, 'requestChange'])
    ->middleware('throttle:10,1,visit-change')
    ->name('showroom-visit.public.request-change');

// E-Signature public signing routes — no auth required
Route::get('/sign/{uuid}', [\App\Http\Controllers\SigningController::class, 'show'])->name('sign.show');
Route::get('/sign/{uuid}/document', [\App\Http\Controllers\SigningController::class, 'document'])->name('sign.document');
Route::post('/sign/{uuid}', [\App\Http\Controllers\SigningController::class, 'sign'])
    ->name('sign.submit')
    ->middleware('throttle:5,1,sign-submit');

// Dashboard (authenticated)
Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');


// Estimate API — tax group rate (used by estimate/sale edit JS)
Route::get('estimates/api/tax-groups/{tax_group}/rate', function (int $tax_group) {
    $rateCol = 'sales_rate';
    foreach (['tax_rate_sales', 'sales_rate'] as $candidate) {
        if (Schema::hasColumn('tax_rates', $candidate)) {
            $rateCol = $candidate;
            break;
        }
    }

    $taxes = \DB::table('tax_rate_group_items as tgi')
        ->join('tax_rates as tr', 'tr.id', '=', 'tgi.tax_rate_id')
        ->where('tgi.tax_rate_group_id', $tax_group)
        ->selectRaw("tr.name as tax_name, tr.$rateCol as tax_rate_sales")
        ->get();

    $rate     = (float) $taxes->sum('tax_rate_sales');
    $group    = \DB::table('tax_rate_groups')->where('id', $tax_group)->first();
    $groupName = (string) (($group->name ?? $group->group_name ?? $group->groupName ?? '') ?: 'Tax');

    return response()->json([
        'group_id'         => $tax_group,
        'group_name'       => $groupName,
        'tax_rate_percent' => $rate,
        'taxes'            => $taxes,
    ]);
})->middleware(['auth'])->name('estimates.api.tax-groups.rate');
/*
|--------------------------------------------------------------------------
| Admin Area
|--------------------------------------------------------------------------
| IMPORTANT:
| - Admin-only = protected by your custom 'admin' middleware
| - Operational (customers/vendors/products/labour) = protected by permissions (role_or_permission)
*/
Route::prefix('admin')
    ->middleware(['auth', 'verified'])
    ->name('admin.')
    ->group(function () {

        /*
        |----------------------------------------
        | Admin-only (true system administration)
        |----------------------------------------
        */
        Route::middleware(['admin'])->group(function () {

            Route::get('/settings', function () {
                return view('admin.settings');
            })->name('settings');

            Route::get('/settings/mail', [\App\Http\Controllers\Admin\MailSettingsController::class, 'index'])
                ->name('settings.mail');
            Route::post('/settings/mail', [\App\Http\Controllers\Admin\MailSettingsController::class, 'update'])
                ->name('settings.mail.update');
            Route::post('/settings/mail/test', [\App\Http\Controllers\Admin\MailSettingsController::class, 'testSend'])
                ->name('settings.mail.test');

            // Track 2 — per-user MS365 mail OAuth (admin-initiated on behalf of a user)
            Route::get('/settings/mail/connect/{user}', [\App\Http\Controllers\Admin\AdminMicrosoftMailConnectController::class, 'redirect'])
                ->name('settings.mail.connect');
            Route::get('/settings/mail/callback', [\App\Http\Controllers\Admin\AdminMicrosoftMailConnectController::class, 'callback'])
                ->name('settings.mail.callback');
            Route::post('/settings/mail/disconnect/{user}', [\App\Http\Controllers\Admin\AdminMicrosoftMailConnectController::class, 'disconnect'])
                ->name('settings.mail.disconnect');
            Route::post('/settings/mail/test-user/{user}', [\App\Http\Controllers\Admin\MailSettingsController::class, 'testUserSend'])
                ->name('settings.mail.test-user');

            // Branding
            Route::get('/settings/branding', [\App\Http\Controllers\Admin\BrandingController::class, 'show'])
                ->name('settings.branding');
            Route::put('/settings/branding', [\App\Http\Controllers\Admin\BrandingController::class, 'update'])
                ->name('settings.branding.update');
            Route::post('/settings/branding/logo', [\App\Http\Controllers\Admin\BrandingController::class, 'uploadLogo'])
                ->name('settings.branding.upload-logo');
            Route::delete('/settings/branding/logo', [\App\Http\Controllers\Admin\BrandingController::class, 'removeLogo'])
                ->name('settings.branding.remove-logo');

            // Email templates (system/admin)
            Route::get('/settings/email-templates', [\App\Http\Controllers\Admin\AdminEmailTemplateController::class, 'index'])
                ->name('settings.email-templates.index');
            Route::post('/settings/email-templates/{type}', [\App\Http\Controllers\Admin\AdminEmailTemplateController::class, 'save'])
                ->name('settings.email-templates.save');
            Route::delete('/settings/email-templates/{type}', [\App\Http\Controllers\Admin\AdminEmailTemplateController::class, 'reset'])
                ->name('settings.email-templates.reset');

            // Installer calendar colors
            Route::get('/settings/installer-colors', [\App\Http\Controllers\Admin\InstallerColorController::class, 'index'])
                ->name('settings.installer-colors');
            Route::post('/settings/installer-colors', [\App\Http\Controllers\Admin\InstallerColorController::class, 'update'])
                ->name('settings.installer-colors.update');
            Route::post('/settings/installer-colors/push', [\App\Http\Controllers\Admin\InstallerColorController::class, 'push'])
                ->name('settings.installer-colors.push');

            // Estimate Excel export — Xactimate codes / description override per product type
            Route::get('/settings/xactimate-export', [\App\Http\Controllers\Admin\XactimateExportSettingsController::class, 'index'])
                ->name('settings.xactimate-export');
            Route::post('/settings/xactimate-export', [\App\Http\Controllers\Admin\XactimateExportSettingsController::class, 'update'])
                ->name('settings.xactimate-export.update');
            Route::get('/settings/xactimate-export/labour-items', [\App\Http\Controllers\Admin\XactimateExportSettingsController::class, 'searchLabourItems'])
                ->name('settings.xactimate-export.labour-items');

            // Calendar entry templates (admin)
            Route::get('/settings/calendar-templates', [\App\Http\Controllers\Admin\AdminCalendarTemplateController::class, 'index'])
                ->name('settings.calendar-templates.index');
            Route::post('/settings/calendar-templates/{type}', [\App\Http\Controllers\Admin\AdminCalendarTemplateController::class, 'save'])
                ->name('settings.calendar-templates.save');
            Route::delete('/settings/calendar-templates/{type}', [\App\Http\Controllers\Admin\AdminCalendarTemplateController::class, 'reset'])
                ->name('settings.calendar-templates.reset');

            Route::get('/settings/sms', [\App\Http\Controllers\Admin\SmsSettingsController::class, 'index'])
                ->name('settings.sms');
            Route::post('/settings/sms', [\App\Http\Controllers\Admin\SmsSettingsController::class, 'update'])
                ->name('settings.sms.update');
            Route::post('/settings/sms/test', [\App\Http\Controllers\Admin\SmsSettingsController::class, 'testSend'])
                ->name('settings.sms.test');
            Route::post('/settings/sms/test-voipms', [\App\Http\Controllers\Admin\SmsSettingsController::class, 'testSendVoipMs'])
                ->name('settings.sms.test-voipms');

            Route::get('/settings/storage', [\App\Http\Controllers\Admin\StorageSettingsController::class, 'index'])
                ->name('settings.storage');
            Route::put('/settings/storage', [\App\Http\Controllers\Admin\StorageSettingsController::class, 'update'])
                ->name('settings.storage.update');
            Route::post('/settings/storage/test', [\App\Http\Controllers\Admin\StorageSettingsController::class, 'test'])
                ->name('settings.storage.test');

            Route::get('/settings/label-printer', [\App\Http\Controllers\Admin\LabelPrinterController::class, 'index'])
                ->name('settings.label-printer');
            Route::put('/settings/label-printer', [\App\Http\Controllers\Admin\LabelPrinterController::class, 'update'])
                ->name('settings.label-printer.update');

            Route::get('/settings/shop', [\App\Http\Controllers\Admin\ShopSettingsController::class, 'index'])
                ->name('settings.shop');
            Route::put('/settings/shop', [\App\Http\Controllers\Admin\ShopSettingsController::class, 'update'])
                ->name('settings.shop.update');

            // Time tracking: settings, who clocks in, approved schedules
            Route::prefix('time-tracking')->name('time-tracking.')->controller(\App\Http\Controllers\Admin\TimeTrackingController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::put('/settings', 'updateSettings')->name('settings');
                Route::put('/employees/{employee}', 'updateEmployee')->name('employee');
                Route::get('/employees/{employee}/schedule', 'schedule')->name('schedule');
                Route::put('/employees/{employee}/schedule', 'updateSchedule')->name('schedule.update');
                Route::post('/employees/{employee}/overrides', 'storeOverride')->name('overrides.store');
                Route::delete('/employees/{employee}/overrides/{override}', 'destroyOverride')->name('overrides.destroy');

                // Approvals, timesheets, corrections, pay period lock, payroll export
                Route::get('/approvals', 'approvals')->name('approvals');
                Route::post('/entries/{entry}/review-extra', 'reviewExtra')->name('entries.review-extra');
                Route::post('/entries/{entry}/confirm-auto-closed', 'confirmAutoClosed')->name('entries.confirm-auto-closed');
                Route::put('/entries/{entry}', 'updateEntry')->name('entries.update');
                Route::delete('/entries/{entry}', 'destroyEntry')->name('entries.destroy');
                Route::post('/employees/{employee}/review-overtime', 'reviewOvertime')->name('review-overtime');
                Route::post('/employees/{employee}/entries', 'storeEntry')->name('entries.store');
                Route::get('/timesheets', 'timesheets')->name('timesheets');
                Route::get('/timesheets/export', 'export')->name('export');
                Route::post('/timesheets/lock', 'lockPeriod')->name('lock');
                Route::post('/timesheets/unlock', 'unlockPeriod')->name('unlock');
                Route::get('/timesheets/{employee}', 'employeeTimesheet')->name('employee-timesheet');
            });

            Route::get('/settings/sms-templates', [\App\Http\Controllers\Admin\AdminSmsTemplateController::class, 'index'])
                ->name('settings.sms-templates.index');
            Route::post('/settings/sms-templates/{type}', [\App\Http\Controllers\Admin\AdminSmsTemplateController::class, 'save'])
                ->name('settings.sms-templates.save');
            Route::delete('/settings/sms-templates/{type}', [\App\Http\Controllers\Admin\AdminSmsTemplateController::class, 'reset'])
                ->name('settings.sms-templates.reset');

            // AI Agent System — settings
            Route::get('/settings/agent', [\App\Http\Controllers\Admin\AgentSettingsController::class, 'index'])
                ->name('settings.agent');
            Route::put('/settings/agent', [\App\Http\Controllers\Admin\AgentSettingsController::class, 'update'])
                ->name('settings.agent.update');
            Route::post('/settings/agent/senders', [\App\Http\Controllers\Admin\AgentEmailSenderController::class, 'store'])
                ->name('settings.agent.senders.store');
            Route::put('/settings/agent/senders/{sender}', [\App\Http\Controllers\Admin\AgentEmailSenderController::class, 'update'])
                ->name('settings.agent.senders.update');
            Route::delete('/settings/agent/senders/{sender}', [\App\Http\Controllers\Admin\AgentEmailSenderController::class, 'destroy'])
                ->name('settings.agent.senders.destroy');

            // AI Agent System — task dashboard
            Route::get('/agent/activity', [\App\Http\Controllers\Admin\AgentActivityController::class, 'activity'])
                ->name('agent.activity');
            Route::get('/agent/usage', [\App\Http\Controllers\Admin\AgentActivityController::class, 'usage'])
                ->name('agent.usage');
            Route::get('/agent/tasks', [\App\Http\Controllers\Admin\AgentTaskController::class, 'index'])
                ->name('agent.tasks.index');
            Route::get('/agent/tasks/{agentTask}', [\App\Http\Controllers\Admin\AgentTaskController::class, 'show'])
                ->name('agent.tasks.show');
            Route::post('/agent/tasks/{agentTask}/reply', [\App\Http\Controllers\Admin\AgentTaskController::class, 'reply'])
                ->name('agent.tasks.reply');
            Route::post('/agent/tasks/{agentTask}/undo', [\App\Http\Controllers\Admin\AgentTaskController::class, 'undo'])
                ->name('agent.tasks.undo');

            // QuickBooks Online
            Route::get('/settings/quickbooks', [\App\Http\Controllers\Admin\QuickBooksController::class, 'index'])
                ->name('settings.quickbooks');
            Route::get('/settings/quickbooks/connect', [\App\Http\Controllers\Admin\QuickBooksController::class, 'connect'])
                ->name('settings.quickbooks.connect');
            Route::get('/settings/quickbooks/callback', [\App\Http\Controllers\Admin\QuickBooksController::class, 'callback'])
                ->name('settings.quickbooks.callback');
            Route::post('/settings/quickbooks/disconnect', [\App\Http\Controllers\Admin\QuickBooksController::class, 'disconnect'])
                ->name('settings.quickbooks.disconnect');
            Route::post('/settings/quickbooks/settings', [\App\Http\Controllers\Admin\QuickBooksController::class, 'saveSettings'])
                ->name('settings.quickbooks.save-settings');

            Route::resource('users', UserController::class);
            Route::resource('roles', RoleController::class);

            Route::resource('account-types', AccountTypeController::class)->names('account_types');
            Route::resource('detail-types', DetailTypeController::class)->names('detail_types');
            Route::resource('gl-accounts', GLAccountController::class)->names('gl_accounts');
            Route::resource('tax-agencies', TaxAgencyController::class)->names('tax_agencies');
            Route::resource('tax-rates', TaxRateController::class)->names('tax_rates');
			Route::get('tax', function () {
				return view('admin.tax.index');
			})->name('tax.index');

            Route::resource('unit-measures', UnitMeasureController::class)->names('unit_measures');
            Route::resource('customer-types', CustomerTypeController::class)->names('customer_types');

            Route::prefix('ajax/gl-accounts')->group(function () {
                Route::get('detail-types', [GLAccountController::class, 'getDetailTypes'])
                    ->name('gl_accounts.detail_types');

                Route::get('parent-accounts', [GLAccountController::class, 'getParentAccounts'])
                    ->name('gl_accounts.parent_accounts');
            });

            //freight management
			Route::get('/freight-items', [\App\Http\Controllers\Admin\FreightItemController::class, 'index'])
			  ->name('freight_items.index');

			Route::post('/freight-items', [\App\Http\Controllers\Admin\FreightItemController::class, 'store'])
			  ->name('freight_items.store');

			Route::put('/freight-items/{freightItem}', [\App\Http\Controllers\Admin\FreightItemController::class, 'update'])
			  ->name('freight_items.update');

            // Payments (received) — unified deposits + invoice payments
            Route::get('/payments', [\App\Http\Controllers\Admin\PaymentController::class, 'index'])
                ->name('payments.index');

            // Deposits (SalePayment) admin detail/edit — declared before the generic {payment} routes below
            Route::get('/payments/deposits/{deposit}', [\App\Http\Controllers\Admin\PaymentController::class, 'depositShow'])
                ->name('payments.deposits.show');

            Route::get('/payments/deposits/{deposit}/edit', [\App\Http\Controllers\Admin\PaymentController::class, 'depositEdit'])
                ->name('payments.deposits.edit');

            Route::put('/payments/deposits/{deposit}', [\App\Http\Controllers\Admin\PaymentController::class, 'depositUpdate'])
                ->name('payments.deposits.update');

            Route::get('/payments/{payment}', [\App\Http\Controllers\Admin\PaymentController::class, 'show'])
                ->name('payments.show');

            Route::get('/payments/{payment}/edit', [\App\Http\Controllers\Admin\PaymentController::class, 'edit'])
                ->name('payments.edit');

            Route::put('/payments/{payment}', [\App\Http\Controllers\Admin\PaymentController::class, 'update'])
                ->name('payments.update');

            // Knowledge Base (staff chat agent) — admin-only writes
            Route::post('/knowledge/extract-pdf', [\App\Http\Controllers\Admin\KnowledgeEntryController::class, 'extractPdf'])
                ->name('knowledge.extract-pdf');
            Route::resource('knowledge', \App\Http\Controllers\Admin\KnowledgeEntryController::class)
                ->except(['show']);

            // Knowledge Agent Settings — role -> live-data-tool access matrix
            Route::get('/settings/knowledge-agent', [\App\Http\Controllers\Admin\KnowledgeAgentSettingsController::class, 'index'])
                ->name('settings.knowledge-agent');
            Route::put('/settings/knowledge-agent', [\App\Http\Controllers\Admin\KnowledgeAgentSettingsController::class, 'update'])
                ->name('settings.knowledge-agent.update');

            // Audit Log
            Route::get('/audits', [\App\Http\Controllers\Admin\AuditController::class, 'index'])
                ->name('audits.index');

            Route::get('/audits/{audit}', [\App\Http\Controllers\Admin\AuditController::class, 'show'])
                ->name('audits.show');

        });

        /*
        |----------------------------------------
        | Operational Management (permission-based)
        |----------------------------------------
        */

        // Employees
        Route::resource('employees', EmployeeController::class)
            ->middleware('role_or_permission:admin|view employees')
            ->names([
                'index'   => 'employees.index',
                'create'  => 'employees.create',
                'store'   => 'employees.store',
                'show'    => 'employees.show',
                'edit'    => 'employees.edit',
                'update'  => 'employees.update',
                'destroy' => 'employees.destroy',
            ]);
		
		Route::patch('employees/{employee}/restore', [EmployeeController::class, 'restore'])
			->name('employees.restore')
			->middleware('role_or_permission:admin|edit employees');
		
        // Customers
        Route::get('customers', [CustomerController::class, 'index'])
            ->middleware('role_or_permission:admin|view customers')
            ->name('customers.index');

        Route::get('customers/create', [CustomerController::class, 'create'])
            ->middleware('role_or_permission:admin|create customers')
            ->name('customers.create');

        Route::post('customers', [CustomerController::class, 'store'])
            ->middleware('role_or_permission:admin|create customers')
            ->name('customers.store');

        Route::get('customers/{customer}', [CustomerController::class, 'show'])
            ->middleware('role_or_permission:admin|view customers')
            ->name('customers.show');

        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.edit');

        Route::put('customers/{customer}', [CustomerController::class, 'update'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.update');

        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])
            ->middleware('role_or_permission:admin|delete customers')
            ->name('customers.destroy');

        Route::post('customers/{customer}/deactivate', [CustomerController::class, 'deactivate'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.deactivate');

        Route::patch('customers/{customer}/sms-opt-out', [CustomerController::class, 'toggleSmsOptOut'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.sms-opt-out.toggle');

        Route::post('customers/{customer}/push-to-qbo', [CustomerController::class, 'pushToQbo'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.push-to-qbo');

        Route::post('customers/{customer}/payments', [CustomerController::class, 'storeSplitPayment'])
            ->middleware('role_or_permission:admin|edit invoices')
            ->name('customers.payments.store');

        // Customer payments (one payment split across sales / invoices / credit)
        Route::get('customer-payments/{customerPayment}', [\App\Http\Controllers\Admin\CustomerPaymentController::class, 'show'])
            ->middleware('role_or_permission:admin|view invoices')
            ->name('customer-payments.show');

        Route::post('customer-payments/{customerPayment}/push-to-qbo', [\App\Http\Controllers\Admin\CustomerPaymentController::class, 'pushToQbo'])
            ->middleware('role_or_permission:admin|edit invoices')
            ->name('customer-payments.push-to-qbo');

        Route::delete('customer-payments/{customerPayment}', [\App\Http\Controllers\Admin\CustomerPaymentController::class, 'destroy'])
            ->middleware('role_or_permission:admin|delete invoices')
            ->name('customer-payments.destroy');

        // Customer Credits
        Route::get('customer-credits', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'index'])
            ->middleware('role_or_permission:admin|view customer credits')
            ->name('customer-credits.index');

        Route::post('customers/{customer}/credits', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'store'])
            ->middleware('role_or_permission:admin|issue customer credits')
            ->name('customers.credits.store');

        Route::post('customer-credits/{customerCredit}/void', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'void'])
            ->middleware('role_or_permission:admin|issue customer credits')
            ->name('customer-credits.void');

        Route::post('customer-credits/{customerCredit}/push-to-qbo', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'pushToQbo'])
            ->middleware('role_or_permission:admin|issue customer credits')
            ->name('customer-credits.push-to-qbo');

        Route::post('customer-credits/{customerCredit}/refund', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'refund'])
            ->middleware('role_or_permission:admin|issue customer credits')
            ->name('customer-credits.refund');

        Route::post('customer-credit-refunds/{application}/push-to-qbo', [\App\Http\Controllers\Pages\CustomerCreditController::class, 'pushRefundToQbo'])
            ->middleware('role_or_permission:admin|issue customer credits')
            ->name('customer-credit-refunds.push-to-qbo');

        // Customer Contacts
        Route::post('customers/{customer}/contacts', [CustomerContactController::class, 'store'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.contacts.store');

        Route::put('customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'update'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.contacts.update');

        Route::delete('customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'destroy'])
            ->middleware('role_or_permission:admin|edit customers')
            ->name('customers.contacts.destroy');

        // Project Managers
        Route::resource('project-managers', ProjectManagerController::class)
            ->middleware('role_or_permission:admin|view project managers')
            ->names([
                'index'   => 'project_managers.index',
                'create'  => 'project_managers.create',
                'store'   => 'project_managers.store',
                'show'    => 'project_managers.show',
                'edit'    => 'project_managers.edit',
                'update'  => 'project_managers.update',
                'destroy' => 'project_managers.destroy',
            ]);

		// Tax Groups
		Route::get('tax-groups', [\App\Http\Controllers\Admin\TaxGroupController::class, 'index'])
			->middleware('role_or_permission:admin|view tax groups')
			->name('tax_groups.index');

		Route::get('tax-groups/create', [\App\Http\Controllers\Admin\TaxGroupController::class, 'create'])
			->middleware('role_or_permission:admin|create tax groups')
			->name('tax_groups.create');

		Route::post('tax-groups', [\App\Http\Controllers\Admin\TaxGroupController::class, 'store'])
			->middleware('role_or_permission:admin|create tax groups')
			->name('tax_groups.store');

		Route::get('tax-groups/{tax_group}', [\App\Http\Controllers\Admin\TaxGroupController::class, 'show'])
			->middleware('role_or_permission:admin|view tax groups')
			->name('tax_groups.show');

		Route::get('tax-groups/{tax_group}/edit', [\App\Http\Controllers\Admin\TaxGroupController::class, 'edit'])
			->middleware('role_or_permission:admin|edit tax groups')
			->name('tax_groups.edit');

		Route::put('tax-groups/{tax_group}', [\App\Http\Controllers\Admin\TaxGroupController::class, 'update'])
			->middleware('role_or_permission:admin|edit tax groups')
			->name('tax_groups.update');

		Route::delete('tax-groups/{tax_group}', [\App\Http\Controllers\Admin\TaxGroupController::class, 'destroy'])
			->middleware('role_or_permission:admin|delete tax groups')
			->name('tax_groups.destroy');
		
		Route::post('tax-groups/{tax_group}/restore', [TaxGroupController::class, 'restore'])
			->middleware('role_or_permission:admin|edit tax groups')
			->name('tax_groups.restore');

        // Vendors
        Route::resource('vendors', VendorController::class)
            ->middleware('role_or_permission:admin|view vendors')
            ->names([
                'index'   => 'vendors.index',
                'create'  => 'vendors.create',
                'store'   => 'vendors.store',
                'show'    => 'vendors.show',
                'edit'    => 'vendors.edit',
                'update'  => 'vendors.update',
                'destroy' => 'vendors.destroy',
            ]);

        Route::post('vendors/{vendor}/push-to-qbo', [\App\Http\Controllers\Admin\VendorController::class, 'pushToQbo'])
            ->name('vendors.push-to-qbo')
            ->middleware('role_or_permission:admin|edit vendors');

        Route::get('vendors/{vendor}/transactions', [\App\Http\Controllers\Admin\VendorController::class, 'transactions'])
            ->name('vendors.transactions')
            ->middleware('role_or_permission:admin|view vendors');

        Route::resource('vendor-reps', VendorRepController::class)
            ->middleware('role_or_permission:admin|view vendor reps')
            ->names([
                'index'   => 'vendor_reps.index',
                'create'  => 'vendor_reps.create',
                'store'   => 'vendor_reps.store',
                'show'    => 'vendor_reps.show',
                'edit'    => 'vendor_reps.edit',
                'update'  => 'vendor_reps.update',
                'destroy' => 'vendor_reps.destroy',
            ]);

        // General Conditions (used in sign-offs, estimates, sales, etc.)
        Route::post('conditions/defaults', [\App\Http\Controllers\Admin\ConditionController::class, 'saveDefaults'])
            ->middleware('role_or_permission:admin')
            ->name('conditions.defaults');
        Route::resource('conditions', \App\Http\Controllers\Admin\ConditionController::class)
            ->middleware('role_or_permission:admin')
            ->names([
                'index'   => 'conditions.index',
                'store'   => 'conditions.store',
                'edit'    => 'conditions.edit',
                'update'  => 'conditions.update',
                'destroy' => 'conditions.destroy',
            ])
            ->except(['show', 'create']);

        // Document Templates
        Route::resource('document-templates', \App\Http\Controllers\Admin\DocumentTemplateController::class)
            ->middleware('role_or_permission:admin')
            ->names([
                'index'   => 'document-templates.index',
                'create'  => 'document-templates.create',
                'store'   => 'document-templates.store',
                'edit'    => 'document-templates.edit',
                'update'  => 'document-templates.update',
                'destroy' => 'document-templates.destroy',
            ])
            ->except(['show']);

        // Payment Terms
        Route::resource('payment-terms', \App\Http\Controllers\Admin\PaymentTermController::class)
            ->middleware('role_or_permission:admin')
            ->names([
                'index'   => 'payment-terms.index',
                'store'   => 'payment-terms.store',
                'edit'    => 'payment-terms.edit',
                'update'  => 'payment-terms.update',
                'destroy' => 'payment-terms.destroy',
            ])
            ->only(['index', 'store', 'edit', 'update', 'destroy']);

        // Opportunity Document Labels
        Route::resource('opportunity-document-labels', OpportunityDocumentLabelController::class)
            ->middleware('role_or_permission:admin|manage document labels')
            ->names([
                'index'   => 'opportunity_document_labels.index',
                'store'   => 'opportunity_document_labels.store',
                'edit'    => 'opportunity_document_labels.edit',
                'update'  => 'opportunity_document_labels.update',
                'destroy' => 'opportunity_document_labels.destroy',
            ])
            ->only(['index', 'store', 'edit', 'update', 'destroy']);

        // Opportunity Document Tags
        Route::resource('opportunity-document-tags', OpportunityDocumentTagController::class)
            ->middleware('role_or_permission:admin|manage document tags')
            ->names([
                'index'   => 'opportunity_document_tags.index',
                'store'   => 'opportunity_document_tags.store',
                'edit'    => 'opportunity_document_tags.edit',
                'update'  => 'opportunity_document_tags.update',
                'destroy' => 'opportunity_document_tags.destroy',
            ])
            ->only(['index', 'store', 'edit', 'update', 'destroy']);

        // Opportunity Sources (job/marketing source tracking)
        Route::resource('opportunity-sources', OpportunitySourceController::class)
            ->middleware('role_or_permission:admin|manage opportunity sources')
            ->names([
                'index'   => 'opportunity_sources.index',
                'store'   => 'opportunity_sources.store',
                'edit'    => 'opportunity_sources.edit',
                'update'  => 'opportunity_sources.update',
                'destroy' => 'opportunity_sources.destroy',
            ])
            ->only(['index', 'store', 'edit', 'update', 'destroy']);

        // Accounts Payable — Vendor Credit Memos
        Route::middleware('role_or_permission:admin|view vendor credits')->group(function () {
            Route::resource('vendor-credits', \App\Http\Controllers\Admin\VendorCreditMemoController::class)
                ->names([
                    'index'   => 'vendor-credits.index',
                    'create'  => 'vendor-credits.create',
                    'store'   => 'vendor-credits.store',
                    'show'    => 'vendor-credits.show',
                    'edit'    => 'vendor-credits.edit',
                    'update'  => 'vendor-credits.update',
                    'destroy' => 'vendor-credits.destroy',
                ]);
            Route::post('vendor-credits/{vendorCredit}/void', [\App\Http\Controllers\Admin\VendorCreditMemoController::class, 'void'])
                ->name('vendor-credits.void');
            Route::post('vendor-credits/{vendorCredit}/mark-applied', [\App\Http\Controllers\Admin\VendorCreditMemoController::class, 'markApplied'])
                ->name('vendor-credits.mark-applied');
            Route::post('vendor-credits/{vendorCredit}/push-to-qbo', [\App\Http\Controllers\Admin\VendorCreditMemoController::class, 'pushToQbo'])
                ->name('vendor-credits.push-to-qbo');
        });

        // Accounts Payable — Bills
        Route::middleware('role_or_permission:admin|view bills')->group(function () {
            Route::get('bills/aging', [\App\Http\Controllers\Admin\BillController::class, 'aging'])
                ->name('bills.aging');
            Route::resource('bills', \App\Http\Controllers\Admin\BillController::class)
                ->names([
                    'index'   => 'bills.index',
                    'create'  => 'bills.create',
                    'store'   => 'bills.store',
                    'show'    => 'bills.show',
                    'edit'    => 'bills.edit',
                    'update'  => 'bills.update',
                    'destroy' => 'bills.destroy',
                ]);
            Route::post('bills/{bill}/void', [\App\Http\Controllers\Admin\BillController::class, 'void'])
                ->name('bills.void');
            Route::post('bills/{bill}/mark-paid', [\App\Http\Controllers\Admin\BillController::class, 'markPaid'])
                ->name('bills.mark-paid');
            Route::post('bills/{bill}/push-to-qbo', [\App\Http\Controllers\Admin\BillController::class, 'pushToQbo'])
                ->name('bills.push-to-qbo');
            Route::post('bills/{bill}/documents', [\App\Http\Controllers\Admin\BillDocumentController::class, 'store'])
                ->name('bills.documents.store');
            Route::delete('bills/{bill}/documents/{document}', [\App\Http\Controllers\Admin\BillDocumentController::class, 'destroy'])
                ->name('bills.documents.destroy');
            Route::get('bills/{bill}/documents/{document}/download', [\App\Http\Controllers\Admin\BillDocumentController::class, 'download'])
                ->name('bills.documents.download');
        });

        // Signing Requests
        Route::get('signing-requests', [\App\Http\Controllers\Admin\SigningRequestController::class, 'index'])
            ->name('signing-requests.index')
            ->middleware('role_or_permission:admin|manage signing requests');
        Route::post('signing-requests/{signingRequest}/cancel', [\App\Http\Controllers\Admin\SigningRequestController::class, 'cancel'])
            ->name('signing-requests.cancel')
            ->middleware('role_or_permission:admin|manage signing requests');
        Route::post('signing-requests/{signingRequest}/resend', [\App\Http\Controllers\Admin\SigningRequestController::class, 'resend'])
            ->name('signing-requests.resend')
            ->middleware('role_or_permission:admin|manage signing requests');
        Route::get('signing-requests/{signingRequest}/download', [\App\Http\Controllers\Admin\SigningRequestController::class, 'download'])
            ->name('signing-requests.download')
            ->middleware('role_or_permission:admin|manage signing requests');

        // Installers
        Route::resource('installers', InstallerController::class)
            ->middleware('role_or_permission:admin|view installers')
            ->names([
                'index'   => 'installers.index',
                'create'  => 'installers.create',
                'store'   => 'installers.store',
                'show'    => 'installers.show',
                'edit'    => 'installers.edit',
                'update'  => 'installers.update',
                'destroy' => 'installers.destroy',
            ]);

        // Labour
        Route::resource('labour-types', LabourTypeController::class)
            ->middleware('role_or_permission:admin|view labour types')
            ->names([
                'index'   => 'labour_types.index',
                'create'  => 'labour_types.create',
                'store'   => 'labour_types.store',
                'show'    => 'labour_types.show',
                'edit'    => 'labour_types.edit',
                'update'  => 'labour_types.update',
                'destroy' => 'labour_types.destroy',
            ]);

        Route::resource('labour-items', LabourItemController::class)
            ->middleware('role_or_permission:admin|view labour items')
            ->names([
                'index'   => 'labour_items.index',
                'create'  => 'labour_items.create',
                'store'   => 'labour_items.store',
                'show'    => 'labour_items.show',
                'edit'    => 'labour_items.edit',
                'update'  => 'labour_items.update',
                'destroy' => 'labour_items.destroy',
            ]);
        Route::post('labour-items/{id}/restore', [LabourItemController::class, 'restore'])
            ->middleware('role_or_permission:admin|delete labour items')
            ->name('labour_items.restore');
        Route::delete('labour-items/{id}/force', [LabourItemController::class, 'forceDestroy'])
            ->middleware('role_or_permission:admin')
            ->name('labour_items.force-destroy');

        // Products
        Route::get('products', [ProductCatalogController::class, 'index'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('products.index');

        Route::resource('product-types', ProductTypeController::class)
            ->middleware('role_or_permission:admin|view product types')
            ->names([
                'index'   => 'product_types.index',
                'create'  => 'product_types.create',
                'store'   => 'product_types.store',
                'show'    => 'product_types.show',
                'edit'    => 'product_types.edit',
                'update'  => 'product_types.update',
                'destroy' => 'product_types.destroy',
            ]);

        Route::get('product-lines/import', [ProductLineController::class, 'importForm'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.import');
        Route::get('product-lines/import/template', [ProductLineController::class, 'importTemplate'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.import.template');
        Route::post('product-lines/import', [ProductLineController::class, 'importStore'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.import.store');

        Route::resource('product-lines', ProductLineController::class)
            ->middleware('role_or_permission:admin|view product lines')
            ->names([
                'index'   => 'product_lines.index',
                'create'  => 'product_lines.create',
                'store'   => 'product_lines.store',
                'show'    => 'product_lines.show',
                'edit'    => 'product_lines.edit',
                'update'  => 'product_lines.update',
                'destroy' => 'product_lines.destroy',
            ]);
        Route::post('product-lines/{product_line}/archive', [ProductLineController::class, 'archive'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.archive');
        Route::post('product-lines/{product_line}/unarchive', [ProductLineController::class, 'unarchive'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.unarchive');
        Route::post('product-lines/{product_line}/duplicate', [ProductLineController::class, 'duplicate'])
            ->middleware('role_or_permission:admin|view product lines')
            ->name('product_lines.duplicate');

        Route::post('product-lines/{product_line}/product-styles/bulk-update', [ProductStyleController::class, 'bulkUpdate'])
            ->middleware('role_or_permission:admin|edit product styles')
            ->name('product_styles.bulk_update');

        Route::resource('product-lines/{product_line}/product-styles', ProductStyleController::class)
            ->middleware('role_or_permission:admin|view product styles')
            ->names([
                'index'   => 'product_styles.index',
                'create'  => 'product_styles.create',
                'store'   => 'product_styles.store',
                'show'    => 'product_styles.show',
                'edit'    => 'product_styles.edit',
                'update'  => 'product_styles.update',
                'destroy' => 'product_styles.destroy',
            ])
            ->parameters(['product_line' => 'product_line']);

        Route::post('product-lines/{product_line}/product-styles/{style}/archive', [ProductStyleController::class, 'archive'])
            ->middleware('role_or_permission:admin|view product styles')
            ->name('product_styles.archive');
        Route::post('product-lines/{product_line}/product-styles/{style}/unarchive', [ProductStyleController::class, 'unarchive'])
            ->middleware('role_or_permission:admin|view product styles')
            ->name('product_styles.unarchive');

        Route::post('product-lines/{product_line}/product-styles/{style}/duplicate', [ProductStyleController::class, 'duplicate'])
            ->middleware('role_or_permission:admin|view product styles')
            ->name('product_styles.duplicate');

        // Style photos
        Route::post('product-lines/{product_line}/product-styles/{style}/photos', [ProductStylePhotoController::class, 'store'])
            ->middleware('role_or_permission:admin|edit product styles')
            ->name('product_styles.photos.store');
        Route::delete('product-lines/{product_line}/product-styles/{style}/photos/{photo}', [ProductStylePhotoController::class, 'destroy'])
            ->middleware('role_or_permission:admin|edit product styles')
            ->name('product_styles.photos.destroy');
        Route::post('product-lines/{product_line}/product-styles/{style}/photos/{photo}/primary', [ProductStylePhotoController::class, 'setPrimary'])
            ->middleware('role_or_permission:admin|edit product styles')
            ->name('product_styles.photos.primary');

        /*
        |----------------------------------------
        | Reports
        |----------------------------------------
        */
        // Reports — index accessible if user has any report permission; each sub-report checks its own
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\ReportController::class, 'index'])
                ->name('index')
                ->middleware('admin_or_permission:view reports,view sales report,view invoices report,view revenue report,view purchase orders report,view aging estimates report,view unconverted estimates report');
            Route::get('/sales', [\App\Http\Controllers\Admin\ReportController::class, 'sales'])
                ->name('sales')
                ->middleware('admin_or_permission:view reports,view sales report');
            Route::get('/invoices', [\App\Http\Controllers\Admin\ReportController::class, 'invoices'])
                ->name('invoices')
                ->middleware('admin_or_permission:view reports,view invoices report');
            Route::get('/revenue', [\App\Http\Controllers\Admin\ReportController::class, 'revenue'])
                ->name('revenue')
                ->middleware('admin_or_permission:view reports,view revenue report');
            Route::get('/purchase-orders', [\App\Http\Controllers\Admin\ReportController::class, 'purchaseOrders'])
                ->name('purchaseOrders')
                ->middleware('admin_or_permission:view reports,view purchase orders report');
            Route::get('/aging-estimates', [\App\Http\Controllers\Admin\ReportController::class, 'agingEstimates'])
                ->name('agingEstimates')
                ->middleware('admin_or_permission:view reports,view aging estimates report');
            Route::get('/unconverted-estimates', [\App\Http\Controllers\Admin\ReportController::class, 'unconvertedEstimates'])
                ->name('unconvertedEstimates')
                ->middleware('admin_or_permission:view reports,view unconverted estimates report');
            Route::post('/unconverted-estimates/pdf', [\App\Http\Controllers\Admin\ReportController::class, 'unconvertedEstimatesPdf'])
                ->name('unconvertedEstimatesPdf')
                ->middleware('admin_or_permission:view reports,view unconverted estimates report');
            Route::post('/unconverted-estimates/email', [\App\Http\Controllers\Admin\ReportController::class, 'unconvertedEstimatesEmail'])
                ->name('unconvertedEstimatesEmail')
                ->middleware('admin_or_permission:view reports,view unconverted estimates report');
        });

        // Estimate follow-up actions (from aging estimates report)
        Route::prefix('estimates/{estimate}/follow-up')->name('estimates.follow-up.')
            ->middleware('role_or_permission:admin|view estimates')
            ->group(function () {
                Route::get('/draft',        [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'draft'])->name('draft');
                Route::post('/email',       [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'sendEmail'])->name('email');
                Route::post('/sms',         [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'sendSms'])->name('sms');
                Route::post('/note',        [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'logNote'])->name('note');
                Route::post('/close',       [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'markClosed'])->name('close');
                Route::post('/reopen',      [\App\Http\Controllers\Admin\EstimateFollowUpController::class, 'reopen'])->name('reopen');
            });

    });

/*
|--------------------------------------------------------------------------
| Staff Pages Area
|--------------------------------------------------------------------------
*/
Route::prefix('pages')
    ->middleware(['auth', 'verified'])
    ->name('pages.')
    ->group(function () {
        // Opportunity API (static routes before the {opportunity} wildcard)
        Route::get('opportunities/api/parent-customers', [OpportunityController::class, 'searchParentCustomers'])
            ->name('opportunities.api.parent-customers.search');
        Route::post('opportunities/api/parent-customers', [OpportunityController::class, 'storeParentCustomer'])
            ->middleware('role_or_permission:admin|create customers')
            ->name('opportunities.api.parent-customers.store');

        // Time clock (only employees an admin has set to track time; checked in the controller)
        Route::post('time-clock/in', [\App\Http\Controllers\Pages\TimeClockController::class, 'clockIn'])->name('time-clock.in');
        Route::post('time-clock/out', [\App\Http\Controllers\Pages\TimeClockController::class, 'clockOut'])->name('time-clock.out');
        Route::get('my-hours', [\App\Http\Controllers\Pages\TimeClockController::class, 'myHours'])->name('time-clock.my-hours');

        Route::resource('opportunities', OpportunityController::class);
        Route::post('opportunities/{opportunity}/deactivate', [OpportunityController::class, 'deactivate'])
            ->name('opportunities.deactivate');

        // Agent page — staff ask Claude to look things up (and later do things) in FM.
        // Every tool re-checks the user's own permissions; this gate is just the page.
        Route::middleware('role_or_permission:admin|view opportunities')->group(function () {
            Route::get('agent', [\App\Http\Controllers\Pages\AgentController::class, 'index'])->name('agent.index');
            Route::post('agent/send', [\App\Http\Controllers\Pages\AgentController::class, 'send'])->name('agent.send');
            Route::get('agent/chats/{agentChat}', [\App\Http\Controllers\Pages\AgentController::class, 'show'])->name('agent.show');
            Route::post('agent/chats/{agentChat}/archive', [\App\Http\Controllers\Pages\AgentController::class, 'archive'])->name('agent.archive');
            Route::post('agent/chats/{agentChat}/unarchive', [\App\Http\Controllers\Pages\AgentController::class, 'unarchive'])->name('agent.unarchive');
            Route::post('agent/actions/{agentAction}/undo', [\App\Http\Controllers\Pages\AgentController::class, 'undo'])->name('agent.actions.undo');
            Route::get('agent/files/{agentChatFile}', [\App\Http\Controllers\Pages\AgentController::class, 'file'])->name('agent.files.show');
        });

        // Staff knowledge chat agent — open to any authenticated staff member; actual
        // scoping (which tools, which knowledge entries) happens per-call server-side.
        Route::get('knowledge-chat', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'index'])
            ->name('knowledge-chat.index');
        Route::post('knowledge-chat/ask', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'ask'])
            ->name('knowledge-chat.ask');
        Route::post('knowledge-chat/{agentQuery}/feedback', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'feedback'])
            ->name('knowledge-chat.feedback');
        Route::get('knowledge-chat/chats/{agentConversation}', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'show'])
            ->name('knowledge-chat.show');
        Route::post('knowledge-chat/chats/{agentConversation}/archive', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'archive'])
            ->name('knowledge-chat.archive');
        Route::post('knowledge-chat/chats/{agentConversation}/unarchive', [\App\Http\Controllers\Pages\KnowledgeChatController::class, 'unarchive'])
            ->name('knowledge-chat.unarchive');

		// Estimates (moved to pages)
		Route::get('estimates', [EstimateController::class, 'index'])
			->middleware('permission:create estimates')
			->name('estimates.index');

		Route::post('estimates', [EstimateController::class, 'store'])
			->middleware('permission:create estimates')
			->name('estimates.store');

		Route::get('estimates/create', function () {
			$opportunityId = request('opportunity_id');
			$opportunity = null;
			if ($opportunityId) {
				$opportunity = \App\Models\Opportunity::with([
					'parentCustomer',
					'jobSiteCustomer',
					'projectManager',
				])->find($opportunityId);
			}
			$employees = \App\Models\Employee::where('status', 'active')
				->orderBy('first_name')
				->get(['id', 'first_name']);
			$defaultTaxGroupId = \DB::table('default_tax')
				->orderByDesc('id')
				->value('tax_rate_group_id');
			$taxGroups = \DB::table('tax_rate_groups')
				->orderBy('name')
				->get();
			$conditions = \App\Models\Condition::where('is_active', true)->orderBy('sort_order')->orderBy('title')->get();
			$defaultConditionId = (int) \App\Models\Setting::get('default_estimate_condition_id', 0) ?: null;
			return view('admin.estimates.create', [
				'opportunity'        => $opportunity,
				'employees'          => $employees,
				'defaultTaxGroupId'  => $defaultTaxGroupId,
				'taxGroups'          => $taxGroups,
				'conditions'         => $conditions,
				'defaultConditionId' => $defaultConditionId,
			]);
		})->middleware('permission:create estimates')
		  ->name('estimates.create');

		Route::get('estimates/{estimate}/edit', [EstimateController::class, 'edit'])
			->middleware('permission:create estimates')
			->name('estimates.edit');

		Route::put('estimates/{estimate}', [EstimateController::class, 'update'])
			->middleware('permission:create estimates')
			->name('estimates.update');
		
		Route::post('estimates/{estimate}/status', [EstimateController::class, 'updateSentStatus'])
			->middleware('permission:create estimates')
			->name('estimates.sent-status');

		Route::post('estimates/{estimate}/make-revision', [EstimateController::class, 'makeRevision'])
			->middleware('permission:create estimates')
			->name('estimates.make-revision');

		Route::post('estimates/{estimate}/duplicate', [EstimateController::class, 'duplicate'])
			->middleware('permission:create estimates')
			->name('estimates.duplicate');

		Route::post('estimates/{estimate}/profits/save-costs', [EstimateController::class, 'saveProfitCosts'])
			->name('estimates.profits.save-costs');

		Route::get('estimates/{estimate}', [EstimateController::class, 'show'])
			->middleware('permission:view estimates')
			->name('estimates.show');

		Route::post('estimates/{estimate}/send-email', [EstimateController::class, 'sendEmail'])
			->middleware('permission:create estimates')
			->name('estimates.send-email');

		Route::get('estimates/{estimate}/pdf', [EstimateController::class, 'previewPdf'])
			->middleware('permission:view estimates')
			->name('estimates.pdf');

		Route::get('estimates/{estimate}/export-excel', [EstimateController::class, 'exportExcel'])
			->middleware('permission:view estimates')
			->name('estimates.export-excel');

		Route::get('mail-log/{type}/{id}', [\App\Http\Controllers\Pages\MailLogController::class, 'latest'])
			->name('mail-log.latest');

		Route::get('mail-attachments/{type}/{id}', [\App\Http\Controllers\Pages\MailLogController::class, 'servePdf'])
			->name('mail-attachments.pdf');

		// Web Orders (online orders from rmflooring.ca)
		Route::get('web-orders', [\App\Http\Controllers\Pages\WebOrderController::class, 'index'])
			->middleware('role_or_permission:admin|view sales')->name('web-orders.index');
		Route::get('web-orders/{sale}', [\App\Http\Controllers\Pages\WebOrderController::class, 'show'])
			->middleware('role_or_permission:admin|view sales')->name('web-orders.show');
		Route::post('web-orders/{sale}/status', [\App\Http\Controllers\Pages\WebOrderController::class, 'update'])
			->middleware('role_or_permission:admin|edit sales')->name('web-orders.update');

		// Quick Sales (Cash & Carry) — static routes before {sale} wildcard
		Route::get('quick-sales/create', [\App\Http\Controllers\Pages\QuickSaleController::class, 'create'])
			->name('quick-sales.create')
			->middleware('role_or_permission:admin|create sales');

		Route::post('quick-sales', [\App\Http\Controllers\Pages\QuickSaleController::class, 'store'])
			->name('quick-sales.store')
			->middleware('role_or_permission:admin|create sales');

		Route::get('quick-sales/api/customers', [\App\Http\Controllers\Pages\QuickSaleController::class, 'searchCustomers'])
			->name('quick-sales.api.customers');

		Route::get('quick-sales/api/products', [\App\Http\Controllers\Pages\QuickSaleController::class, 'searchProducts'])
			->name('quick-sales.api.products');

		Route::get('quick-sales/{sale}', [\App\Http\Controllers\Pages\QuickSaleController::class, 'show'])
			->name('quick-sales.show')
			->middleware('role_or_permission:admin|view sales');

		Route::get('quick-sales/{sale}/receipt', [\App\Http\Controllers\Pages\QuickSaleController::class, 'receipt'])
			->name('quick-sales.receipt')
			->middleware('role_or_permission:admin|view sales');

		// Quick Returns
		Route::get('quick-returns', [\App\Http\Controllers\Pages\QuickReturnController::class, 'index'])
			->name('quick-returns.index')
			->middleware('role_or_permission:admin|view sales');

		Route::get('quick-returns/create', [\App\Http\Controllers\Pages\QuickReturnController::class, 'create'])
			->name('quick-returns.create')
			->middleware('role_or_permission:admin|create sales');

		Route::post('quick-returns', [\App\Http\Controllers\Pages\QuickReturnController::class, 'store'])
			->name('quick-returns.store')
			->middleware('role_or_permission:admin|create sales');

		Route::get('quick-returns/api/sales', [\App\Http\Controllers\Pages\QuickReturnController::class, 'searchSales'])
			->name('quick-returns.api.sales');

		Route::get('quick-returns/api/sales/{sale}/items', [\App\Http\Controllers\Pages\QuickReturnController::class, 'getSaleItems'])
			->name('quick-returns.api.sale-items');

		Route::get('quick-returns/{quickReturn}', [\App\Http\Controllers\Pages\QuickReturnController::class, 'show'])
			->name('quick-returns.show')
			->middleware('role_or_permission:admin|view sales');

		Route::get('quick-returns/{quickReturn}/receipt', [\App\Http\Controllers\Pages\QuickReturnController::class, 'receipt'])
			->name('quick-returns.receipt')
			->middleware('role_or_permission:admin|view sales');

		Route::post('quick-returns/{quickReturn}/push-to-qbo', [\App\Http\Controllers\Pages\QuickReturnController::class, 'pushToQbo'])
			->name('quick-returns.push-to-qbo')
			->middleware('role_or_permission:admin|view sales');

		Route::get('sales/{sale}/pdf', [\App\Http\Controllers\Pages\SaleController::class, 'previewPdf'])
			->name('sales.pdf');

		Route::post('sales/{sale}/profits/save-costs', [\App\Http\Controllers\Pages\SaleController::class, 'saveProfitCosts'])
			->name('sales.profits.save-costs');
		
		Route::get('estimates/{estimate}/profits', [EstimateController::class, 'showProfits'])
			->name('estimates.profits.show');

		Route::get('sales/{sale}/profits', [\App\Http\Controllers\Pages\SaleController::class, 'showProfits'])
			->name('sales.profits.show');

		// Estimate API endpoints (used by estimate + sale edit pages)
		Route::prefix('estimates/api')
			->middleware('permission:create estimates')
			->group(function () {
				Route::get('product-types', [EstimateController::class, 'apiProductTypes'])
					->name('estimates.api.product-types');
				Route::get('manufacturers', [EstimateController::class, 'apiManufacturers'])
					->name('estimates.api.manufacturers');
				Route::get('product-lines', [EstimateController::class, 'apiProductLines'])
					->name('estimates.api.product-lines');
				Route::get('styles', [EstimateController::class, 'apiStyles'])
					->name('estimates.api.styles');
				Route::get('product-lines/{product_line}/product-styles', [\App\Http\Controllers\Admin\ProductStyleController::class, 'index'])
					->name('estimates.api.product-styles');
				Route::get('labour-types', [\App\Http\Controllers\Api\EstimateLabourTypeController::class, 'index'])
					->name('estimates.api.labour-types');
				Route::get('labour-items', [\App\Http\Controllers\Api\EstimateLabourItemController::class, 'index'])
					->name('estimates.api.labour-items');
				Route::get('freight-items', [\App\Http\Controllers\Admin\FreightItemController::class, 'apiIndex'])
					->name('estimates.api.freight-items');
				Route::get('opportunities', [EstimateController::class, 'searchOpportunities'])
					->name('estimates.api.opportunities.search');
			});

		Route::post('estimates/{estimate}/link-opportunity', [EstimateController::class, 'linkOpportunity'])
			->middleware('permission:create estimates')
			->name('estimates.link-opportunity');
		
		// Convert Estimate -> Sale
		Route::post('estimates/{estimate}/convert-to-sale', [EstimateController::class, 'convertToSale'])
			->middleware('permission:create estimates')
			->name('estimates.convert-to-sale');

		Route::delete('estimates/{estimate}', [EstimateController::class, 'destroy'])
			->middleware('permission:create estimates')
			->name('estimates.destroy');

		Route::get('sales/{sale}/edit', [\App\Http\Controllers\Pages\SaleController::class, 'edit'])
  ->name('sales.edit');
		
		Route::put('sales/{sale}', [\App\Http\Controllers\Pages\SaleController::class, 'update'])
  ->name('sales.update');

		Route::delete('sales/{sale}', [\App\Http\Controllers\Pages\SaleController::class, 'destroy'])
			->middleware('role_or_permission:admin|delete sales')
			->name('sales.destroy');

		Route::delete('sales/{sale}/force', [\App\Http\Controllers\Pages\SaleController::class, 'forceDestroy'])
			->withTrashed()
			->middleware('role:admin')
			->name('sales.force-destroy');

		Route::post('sales/{sale}/restore', [\App\Http\Controllers\Pages\SaleController::class, 'restore'])
			->withTrashed()
			->middleware('role:admin')
			->name('sales.restore');

		Route::get('sales', [\App\Http\Controllers\Pages\SaleController::class, 'index'])
    ->name('sales.index');

		Route::get('sales/{sale}/status', [\App\Http\Controllers\Pages\SaleStatusController::class, 'show'])
			->name('sales.status')
			->middleware('role_or_permission:admin|view sale status');

		Route::post('sales/{sale}/sale-items/{saleItem}/inventory-allocations', [\App\Http\Controllers\Pages\InventoryAllocationController::class, 'store'])
			->name('sales.inventory-allocations.store')
			->middleware('role_or_permission:admin|view sale status');

		Route::patch('sales/{sale}/sale-items/{saleItem}/inventory-allocations/{allocation}', [\App\Http\Controllers\Pages\InventoryAllocationController::class, 'update'])
			->name('sales.inventory-allocations.update')
			->middleware('role_or_permission:admin|view sale status');

		Route::delete('sales/{sale}/sale-items/{saleItem}/inventory-allocations/{allocation}', [\App\Http\Controllers\Pages\InventoryAllocationController::class, 'destroy'])
			->name('sales.inventory-allocations.destroy')
			->middleware('role_or_permission:admin|view sale status');

		Route::get('sales/{sale}', [\App\Http\Controllers\Pages\SaleController::class, 'show'])
    ->name('sales.show');

		Route::post('sales/{sale}/send-email', [\App\Http\Controllers\Pages\SaleController::class, 'sendEmail'])
			->name('sales.send-email');

		// Work Orders — nested under a sale
		Route::get('sales/{sale}/work-orders/create', [\App\Http\Controllers\Pages\WorkOrderController::class, 'create'])
			->name('sales.work-orders.create')
			->middleware('role_or_permission:admin|create work orders');

		Route::post('sales/{sale}/work-orders', [\App\Http\Controllers\Pages\WorkOrderController::class, 'store'])
			->name('sales.work-orders.store')
			->middleware('role_or_permission:admin|create work orders');

		Route::get('sales/{sale}/work-orders/{workOrder}', [\App\Http\Controllers\Pages\WorkOrderController::class, 'show'])
			->name('sales.work-orders.show')
			->middleware('role_or_permission:admin|view work orders');

		Route::get('sales/{sale}/work-orders/{workOrder}/edit', [\App\Http\Controllers\Pages\WorkOrderController::class, 'edit'])
			->name('sales.work-orders.edit')
			->middleware('role_or_permission:admin|edit work orders');

		Route::put('sales/{sale}/work-orders/{workOrder}', [\App\Http\Controllers\Pages\WorkOrderController::class, 'update'])
			->name('sales.work-orders.update')
			->middleware('role_or_permission:admin|edit work orders');

		Route::delete('sales/{sale}/work-orders/{workOrder}', [\App\Http\Controllers\Pages\WorkOrderController::class, 'destroy'])
			->name('sales.work-orders.destroy')
			->middleware('role_or_permission:admin|delete work orders');

		Route::post('sales/{sale}/work-orders/{workOrder}/restore', [\App\Http\Controllers\Pages\WorkOrderController::class, 'restore'])
			->withTrashed()
			->name('sales.work-orders.restore')
			->middleware('role:admin');

		Route::delete('sales/{sale}/work-orders/{workOrder}/force', [\App\Http\Controllers\Pages\WorkOrderController::class, 'forceDestroy'])
			->withTrashed()
			->name('sales.work-orders.force-destroy')
			->middleware('role:admin');

		Route::get('sales/{sale}/work-orders/{workOrder}/pdf', [\App\Http\Controllers\Pages\WorkOrderController::class, 'previewPdf'])
			->name('sales.work-orders.pdf')
			->middleware('role_or_permission:admin|view work orders');

		Route::post('sales/{sale}/work-orders/{workOrder}/send-email', [\App\Http\Controllers\Pages\WorkOrderController::class, 'sendEmail'])
			->name('sales.work-orders.send-email')
			->middleware('role_or_permission:admin|edit work orders');

		Route::post('sales/{sale}/work-orders/{workOrder}/stage-pick-ticket', [\App\Http\Controllers\Pages\WorkOrderController::class, 'stagePickTicket'])
			->name('sales.work-orders.stage-pick-ticket')
			->middleware('role_or_permission:admin|edit work orders');

		Route::post('sales/{sale}/work-orders/{workOrder}/request-signature', [\App\Http\Controllers\Pages\SigningRequestController::class, 'storeFromWorkOrder'])
			->name('sales.work-orders.request-signature')
			->middleware('role_or_permission:admin|manage signing requests');

		Route::post('sales/{sale}/stage-pick-ticket', [\App\Http\Controllers\Pages\SaleController::class, 'stagePickTicket'])
			->name('sales.stage-pick-ticket')
			->middleware('role_or_permission:admin|edit work orders');

		// Change Orders
		Route::get('sales/{sale}/change-orders/create', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'create'])
			->name('sales.change-orders.create')
			->middleware('role_or_permission:admin|edit estimates');

		Route::post('sales/{sale}/change-orders', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'store'])
			->name('sales.change-orders.store')
			->middleware('role_or_permission:admin|edit estimates');

		Route::get('sales/{sale}/change-orders/{changeOrder}', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'show'])
			->name('sales.change-orders.show')
			->middleware('role_or_permission:admin|edit estimates');

		Route::get('sales/{sale}/change-orders/{changeOrder}/pdf', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'previewPdf'])
			->name('sales.change-orders.pdf')
			->middleware('role_or_permission:admin|edit estimates');

		Route::post('sales/{sale}/change-orders/{changeOrder}/approve', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'approve'])
			->name('sales.change-orders.approve')
			->middleware('role_or_permission:admin|edit estimates');

		Route::post('sales/{sale}/change-orders/{changeOrder}/cancel', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'cancel'])
			->name('sales.change-orders.cancel')
			->middleware('role_or_permission:admin|edit estimates');

		Route::post('sales/{sale}/change-orders/{changeOrder}/send-email', [\App\Http\Controllers\Pages\ChangeOrderController::class, 'sendEmail'])
			->name('sales.change-orders.send-email')
			->middleware('role_or_permission:admin|edit estimates');

		// Accounts Receivable
		Route::get('ar', [\App\Http\Controllers\Pages\ArController::class, 'index'])
			->name('ar.index')
			->middleware('role_or_permission:admin|view invoices');

		Route::get('ar/aging', [\App\Http\Controllers\Pages\ArController::class, 'aging'])
			->name('ar.aging')
			->middleware('role_or_permission:admin|view invoices');

		// Invoices
		Route::get('sales/{sale}/invoices/create', [\App\Http\Controllers\Pages\InvoiceController::class, 'create'])
			->name('sales.invoices.create')
			->middleware('role_or_permission:admin|create invoices');

		Route::post('sales/{sale}/invoices', [\App\Http\Controllers\Pages\InvoiceController::class, 'store'])
			->name('sales.invoices.store')
			->middleware('role_or_permission:admin|create invoices');

		Route::get('sales/{sale}/invoices/{invoice}', [\App\Http\Controllers\Pages\InvoiceController::class, 'show'])
			->name('sales.invoices.show')
			->middleware('role_or_permission:admin|view invoices');

		Route::get('sales/{sale}/invoices/{invoice}/edit', [\App\Http\Controllers\Pages\InvoiceController::class, 'edit'])
			->name('sales.invoices.edit')
			->middleware('role_or_permission:admin|edit invoices');

		Route::put('sales/{sale}/invoices/{invoice}', [\App\Http\Controllers\Pages\InvoiceController::class, 'update'])
			->name('sales.invoices.update')
			->middleware('role_or_permission:admin|edit invoices');

		Route::post('sales/{sale}/invoices/{invoice}/void', [\App\Http\Controllers\Pages\InvoiceController::class, 'void'])
			->name('sales.invoices.void')
			->middleware('role_or_permission:admin|edit invoices');

		Route::get('sales/{sale}/invoices/{invoice}/pdf', [\App\Http\Controllers\Pages\InvoiceController::class, 'pdf'])
			->name('sales.invoices.pdf')
			->middleware('role_or_permission:admin|view invoices');

		Route::post('sales/{sale}/invoices/{invoice}/send-email', [\App\Http\Controllers\Pages\InvoiceController::class, 'sendEmail'])
			->name('sales.invoices.send-email')
			->middleware('role_or_permission:admin|edit invoices');

		// Invoice Payments
		Route::post('sales/{sale}/invoices/{invoice}/payments', [\App\Http\Controllers\Pages\InvoiceController::class, 'storePayment'])
			->name('sales.invoices.payments.store')
			->middleware('role_or_permission:admin|edit invoices');

		Route::delete('sales/{sale}/invoices/{invoice}/payments/{payment}', [\App\Http\Controllers\Pages\InvoiceController::class, 'destroyPayment'])
			->name('sales.invoices.payments.destroy')
			->middleware('role_or_permission:admin|edit invoices');

		Route::post('sales/{sale}/invoices/{invoice}/payments/{payment}/push-to-qbo', [\App\Http\Controllers\Pages\InvoiceController::class, 'pushPaymentToQbo'])
			->name('sales.invoices.payments.push-to-qbo')
			->middleware('role_or_permission:admin|edit invoices');

		Route::post('sales/{sale}/invoices/{invoice}/push-to-qbo', [\App\Http\Controllers\Pages\InvoiceController::class, 'pushToQbo'])
			->name('sales.invoices.push-to-qbo')
			->middleware('role_or_permission:admin|edit invoices');

		Route::post('sales/{sale}/invoices/{invoice}/apply-credit', [\App\Http\Controllers\Pages\InvoiceController::class, 'applyCredit'])
			->name('sales.invoices.apply-credit')
			->middleware('role_or_permission:admin|apply customer credits');

		// Sale Deposits
		Route::post('sales/{sale}/deposits', [\App\Http\Controllers\Pages\SaleController::class, 'storeDeposit'])
			->name('sales.deposits.store')
			->middleware('role_or_permission:admin|edit estimates');

		Route::delete('sales/{sale}/deposits/{deposit}', [\App\Http\Controllers\Pages\SaleController::class, 'destroyDeposit'])
			->name('sales.deposits.destroy')
			->middleware('role_or_permission:admin|edit estimates');

		Route::post('sales/{sale}/apply-credit', [\App\Http\Controllers\Pages\SaleController::class, 'applyCredit'])
			->name('sales.apply-credit')
			->middleware('role_or_permission:admin|apply customer credits');

		// Inventory Records
		Route::get('inventory', [\App\Http\Controllers\Pages\InventoryController::class, 'index'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('inventory.index');

		Route::get('inventory/create', [\App\Http\Controllers\Pages\InventoryController::class, 'create'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('inventory.create');

		Route::post('inventory', [\App\Http\Controllers\Pages\InventoryController::class, 'store'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('inventory.store');

		Route::get('inventory/api/search-products', [\App\Http\Controllers\Pages\InventoryController::class, 'searchProducts'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('inventory.api.search-products');

		Route::get('inventory/summary', [\App\Http\Controllers\Pages\InventoryController::class, 'summary'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('inventory.summary');

		// RFC — Return From Customer
		Route::prefix('inventory/rfc')->name('inventory.rfc.')->middleware('role_or_permission:admin|view rfcs')->group(function () {
			Route::get('/', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'index'])->name('index');
			Route::get('/create', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'create'])->name('create');
			Route::post('/', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'store'])->name('store');
			Route::get('/{rfc}', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'show'])->name('show');
			Route::get('/{rfc}/edit', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'edit'])
				->middleware('role_or_permission:admin|create rfcs')->name('edit');
			Route::put('/{rfc}', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'update'])
				->middleware('role_or_permission:admin|create rfcs')->name('update');
			Route::post('/{rfc}/receive', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'receive'])
				->middleware('role_or_permission:admin|create rfcs')->name('receive');
			Route::delete('/{rfc}', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'destroy'])
				->middleware('role_or_permission:admin|create rfcs')->name('destroy');

			Route::post('/{rfc}/restore', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'restore'])
				->withTrashed()
				->middleware('role:admin')->name('restore');

			Route::delete('/{rfc}/force', [\App\Http\Controllers\Pages\CustomerReturnController::class, 'forceDestroy'])
				->withTrashed()
				->middleware('role:admin')->name('force-destroy');
		});

		// RTV — Return to Vendor
		Route::prefix('inventory/rtv')->name('inventory.rtv.')->middleware('role_or_permission:admin|view rtvs')->group(function () {
			Route::get('/', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'index'])->name('index');
			Route::get('/create', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'create'])->name('create');
			Route::post('/', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'store'])->name('store');
			Route::get('/{rtv}', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'show'])->name('show');
			Route::get('/{rtv}/edit', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'edit'])
				->middleware('role_or_permission:admin|edit rtvs')->name('edit');
			Route::put('/{rtv}', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'update'])
				->middleware('role_or_permission:admin|edit rtvs')->name('update');
			Route::post('/{rtv}/ship', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'ship'])
				->middleware('role_or_permission:admin|create rtvs')->name('ship');
			Route::post('/{rtv}/resolve', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'resolve'])
				->middleware('role_or_permission:admin|create rtvs')->name('resolve');
			Route::post('/{rtv}/unship', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'unship'])
				->middleware('role_or_permission:admin|create rtvs')->name('unship');
			Route::delete('/{rtv}', [\App\Http\Controllers\Pages\ReturnToVendorController::class, 'destroy'])
				->middleware('role_or_permission:admin|create rtvs')->name('destroy');
		});

		// Inventory Record edit/update/show (wildcard — must come AFTER rfc/rtv groups)
		Route::get('inventory/{inventoryReceipt}/edit', [\App\Http\Controllers\Pages\InventoryController::class, 'edit'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('inventory.edit');

		Route::put('inventory/{inventoryReceipt}', [\App\Http\Controllers\Pages\InventoryController::class, 'update'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('inventory.update');

		Route::post('inventory/{inventoryReceipt}/adjust', [\App\Http\Controllers\Pages\InventoryController::class, 'adjust'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('inventory.adjust');

		Route::get('inventory/{inventoryReceipt}', [\App\Http\Controllers\Pages\InventoryController::class, 'show'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('inventory.show');

		// Warehouse — Pick Tickets + Receive Inventory
		// Packing Lists
		Route::post('warehouse/pick-tickets/{pickTicket}/packing-lists', [\App\Http\Controllers\Pages\PackingListController::class, 'store'])
			->middleware('role_or_permission:admin|view pick tickets')
			->name('warehouse.packing-lists.store');

		Route::get('warehouse/packing-lists/{packingList}', [\App\Http\Controllers\Pages\PackingListController::class, 'show'])
			->middleware('role_or_permission:admin|view pick tickets')
			->name('warehouse.packing-lists.show');

		Route::patch('warehouse/packing-lists/{packingList}', [\App\Http\Controllers\Pages\PackingListController::class, 'update'])
			->middleware('role_or_permission:admin|view pick tickets')
			->name('warehouse.packing-lists.update');

		Route::get('warehouse/packing-lists/{packingList}/pdf', [\App\Http\Controllers\Pages\PackingListController::class, 'pdf'])
			->middleware('role_or_permission:admin|view pick tickets')
			->name('warehouse.packing-lists.pdf');

		Route::prefix('warehouse')->name('warehouse.')->group(function () {
			Route::get('receive', [\App\Http\Controllers\Pages\WarehouseReceiveController::class, 'index'])
				->middleware('role_or_permission:admin|view purchase orders')
				->name('receive');

			Route::get('pickups', [\App\Http\Controllers\Pages\WarehousePickupsController::class, 'index'])
				->middleware('role_or_permission:admin|view purchase orders')
				->name('pickups.index');

			Route::get('pickups/{purchaseOrder}', [\App\Http\Controllers\Pages\WarehousePickupsController::class, 'show'])
				->middleware('role_or_permission:admin|view purchase orders')
				->name('pickups.show');

			Route::get('pick-tickets', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'index'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.index');

			Route::get('pick-tickets/{pickTicket}', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'show'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.show');

			Route::get('pick-tickets/{pickTicket}/pdf', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'pdf'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.pdf');

			Route::post('pick-tickets/{pickTicket}/unstage', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'unstage'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.unstage');

			Route::patch('pick-tickets/{pickTicket}/status', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'updateStatus'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.update-status');

			Route::patch('pick-tickets/{pickTicket}', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'update'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.update');

			Route::post('pick-tickets/{pickTicket}/add-items', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'addItems'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.add-items');

			Route::patch('pick-tickets/{pickTicket}/items/{item}', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'updateItem'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.items.update');

			Route::delete('pick-tickets/{pickTicket}/items/{item}', [\App\Http\Controllers\Pages\WarehousePickTicketController::class, 'removeItem'])
				->middleware('role_or_permission:admin|view pick tickets')
				->name('pick-tickets.items.remove');
		});

		// Purchase Orders — index
		Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.index');

		// RFMs — index
		Route::get('rfms', [\App\Http\Controllers\Pages\RfmController::class, 'index'])
			->middleware('role_or_permission:admin|view rfms')
			->name('rfms.index');

		// Showroom Visits (flooring selection appointments)
		Route::get('showroom-visits', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'index'])
			->middleware('role_or_permission:admin|view showroom visits')
			->name('showroom-visits.index');
		Route::get('showroom-visits/create', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'create'])
			->middleware('role_or_permission:admin|create showroom visits')
			->name('showroom-visits.create');
		Route::get('showroom-visits/api/customers', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'searchCustomers'])
			->middleware('role_or_permission:admin|create showroom visits')
			->name('showroom-visits.api.customers');
		Route::get('showroom-visits/api/customers/{customer}/opportunities', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'customerOpportunities'])
			->middleware('role_or_permission:admin|create showroom visits')
			->name('showroom-visits.api.customer-opportunities');
		Route::post('showroom-visits', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'store'])
			->middleware('role_or_permission:admin|create showroom visits')
			->name('showroom-visits.store');
		Route::get('showroom-visits/{showroomVisit}', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'show'])
			->middleware('role_or_permission:admin|view showroom visits')
			->name('showroom-visits.show');
		Route::get('showroom-visits/{showroomVisit}/edit', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'edit'])
			->middleware('role_or_permission:admin|edit showroom visits')
			->name('showroom-visits.edit');
		Route::patch('showroom-visits/{showroomVisit}', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'update'])
			->middleware('role_or_permission:admin|edit showroom visits')
			->name('showroom-visits.update');
		Route::patch('showroom-visits/{showroomVisit}/status', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'updateStatus'])
			->middleware('role_or_permission:admin|edit showroom visits')
			->name('showroom-visits.update-status');
		Route::post('showroom-visits/{showroomVisit}/resend', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'resend'])
			->middleware('role_or_permission:admin|edit showroom visits')
			->name('showroom-visits.resend');
		Route::delete('showroom-visits/{showroomVisit}', [\App\Http\Controllers\Pages\ShowroomVisitController::class, 'destroy'])
			->middleware('role_or_permission:admin|edit showroom visits')
			->name('showroom-visits.destroy');

		// Work Orders — index
		Route::get('work-orders', [\App\Http\Controllers\Pages\WorkOrderController::class, 'index'])
			->middleware('role_or_permission:admin|view work orders')
			->name('work-orders.index');

		// Purchase Orders — create/store scoped to a sale
		Route::get('sales/{sale}/purchase-orders/create', [PurchaseOrderController::class, 'create'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('sales.purchase-orders.create');

		Route::post('sales/{sale}/purchase-orders', [PurchaseOrderController::class, 'store'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('sales.purchase-orders.store');

		// Same material in several rooms → one vendor line (checked before creating the PO)
		Route::post('sales/{sale}/purchase-orders/combine-preview', [PurchaseOrderController::class, 'combinePreview'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('sales.purchase-orders.combine-preview');

		// Purchase Orders — stock (no sale) create/store — must be before {purchaseOrder} wildcard
		Route::get('purchase-orders/create', [PurchaseOrderController::class, 'createStock'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('purchase-orders.create-stock');

		Route::post('purchase-orders', [PurchaseOrderController::class, 'storeStock'])
			->middleware('role_or_permission:admin|create purchase orders')
			->name('purchase-orders.store-stock');

		Route::get('purchase-orders/catalog-search', [PurchaseOrderController::class, 'catalogSearch'])
			->middleware('role_or_permission:admin|create purchase orders|edit purchase orders')
			->name('purchase-orders.catalog-search');

		Route::get('purchase-orders/jump', [PurchaseOrderController::class, 'jump'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.jump');

		// Purchase Orders — standalone (view/edit/pdf/send)
		Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.show');

		Route::get('purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.edit');

		Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.update');

		Route::get('purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'previewPdf'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.pdf');

		Route::get('purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receiveForm'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.receive.form');

		Route::post('purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.receive');

		Route::post('purchase-orders/{purchaseOrder}/vendor-groups/{group}/split', [PurchaseOrderController::class, 'splitVendorGroup'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.split-vendor-group');

		Route::get('purchase-orders/{purchaseOrder}/tags', [\App\Http\Controllers\Pages\InventoryTagController::class, 'poTags'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.tags');

		Route::get('inventory/receipts/{receipt}/tag', [\App\Http\Controllers\Pages\InventoryTagController::class, 'tag'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('inventory.receipts.tag');

		Route::post('purchase-orders/{purchaseOrder}/send-email', [PurchaseOrderController::class, 'sendEmail'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.send-email');

		// Purchase Order Documents
		Route::post('purchase-orders/{purchaseOrder}/documents', [\App\Http\Controllers\Pages\PurchaseOrderDocumentController::class, 'store'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.documents.store');

		Route::delete('purchase-orders/{purchaseOrder}/documents/{document}', [\App\Http\Controllers\Pages\PurchaseOrderDocumentController::class, 'destroy'])
			->middleware('role_or_permission:admin|edit purchase orders')
			->name('purchase-orders.documents.destroy');

		Route::get('purchase-orders/{purchaseOrder}/documents/{document}/download', [\App\Http\Controllers\Pages\PurchaseOrderDocumentController::class, 'download'])
			->middleware('role_or_permission:admin|view purchase orders')
			->name('purchase-orders.documents.download');

		Route::delete('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])
			->middleware('role_or_permission:admin|delete purchase orders')
			->name('purchase-orders.destroy');

		Route::delete('purchase-orders/{purchaseOrder}/force', [PurchaseOrderController::class, 'forceDestroy'])
			->withTrashed()
			->middleware('role:admin')
			->name('purchase-orders.force-destroy');

		Route::post('purchase-orders/{purchaseOrder}/restore', [PurchaseOrderController::class, 'restore'])
			->withTrashed()
			->middleware('role:admin')
			->name('purchase-orders.restore');

        Route::post('job-sites', [JobSiteCustomerController::class, 'store'])
            ->name('job-sites.store');

        Route::patch('job-sites/{customer}', [JobSiteCustomerController::class, 'update'])
            ->name('job-sites.update');

        Route::get('customers/{customer}/project-managers', [OpportunityController::class, 'projectManagersForCustomer'])
            ->name('customers.project-managers');
		
		Route::get('settings/integrations/microsoft', [MicrosoftIntegrationController::class, 'index'])
			->middleware('permission:connect microsoft calendar')
			->name('settings.integrations.microsoft.index');
		Route::patch('settings/integrations/microsoft/calendars/{calendar}', [MicrosoftIntegrationController::class, 'updateCalendar'])
			->middleware('permission:connect microsoft calendar')
			->name('settings.integrations.microsoft.calendars.update');
		
		Route::middleware(['permission:connect microsoft calendar'])->group(function () {
    Route::get('settings/integrations/microsoft/connect', [MicrosoftCalendarConnectController::class, 'redirect'])
        ->name('microsoft.connect');

    Route::get('settings/integrations/microsoft/callback', [MicrosoftCalendarConnectController::class, 'callback'])
        ->name('microsoft.callback');

    Route::post('settings/integrations/microsoft/calendars/discover', [MicrosoftCalendarConnectController::class, 'discoverCalendars'])
        ->name('microsoft.calendars.discover');

    Route::post('settings/integrations/microsoft/sync-now', [MicrosoftCalendarConnectController::class, 'syncNow'])
        ->name('microsoft.syncNow');
});

		
		Route::get('calendar', function () {
    $microsoftCalendars = \App\Models\MicrosoftCalendar::query()
        ->where('is_enabled', 1)
        ->orderBy('name')
        ->get();

    // Build FM_CALENDAR_IDS dynamically from DB using known group_ids
    $groupCalendarIds = \App\Models\MicrosoftCalendar::whereNotNull('group_id')
        ->get(['name', 'group_id', 'calendar_id'])
        ->mapWithKeys(function ($cal) {
            $key = match (true) {
                str_contains($cal->name, 'RFM') || str_contains($cal->name, 'Measures') => 'rfm',
                str_contains($cal->name, 'Installations')                                => 'installations',
                str_contains($cal->name, 'Warehouse')                                    => 'warehouse',
                str_contains($cal->name, 'Team')                                         => 'team',
                default                                                                  => null,
            };
            return $key ? [$key => $cal->calendar_id] : [];
        })
        ->filter();

    return view('pages.calendar.index', compact('microsoftCalendars', 'groupCalendarIds'));
})->name('calendar.index');
		
		Route::get('calendar/events', function () {
				$events = \App\Models\CalendarEvent::where('owner_user_id', auth()->id())
					->orderBy('starts_at')
					->limit(100)
					->get();

				return view('pages.calendar.events.index', compact('events'));
			})->name('calendar.events.index');
		
Route::get('calendar/events/feed', function (\Illuminate\Http\Request $request) {

    // Expect comma-separated Microsoft calendar IDs, e.g. ?calendar_ids=24,25
    $calendarIds = collect(explode(',', (string) $request->query('calendar_ids')))
        ->map(fn ($v) => trim($v))
        ->filter()
        ->values();

    // If no calendar_ids, return empty — prevents fetching all events for users with no prefs set
    if ($calendarIds->count() === 0) {
        return response()->json([]);
    }

    // Filter by external_event_links.external_calendar_id only — no owner_user_id filter,
    // because group calendar events are shared and the last syncing user "owns" them in the DB.
    $eventsQuery = \App\Models\CalendarEvent::query()
        ->whereNull('deleted_at')
        ->whereIn('id', function ($sub) use ($calendarIds) {
            $sub->select('calendar_event_id')
                ->from('external_event_links')
                ->whereIn('external_calendar_id', $calendarIds->all());
        });

    // Load events once
    $eventModels = $eventsQuery->get();

    // Installer color map: lowercase company_name => hex color (for WO event coloring)
    $installerColorMap = \App\Models\Installer::whereNotNull('calendar_color')
        ->get(['company_name', 'calendar_color'])
        ->mapWithKeys(fn ($i) => [
            strtolower(trim($i->company_name)) => \App\Models\Installer::CALENDAR_COLORS[$i->calendar_color]['hex'] ?? null,
        ])
        ->filter()
        ->toArray();

    // Link: calendar_event_id -> external_calendar_id (Graph calendar id)
    $linksByEventId = \App\Models\ExternalEventLink::query()
        ->whereIn('calendar_event_id', $eventModels->pluck('id'))
        ->get()
        ->keyBy('calendar_event_id');

    // Map: Graph calendar id -> MicrosoftCalendar (DB id used by dropdown)
    $microsoftCalendars = \App\Models\MicrosoftCalendar::query()
        ->where('microsoft_account_id', optional(auth()->user()->microsoftAccount)->id)
        ->get();

    $calendarByGraphId = $microsoftCalendars->keyBy('calendar_id')->filter();

    // Normalized group_id -> min DB id (matches FM_CALENDAR_OPTIONS in the dropdown)
    $normalizedIdByGroupId = \App\Models\MicrosoftCalendar::whereNotNull('group_id')
        ->selectRaw('MIN(id) as id, group_id')
        ->groupBy('group_id')
        ->pluck('id', 'group_id');

    $events = $eventModels->map(function ($e) use ($linksByEventId, $calendarByGraphId, $normalizedIdByGroupId, $installerColorMap) {

        $isAllDay = $e->starts_at
            && $e->ends_at
            && $e->starts_at->format('H:i:s') === '00:00:00'
            && $e->ends_at->format('H:i:s') === '00:00:00'
            && $e->ends_at->greaterThan($e->starts_at);

        $graphCalendarId = optional($linksByEventId->get($e->id))->external_calendar_id;
        $mc = $graphCalendarId ? $calendarByGraphId->get($graphCalendarId) : null;

        // Resolve installer color from "Installer: {name}" line in description
        $eventColor = null;
        if (! empty($installerColorMap) && ! empty($e->description)) {
            if (preg_match('/^Installer:\s*(.+)$/m', $e->description, $match)) {
                $eventColor = $installerColorMap[strtolower(trim($match[1]))] ?? null;
            }
        }

        $event = [
            'id'    => (string) $e->id,
            'title' => (string) $e->title,

            'start' => $isAllDay
                ? optional($e->starts_at)->format('Y-m-d')
                : optional($e->starts_at)->toIso8601String(),

            'end' => $isAllDay
                ? optional($e->ends_at)->format('Y-m-d')
                : optional($e->ends_at)->toIso8601String(),

            'allDay' => $isAllDay,

            'extendedProps' => [
                'location'    => $e->location,
                'description' => $e->description,

                // provider: never null
                'provider'    => $e->provider ?: ($graphCalendarId ? 'microsoft' : 'local'),

                // for dropdown auto-select + future move logic
                // Use normalized id (min per group_id) so it matches FM_CALENDAR_OPTIONS
                'calendar_id'          => $mc && $mc->group_id
                    ? ($normalizedIdByGroupId[$mc->group_id] ?? $mc->id)
                    : optional($mc)->id,
                'provider_calendar_id' => $graphCalendarId,      // Graph calendar id
                'calendar_name'        => optional($mc)->name,   // optional UI

                // helper fields for all-day UI
                'start_date'  => $isAllDay ? optional($e->starts_at)->format('Y-m-d') : null,
                'end_date'    => $isAllDay ? optional($e->ends_at)->format('Y-m-d') : null,
            ],
        ];

        if ($eventColor) {
            $event['color']   = $eventColor;
            $event['display'] = 'block'; // force solid block in month view (not dot)
        }

        return $event;
    });

    return response()->json($events);
})->name('calendar.events.feed');


// Calendar Event CRUD (create / edit / delete)
Route::post('calendar/events', [CalendarEventController::class, 'store'])
    ->name('calendar.events.store');

Route::get('calendar/events/{event}/attendees', [CalendarEventController::class, 'attendees'])
    ->name('calendar.events.attendees');

Route::patch('calendar/events/{event}', [CalendarEventController::class, 'update'])
    ->name('calendar.events.update');

Route::delete('calendar/events/{event}', [CalendarEventController::class, 'destroy'])
    ->name('calendar.events.destroy');
		
Route::post('calendar/events/{event}/move', [CalendarEventController::class, 'move'])
    ->name('calendar.events.move');
		        /*
        |--------------------------------------------------------------------------
        | Opportunity Documents
        |--------------------------------------------------------------------------
        */
        Route::prefix('opportunities/{opportunity}')->group(function () {

            Route::post('notes', [OpportunityNoteController::class, 'store'])
                ->name('opportunities.notes.store');
            Route::patch('notes/{note}', [OpportunityNoteController::class, 'update'])
                ->name('opportunities.notes.update');
            Route::delete('notes/{note}', [OpportunityNoteController::class, 'destroy'])
                ->name('opportunities.notes.destroy');

			Route::get('media', [OpportunityMediaController::class, 'index'])
				->name('opportunities.media.index');

            Route::post('shares', [OpportunityShareController::class, 'store'])
                ->name('opportunities.shares.store');
            Route::delete('shares/{share}', [OpportunityShareController::class, 'destroy'])
                ->name('opportunities.shares.destroy');

            Route::post('reviews', [\App\Http\Controllers\Pages\ReviewRequestController::class, 'store'])
                ->name('opportunities.reviews.store');
			
			Route::get('documents', [OpportunityDocumentController::class, 'index'])
                ->name('opportunities.documents.index')
                ->middleware('role_or_permission:admin|view documents');

            Route::post('documents', [OpportunityDocumentController::class, 'store'])
                ->name('opportunities.documents.store')
                ->middleware('role_or_permission:admin|create documents');

			Route::delete('documents/bulk', [OpportunityDocumentController::class, 'bulkDestroy'])
    			->name('opportunities.documents.bulkDestroy')
    			->middleware('role_or_permission:admin|delete documents');

			Route::post('documents/bulk-restore', [OpportunityDocumentController::class, 'bulkRestore'])
				->name('opportunities.documents.bulkRestore')
				->middleware('role_or_permission:admin|edit documents');

			Route::delete('documents/bulk-force', [OpportunityDocumentController::class, 'bulkForceDestroy'])
				->name('opportunities.documents.bulkForceDestroy')
				->middleware('role_or_permission:admin');

			Route::post('documents/bulk-tag', [OpportunityDocumentController::class, 'bulkTag'])
				->name('opportunities.documents.bulkTag')
				->middleware('role_or_permission:admin|edit documents');

			Route::post('documents/{document}/restore', [OpportunityDocumentController::class, 'restore'])
				->name('opportunities.documents.restore')
				->middleware('role_or_permission:admin|edit documents');

            Route::delete('documents/{document}', [OpportunityDocumentController::class, 'destroy'])
                ->name('opportunities.documents.destroy')
                ->middleware('role_or_permission:admin|delete documents');

			 Route::patch('documents/{document}', [OpportunityDocumentController::class, 'update'])
                ->name('opportunities.documents.update')
                ->middleware('role_or_permission:admin|edit documents');

            Route::delete('documents/{document}/force', [OpportunityDocumentController::class, 'forceDestroy'])
                ->name('opportunities.documents.forceDestroy')
                ->middleware('role_or_permission:admin');

            Route::get('documents/{document}/reprint', [OpportunityDocumentController::class, 'reprint'])
                ->name('opportunities.documents.reprint')
                ->middleware('role_or_permission:admin|view documents');

            // Generated document — new editable flow
            Route::get('documents/create/{template}', [OpportunityDocumentController::class, 'createGenerated'])
                ->name('opportunities.documents.create-generated')
                ->middleware('role_or_permission:admin|create documents');

            Route::post('documents/generated', [OpportunityDocumentController::class, 'storeGenerated'])
                ->name('opportunities.documents.store-generated')
                ->middleware('role_or_permission:admin|create documents');

            Route::get('documents/{document}/view', [OpportunityDocumentController::class, 'showGenerated'])
                ->name('opportunities.documents.show-generated')
                ->middleware('role_or_permission:admin|view documents');

            Route::get('documents/{document}/edit-fields', [OpportunityDocumentController::class, 'editGenerated'])
                ->name('opportunities.documents.edit-generated')
                ->middleware('role_or_permission:admin|edit documents');

            Route::put('documents/{document}/generated', [OpportunityDocumentController::class, 'updateGenerated'])
                ->name('opportunities.documents.update-generated')
                ->middleware('role_or_permission:admin|edit documents');

            Route::get('documents/{document}/pdf', [OpportunityDocumentController::class, 'downloadPdf'])
                ->name('opportunities.documents.pdf')
                ->middleware('role_or_permission:admin|view documents');

            Route::post('documents/{document}/send-email', [OpportunityDocumentController::class, 'sendEmail'])
                ->name('opportunities.documents.send-email')
                ->middleware('role_or_permission:admin|edit documents');

            // E-signature — only for documents whose template allows it (e.g. Work Authorization Form)
            Route::post('documents/{document}/request-signature', [\App\Http\Controllers\Pages\SigningRequestController::class, 'storeFromOpportunityDocument'])
                ->middleware('can:manage signing requests')
                ->name('opportunities.documents.request-signature');

            // Flooring Sign-Off routes
            Route::get('sign-offs/create', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'create'])
                ->name('opportunities.sign-offs.create');
            Route::post('sign-offs', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'store'])
                ->name('opportunities.sign-offs.store');
            Route::get('sign-offs/{signOff}', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'show'])
                ->name('opportunities.sign-offs.show');
            Route::put('sign-offs/{signOff}', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'update'])
                ->name('opportunities.sign-offs.update');
            Route::get('sign-offs/{signOff}/pdf', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'pdf'])
                ->name('opportunities.sign-offs.pdf');
            Route::delete('sign-offs/{signOff}', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'destroy'])
                ->name('opportunities.sign-offs.destroy');
            Route::delete('sign-offs/{signOff}/force', [\App\Http\Controllers\Pages\FlooringSignOffController::class, 'forceDestroy'])
                ->name('opportunities.sign-offs.forceDestroy');
            Route::post('sign-offs/{signOff}/request-signature', [\App\Http\Controllers\Pages\SigningRequestController::class, 'storeFromSignOff'])
                ->name('opportunities.sign-offs.request-signature')
                ->middleware('role_or_permission:admin|manage signing requests');

            // RFM routes
            Route::get('rfms/create', [RfmController::class, 'create'])
                ->middleware('role_or_permission:admin|create rfms')
                ->name('opportunities.rfms.create');

            Route::post('rfms', [RfmController::class, 'store'])
                ->middleware('role_or_permission:admin|create rfms')
                ->name('opportunities.rfms.store');

            Route::get('rfms/{rfm}', [RfmController::class, 'show'])
                ->middleware('role_or_permission:admin|view rfms')
                ->name('opportunities.rfms.show');

            Route::get('rfms/{rfm}/pdf', [RfmController::class, 'pdf'])
                ->middleware('role_or_permission:admin|view rfms')
                ->name('opportunities.rfms.pdf');

            Route::get('rfms/{rfm}/edit', [RfmController::class, 'edit'])
                ->middleware('role_or_permission:admin|edit rfms')
                ->name('opportunities.rfms.edit');

            Route::patch('rfms/{rfm}', [RfmController::class, 'update'])
                ->middleware('role_or_permission:admin|edit rfms')
                ->name('opportunities.rfms.update');

            Route::patch('rfms/{rfm}/status', [RfmController::class, 'updateStatus'])
                ->middleware('role_or_permission:admin|edit rfms')
                ->name('opportunities.rfms.updateStatus');

            Route::delete('rfms/{rfm}', [RfmController::class, 'destroy'])
                ->middleware('role_or_permission:admin|delete rfms')
                ->name('opportunities.rfms.destroy');

            Route::delete('rfms/{rfm}/force', [RfmController::class, 'forceDestroy'])
                ->withTrashed()
                ->middleware('role:admin')
                ->name('opportunities.rfms.force-destroy');
        });

    // ── Samples ────────────────────────────────────────────────────────────────
    // Static routes MUST come before wildcard {sample} routes
    Route::get('samples', [\App\Http\Controllers\Pages\SampleController::class, 'index'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.index');

    Route::get('samples/styles/search', [\App\Http\Controllers\Pages\SampleController::class, 'searchStyles'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.styles.search');

    Route::get('samples/create', [\App\Http\Controllers\Pages\SampleController::class, 'create'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('samples.create');

    Route::post('samples', [\App\Http\Controllers\Pages\SampleController::class, 'store'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('samples.store');

    Route::get('samples/batch', [\App\Http\Controllers\Pages\SampleController::class, 'batchLabelForm'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.batch-label.form');

    Route::post('samples/batch', [\App\Http\Controllers\Pages\SampleController::class, 'batchLabel'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.batch-label');

    Route::get('samples/product-lines', [\App\Http\Controllers\Pages\SampleController::class, 'productLineLabelForm'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.product-line-labels.form');

    Route::post('samples/product-lines', [\App\Http\Controllers\Pages\SampleController::class, 'productLineLabel'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.product-line-labels');

    Route::get('samples/add-from-styles', [\App\Http\Controllers\Pages\SampleController::class, 'addFromStylesForm'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('samples.add-from-styles.form');

    Route::post('samples/add-from-styles', [\App\Http\Controllers\Pages\SampleController::class, 'addFromStyles'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('samples.add-from-styles');

    Route::get('samples/checkout', [\App\Http\Controllers\Pages\SampleController::class, 'checkoutForm'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.form');

    Route::post('samples/checkout', [\App\Http\Controllers\Pages\SampleController::class, 'storeCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.store');

    Route::get('samples/checkout/search', [\App\Http\Controllers\Pages\SampleController::class, 'searchAvailable'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.search');

    Route::get('samples/checkout/customers/search', [\App\Http\Controllers\Pages\SampleController::class, 'searchCheckoutCustomers'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.customers.search');

    Route::get('samples/checkouts', [\App\Http\Controllers\Pages\SampleController::class, 'checkoutsIndex'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.checkouts.index');

    Route::get('samples/checkouts/{checkoutNumber}', [\App\Http\Controllers\Pages\SampleController::class, 'checkoutShow'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.checkouts.show');

    Route::get('samples/checkouts/{checkoutNumber}/receipt', [\App\Http\Controllers\Pages\SampleController::class, 'checkoutReceipt'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.checkouts.receipt');

    Route::post('samples/checkouts/{checkoutNumber}/return-all', [\App\Http\Controllers\Pages\SampleController::class, 'returnAllForCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.return-all');

    // Card held as security on a checkout (encrypted; auto-deleted once everything is returned)
    Route::post('samples/checkouts/{checkoutNumber}/card', [\App\Http\Controllers\Pages\SampleController::class, 'storeCard'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.card.store');

    Route::delete('samples/checkouts/{checkoutNumber}/card', [\App\Http\Controllers\Pages\SampleController::class, 'removeCard'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.card.remove');

    // Seeing the full card: admins only, and only after re-entering their password
    Route::post('samples/checkouts/{checkoutNumber}/card/reveal', [\App\Http\Controllers\Pages\SampleController::class, 'revealCard'])
        ->middleware(['admin', 'throttle:5,1'])
        ->name('samples.checkouts.card.reveal');

    Route::post('samples/checkouts/items/{checkout}/return', [\App\Http\Controllers\Pages\SampleController::class, 'returnManualCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.return-manual');

    // Wildcard {sample} routes after all static routes
    Route::get('samples/{sample}', [\App\Http\Controllers\Pages\SampleController::class, 'show'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.show');

    Route::get('samples/{sample}/label', [\App\Http\Controllers\Pages\SampleController::class, 'label'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.label');

    Route::get('samples/{sample}/edit', [\App\Http\Controllers\Pages\SampleController::class, 'edit'])
        ->middleware('role_or_permission:admin|edit samples')
        ->name('samples.edit');

    Route::put('samples/{sample}', [\App\Http\Controllers\Pages\SampleController::class, 'update'])
        ->middleware('role_or_permission:admin|edit samples')
        ->name('samples.update');

    Route::delete('samples/{sample}', [\App\Http\Controllers\Pages\SampleController::class, 'destroy'])
        ->middleware('role_or_permission:admin|delete samples')
        ->name('samples.destroy');

    Route::post('samples/{sample}/checkouts/{checkout}/return', [\App\Http\Controllers\Pages\SampleController::class, 'returnCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.return');

    // ── Sample Sets — static routes FIRST, wildcards after ────────────────────
    Route::get('sample-sets/create', [\App\Http\Controllers\Pages\SampleSetController::class, 'create'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('sample-sets.create');

    Route::get('sample-sets/styles-by-line/{productLine}', [\App\Http\Controllers\Pages\SampleSetController::class, 'stylesByLine'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('sample-sets.styles-by-line');

    Route::post('sample-sets', [\App\Http\Controllers\Pages\SampleSetController::class, 'store'])
        ->middleware('role_or_permission:admin|create samples')
        ->name('sample-sets.store');

    Route::get('sample-sets/{sampleSet}', [\App\Http\Controllers\Pages\SampleSetController::class, 'show'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('sample-sets.show');

    Route::get('sample-sets/{sampleSet}/label', [\App\Http\Controllers\Pages\SampleSetController::class, 'label'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('sample-sets.label');

    Route::get('sample-sets/{sampleSet}/edit', [\App\Http\Controllers\Pages\SampleSetController::class, 'edit'])
        ->middleware('role_or_permission:admin|edit samples')
        ->name('sample-sets.edit');

    Route::put('sample-sets/{sampleSet}', [\App\Http\Controllers\Pages\SampleSetController::class, 'update'])
        ->middleware('role_or_permission:admin|edit samples')
        ->name('sample-sets.update');

    Route::delete('sample-sets/{sampleSet}', [\App\Http\Controllers\Pages\SampleSetController::class, 'destroy'])
        ->middleware('role_or_permission:admin|delete samples')
        ->name('sample-sets.destroy');

    Route::post('sample-sets/{sampleSet}/checkout', [\App\Http\Controllers\Pages\SampleSetController::class, 'checkout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('sample-sets.checkout');

    Route::post('sample-sets/{sampleSet}/checkouts/{checkout}/return', [\App\Http\Controllers\Pages\SampleSetController::class, 'returnCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('sample-sets.checkouts.return');

    // Messages
    Route::get('messages/unread-count', [\App\Http\Controllers\Pages\MessageController::class, 'unreadCount'])
        ->name('messages.unread-count');
    Route::get('messages/api/users', [\App\Http\Controllers\Pages\MessageController::class, 'searchUsers'])
        ->name('messages.api.users');
    Route::get('messages/api/jobs', [\App\Http\Controllers\Pages\MessageController::class, 'searchJobs'])
        ->name('messages.api.jobs');
    Route::get('messages', [\App\Http\Controllers\Pages\MessageController::class, 'index'])
        ->name('messages.index');
    Route::post('messages', [\App\Http\Controllers\Pages\MessageController::class, 'store'])
        ->name('messages.store');
    Route::get('messages/{thread}', [\App\Http\Controllers\Pages\MessageController::class, 'show'])
        ->name('messages.show');
    Route::post('messages/{thread}/reply', [\App\Http\Controllers\Pages\MessageController::class, 'reply'])
        ->name('messages.reply');

    // SMS Portal — admin, Manager, and any role given "view sms inbox"
    Route::prefix('sms')->name('sms.')->middleware('role_or_permission:admin|view sms inbox')->group(function () {
        Route::get('/unread-count', [\App\Http\Controllers\Pages\SmsPortalController::class, 'unreadCount'])
            ->name('unread-count');
        Route::get('/api/customers', [\App\Http\Controllers\Pages\SmsPortalController::class, 'searchCustomers'])
            ->name('api.customers');
        Route::post('/compose', [\App\Http\Controllers\Pages\SmsPortalController::class, 'compose'])
            ->name('compose');
        Route::get('/media/{smsMessage}/{index}', [\App\Http\Controllers\Pages\SmsPortalController::class, 'media'])
            ->whereNumber('index')
            ->name('media');
        Route::get('/', [\App\Http\Controllers\Pages\SmsPortalController::class, 'index'])->name('index');
        Route::get('/{conversation}', [\App\Http\Controllers\Pages\SmsPortalController::class, 'show'])->name('show');
        Route::post('/{conversation}/reply', [\App\Http\Controllers\Pages\SmsPortalController::class, 'reply'])
            ->name('reply');
        Route::post('/{conversation}/link-customer', [\App\Http\Controllers\Pages\SmsPortalController::class, 'linkCustomer'])
            ->name('link-customer');
        Route::get('/api/installers', [\App\Http\Controllers\Pages\SmsPortalController::class, 'searchInstallers'])
            ->name('api.installers');
        Route::get('/api/project-managers', [\App\Http\Controllers\Pages\SmsPortalController::class, 'searchProjectManagers'])
            ->name('api.project-managers');
        Route::post('/{conversation}/link-installer', [\App\Http\Controllers\Pages\SmsPortalController::class, 'linkInstaller'])
            ->name('link-installer');
        Route::post('/{conversation}/link-project-manager', [\App\Http\Controllers\Pages\SmsPortalController::class, 'linkProjectManager'])
            ->name('link-project-manager');
        Route::post('/{conversation}/create-opportunity', [\App\Http\Controllers\Pages\SmsPortalController::class, 'createOpportunity'])
            ->name('create-opportunity');
        Route::post('/{conversation}/archive', [\App\Http\Controllers\Pages\SmsPortalController::class, 'archive'])
            ->name('archive');
        Route::post('/{conversation}/unarchive', [\App\Http\Controllers\Pages\SmsPortalController::class, 'unarchive'])
            ->name('unarchive');
        Route::delete('/{conversation}', [\App\Http\Controllers\Pages\SmsPortalController::class, 'destroy'])
            ->middleware('role:admin')
            ->name('destroy');
    });

    // Leads
    Route::prefix('leads')->name('leads.')->middleware('role_or_permission:admin|view leads')->group(function () {
        Route::get('/', [\App\Http\Controllers\Pages\LeadManagementController::class, 'index'])->name('index');
        Route::get('/{lead}', [\App\Http\Controllers\Pages\LeadManagementController::class, 'show'])->name('show');
        Route::post('/{lead}/approve', [\App\Http\Controllers\Pages\LeadManagementController::class, 'approve'])
            ->middleware('role_or_permission:admin|manage leads')
            ->name('approve');
        Route::post('/{lead}/deny', [\App\Http\Controllers\Pages\LeadManagementController::class, 'deny'])
            ->middleware('role_or_permission:admin|manage leads')
            ->name('deny');
        Route::post('/{lead}/reply-email', [\App\Http\Controllers\Pages\LeadManagementController::class, 'replyEmail'])
            ->name('reply-email');
        Route::post('/{lead}/reply-sms', [\App\Http\Controllers\Pages\LeadManagementController::class, 'replySms'])
            ->name('reply-sms');
    });

    // Review Requests (site-wide list)
    Route::prefix('review-requests')->name('review-requests.')->middleware('role_or_permission:admin|view reviews')->group(function () {
        Route::get('/', [\App\Http\Controllers\Pages\ReviewRequestController::class, 'index'])->name('index');
    });

    }); // end pages group


// Profile routes (authenticated)
Route::middleware('auth')->group(function () {

    // User Calendar Preferences API
    Route::get('/api/user/calendar-preferences', [UserCalendarPreferenceController::class, 'show'])
        ->name('api.user.calendar_preferences.show');

    Route::post('/api/user/calendar-preferences', [UserCalendarPreferenceController::class, 'upsert'])
        ->name('api.user.calendar_preferences.upsert');

    // Existing profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Email templates (per-user)
    Route::get('/settings/email-templates', [\App\Http\Controllers\Pages\EmailTemplateController::class, 'index'])
        ->name('pages.settings.email-templates.index');
    Route::post('/settings/email-templates/{type}', [\App\Http\Controllers\Pages\EmailTemplateController::class, 'save'])
        ->name('pages.settings.email-templates.save');
    Route::delete('/settings/email-templates/{type}', [\App\Http\Controllers\Pages\EmailTemplateController::class, 'reset'])
        ->name('pages.settings.email-templates.reset');
	
	//estimates
	Route::get('/api/product-pricing', [\App\Http\Controllers\Api\ProductPricingController::class, 'show'])
    ->middleware([
        'permission:view estimates',
        'permission:create estimates',
        'permission:edit estimates',
    ])
    ->name('api.product-pricing');

});

// ─── Mobile auth (unauthenticated) ────────────────────────────────────────────
Route::prefix('m')->name('mobile.')->group(function () {
    Route::get('login', [\App\Http\Controllers\Mobile\MobileSessionController::class, 'create'])
        ->middleware('guest:mobile')
        ->name('login');
    Route::post('login', [\App\Http\Controllers\Mobile\MobileSessionController::class, 'store'])
        ->middleware('guest:mobile')
        ->name('login.store');
    Route::post('logout', [\App\Http\Controllers\Mobile\MobileSessionController::class, 'destroy'])
        ->name('logout');
});

// ─── Mobile views ─────────────────────────────────────────────────────────────
Route::middleware(['auth.mobile'])->prefix('m')->name('mobile.')->group(function () {
    Route::get('/', fn () => view('mobile.home'))->name('home');

    // Time clock
    Route::post('time-clock/in', [\App\Http\Controllers\Pages\TimeClockController::class, 'clockIn'])->name('time-clock.in');
    Route::post('time-clock/out', [\App\Http\Controllers\Pages\TimeClockController::class, 'clockOut'])->name('time-clock.out');
    Route::get('my-hours', [\App\Http\Controllers\Pages\TimeClockController::class, 'mobileHours'])->name('time-clock.my-hours');

    // PDFs inside the app (a PDF opened as its own page there has no way back)
    Route::get('document', [\App\Http\Controllers\Mobile\DocumentViewerController::class, 'show'])->name('document');

    // Push notifications: turn on for this phone, choose types, send a test
    Route::get('notifications', [\App\Http\Controllers\Mobile\NotificationSettingsController::class, 'index'])->name('notifications');
    Route::post('notifications/subscribe', [\App\Http\Controllers\Mobile\NotificationSettingsController::class, 'subscribe'])->name('notifications.subscribe');
    Route::post('notifications/unsubscribe', [\App\Http\Controllers\Mobile\NotificationSettingsController::class, 'unsubscribe'])->name('notifications.unsubscribe');
    Route::post('notifications/preferences', [\App\Http\Controllers\Mobile\NotificationSettingsController::class, 'updatePreferences'])->name('notifications.preferences');
    Route::post('notifications/test', [\App\Http\Controllers\Mobile\NotificationSettingsController::class, 'test'])->name('notifications.test');

    // The Agent (same chats and access as the desktop Agent page; who can use it is set in AI Agent Settings)
    Route::prefix('agent')->name('agent.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Mobile\AgentController::class, 'index'])->name('index');
        Route::get('new', [\App\Http\Controllers\Mobile\AgentController::class, 'create'])->name('create');
        Route::post('send', [\App\Http\Controllers\Mobile\AgentController::class, 'send'])->name('send');
        Route::get('chats/{agentChat}', [\App\Http\Controllers\Mobile\AgentController::class, 'show'])->name('show');
        Route::post('chats/{agentChat}/archive', [\App\Http\Controllers\Mobile\AgentController::class, 'archive'])->name('archive');
        Route::post('chats/{agentChat}/unarchive', [\App\Http\Controllers\Mobile\AgentController::class, 'unarchive'])->name('unarchive');
        Route::post('actions/{agentAction}/undo', [\App\Http\Controllers\Mobile\AgentController::class, 'undo'])->name('actions.undo');
        Route::get('files/{agentChatFile}', [\App\Http\Controllers\Mobile\AgentController::class, 'file'])->name('files.show');
    });

    // SMS inbox on mobile — admin, Manager, and any role given "use sms on mobile"
    Route::prefix('sms')->name('sms.')->middleware('role_or_permission:admin|use sms on mobile')->group(function () {
        Route::get('/', [\App\Http\Controllers\Mobile\SmsController::class, 'index'])->name('index');
        Route::get('/new', [\App\Http\Controllers\Mobile\SmsController::class, 'create'])->name('create');
        Route::post('/new', [\App\Http\Controllers\Mobile\SmsController::class, 'compose'])->name('compose');
        Route::get('/api/customers', [\App\Http\Controllers\Pages\SmsPortalController::class, 'searchCustomers'])->name('api.customers');
        Route::get('/media/{smsMessage}/{index}', [\App\Http\Controllers\Pages\SmsPortalController::class, 'media'])
            ->whereNumber('index')->name('media');
        Route::get('/{conversation}', [\App\Http\Controllers\Mobile\SmsController::class, 'show'])->whereNumber('conversation')->name('show');
        Route::post('/{conversation}/reply', [\App\Http\Controllers\Mobile\SmsController::class, 'reply'])->name('reply');
        Route::post('/{conversation}/archive', [\App\Http\Controllers\Mobile\SmsController::class, 'archive'])->name('archive');
        Route::post('/{conversation}/unarchive', [\App\Http\Controllers\Mobile\SmsController::class, 'unarchive'])->name('unarchive');
    });

    Route::get('po/{purchaseOrder}', [\App\Http\Controllers\Mobile\PurchaseOrderController::class, 'show'])
        ->middleware('role_or_permission:admin|view purchase orders')
        ->name('purchase-orders.show');

    Route::get('po/{purchaseOrder}/receive', [\App\Http\Controllers\Mobile\PurchaseOrderController::class, 'receiveForm'])
        ->middleware('role_or_permission:admin|edit purchase orders')
        ->name('purchase-orders.receive');

    Route::get('inventory', [\App\Http\Controllers\Mobile\InventoryController::class, 'index'])
        ->middleware('role_or_permission:admin|view inventory')
        ->name('inventory.index');

    Route::get('inventory/{receipt}', [\App\Http\Controllers\Mobile\InventoryController::class, 'show'])
        ->middleware('role_or_permission:admin|view purchase orders')
        ->name('inventory.show');

    // Warehouse hub + pick tickets
    Route::middleware('role_or_permission:admin|view inventory')->group(function () {
        Route::get('warehouse', [\App\Http\Controllers\Mobile\WarehouseController::class, 'index'])
            ->name('warehouse.index');

        Route::get('warehouse/pick-tickets', [\App\Http\Controllers\Mobile\WarehouseController::class, 'pickTickets'])
            ->middleware('role_or_permission:admin|view pick tickets')
            ->name('warehouse.pick-tickets.index');

        Route::get('warehouse/pt/{pickTicket}', [\App\Http\Controllers\Mobile\WarehouseController::class, 'showPickTicket'])
            ->middleware('role_or_permission:admin|view pick tickets')
            ->name('warehouse.pick-tickets.show');

        Route::patch('warehouse/pt/{pickTicket}/status', [\App\Http\Controllers\Mobile\WarehouseController::class, 'updatePickTicketStatus'])
            ->middleware('role_or_permission:admin|view pick tickets')
            ->name('warehouse.pick-tickets.update-status');

        Route::get('warehouse/rfc', [\App\Http\Controllers\Mobile\WarehouseController::class, 'rfcs'])
            ->name('warehouse.rfc.index');

        Route::get('warehouse/rfc/{customerReturn}', [\App\Http\Controllers\Mobile\WarehouseController::class, 'showRfc'])
            ->name('warehouse.rfc.show');

        Route::get('warehouse/rtv', [\App\Http\Controllers\Mobile\WarehouseController::class, 'rtvs'])
            ->name('warehouse.rtv.index');

        Route::get('warehouse/rtv/{inventoryReturn}', [\App\Http\Controllers\Mobile\WarehouseController::class, 'showRtv'])
            ->name('warehouse.rtv.show');
    });

    Route::get('work-orders', [\App\Http\Controllers\Mobile\WorkOrderController::class, 'index'])
        ->middleware('role_or_permission:admin|view work orders')
        ->name('work-orders.index');

    Route::get('wo/{workOrder}', [\App\Http\Controllers\Mobile\WorkOrderController::class, 'show'])
        ->middleware('role_or_permission:admin|view work orders')
        ->name('work-orders.show');

    Route::post('wo/{workOrder}/photos', [\App\Http\Controllers\Mobile\WorkOrderController::class, 'uploadPhotos'])
        ->middleware('role_or_permission:admin|view work orders')
        ->name('work-orders.upload-photos');

    Route::get('opportunities', [\App\Http\Controllers\Mobile\OpportunityController::class, 'index'])
        ->name('opportunities.index');

    // Internal (staff-to-staff) messages — same threads as /pages/messages
    Route::get('messages', [\App\Http\Controllers\Mobile\MessageController::class, 'index'])->name('messages.index');
    Route::get('messages/new', [\App\Http\Controllers\Mobile\MessageController::class, 'create'])->name('messages.create');
    Route::get('messages/api/users', [\App\Http\Controllers\Mobile\MessageController::class, 'searchUsers'])->name('messages.api.users');
    Route::get('messages/api/jobs', [\App\Http\Controllers\Mobile\MessageController::class, 'searchJobs'])->name('messages.api.jobs');
    Route::post('messages', [\App\Http\Controllers\Mobile\MessageController::class, 'store'])->name('messages.store');
    Route::get('messages/{thread}', [\App\Http\Controllers\Mobile\MessageController::class, 'show'])->whereNumber('thread')->name('messages.show');
    Route::post('messages/{thread}/reply', [\App\Http\Controllers\Mobile\MessageController::class, 'reply'])->whereNumber('thread')->name('messages.reply');

    Route::get('opportunity/{opportunity}', [\App\Http\Controllers\Mobile\OpportunityController::class, 'show'])
        ->name('opportunity.show');

    Route::get('opportunity/{opportunity}/photos', [\App\Http\Controllers\Mobile\PhotoGalleryController::class, 'show'])
        ->name('opportunity.photos');

    Route::post('opportunity/{opportunity}/photos', [\App\Http\Controllers\Mobile\PhotoGalleryController::class, 'uploadPhotos'])
        ->name('opportunity.photos.upload');

    Route::get('rfms', [\App\Http\Controllers\Mobile\RfmController::class, 'index'])
        ->middleware('role_or_permission:admin|view rfms')
        ->name('rfms.index');

    Route::get('rfm/{rfm}', [\App\Http\Controllers\Mobile\RfmController::class, 'show'])
        ->middleware('role_or_permission:admin|view rfms')
        ->name('rfms.show');

    Route::post('rfm/{rfm}/photos', [\App\Http\Controllers\Mobile\RfmController::class, 'uploadPhotos'])
        ->middleware('role_or_permission:admin|view rfms')
        ->name('rfms.upload-photos');

    Route::get('samples', [\App\Http\Controllers\Mobile\SampleController::class, 'index'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.index');

    Route::get('samples/browse', [\App\Http\Controllers\Mobile\SampleController::class, 'browse'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.browse');

    Route::get('samples/check-out', [\App\Http\Controllers\Mobile\SampleController::class, 'newCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.new');

    Route::post('samples/check-out', [\App\Http\Controllers\Mobile\SampleController::class, 'storeNewCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.new.store');

    Route::get('samples/check-out/lookup', [\App\Http\Controllers\Mobile\SampleController::class, 'lookupForCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.lookup');

    // Same searches the desktop checkout uses
    Route::get('samples/check-out/search', [\App\Http\Controllers\Pages\SampleController::class, 'searchAvailable'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.search');

    Route::get('samples/check-out/customers', [\App\Http\Controllers\Pages\SampleController::class, 'searchCheckoutCustomers'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.customers');

    Route::get('samples/return', [\App\Http\Controllers\Mobile\SampleController::class, 'returnScan'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.return');

    Route::get('samples/return/find', [\App\Http\Controllers\Mobile\SampleController::class, 'findForReturn'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.return.find');

    Route::get('sample/{sampleId}', [\App\Http\Controllers\Mobile\SampleController::class, 'show'])
        ->middleware('role_or_permission:admin|view samples')
        ->name('samples.show');

    Route::get('sample/{sampleId}/checkout', [\App\Http\Controllers\Mobile\SampleController::class, 'checkout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout');

    Route::post('sample/{sampleId}/checkout', [\App\Http\Controllers\Mobile\SampleController::class, 'storeCheckout'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkout.store');

    // Opened from the QR code on a sample checkout receipt
    Route::get('samples/checkouts/{checkoutNumber}', [\App\Http\Controllers\Mobile\SampleController::class, 'checkoutShow'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.show');

    Route::post('samples/checkouts/{checkoutNumber}/return', [\App\Http\Controllers\Mobile\SampleController::class, 'checkoutReturn'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('samples.checkouts.return');

    Route::get('sample/{setId}/checkout-set', [\App\Http\Controllers\Mobile\SampleController::class, 'checkoutSet'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('sample-sets.checkout');

    Route::post('sample/{setId}/checkout-set', [\App\Http\Controllers\Mobile\SampleController::class, 'storeCheckoutSet'])
        ->middleware('role_or_permission:admin|manage sample checkouts')
        ->name('sample-sets.checkout.store');
});

// ─── Installer portal ──────────────────────────────────────────────────────────
Route::middleware(['auth.mobile', 'role:installer'])->prefix('installer')->name('installer.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Installer\DashboardController::class, 'index'])
        ->name('dashboard');

    Route::post('wo/{workOrder}/status', [\App\Http\Controllers\Installer\WorkOrderController::class, 'updateStatus'])
        ->name('wo.update-status');
});

require __DIR__ . '/auth.php';
