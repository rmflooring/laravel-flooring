<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentEmailSender;
use App\Models\AgentNotificationSetting;
use App\Models\AgentSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AgentSettingsController extends Controller
{
    public function index(): View
    {
        $settings = AgentSetting::current();

        $bccEnabled = AgentNotificationSetting::pluck('admin_bcc_enabled', 'task_type');

        return view('admin.settings.agent', [
            'settings' => $settings,
            'senders' => AgentEmailSender::with('user:id,name,email')->orderBy('name')->orderBy('email')->get(),
            'staff' => User::whereNotNull('email')->orderBy('name')->get(['id', 'name', 'email']),
            'taskTypes' => AgentTaskController::TASK_TYPES,
            'bccEnabled' => $bccEnabled,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'admin_notification_email' => ['nullable', 'email', 'max:255'],
            'rate_limit_per_sender_per_hour' => ['required', 'integer', 'min:1'],
            'bcc' => ['nullable', 'array'],
            'bcc.*' => ['string'],
        ]);

        $settings = AgentSetting::current();
        $settings->update([
            'admin_notification_email' => $validated['admin_notification_email'] ?: null,
            'rate_limit_per_sender_per_hour' => $validated['rate_limit_per_sender_per_hour'],
        ]);

        $bcc = $request->input('bcc', []);
        foreach (AgentTaskController::TASK_TYPES as $taskType) {
            AgentNotificationSetting::updateOrCreate(
                ['task_type' => $taskType],
                ['admin_bcc_enabled' => ($bcc[$taskType] ?? '0') === '1'],
            );
        }

        return back()->with('success', 'Agent settings saved.');
    }
}
