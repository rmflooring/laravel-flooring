<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentEmailSender;
use App\Models\AgentNotificationSetting;
use App\Models\AgentSetting;
use App\Models\User;
use App\Services\Agent\AgentAccessGate;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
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
            'accessRoles' => $this->accessRoles(),
            'actions' => AgentAccessGate::ACTIONS,
            'access' => app(AgentAccessGate::class)->matrix(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'admin_notification_email' => ['nullable', 'email', 'max:255'],
            'rate_limit_per_sender_per_hour' => ['required', 'integer', 'min:1'],
            'daily_messages_per_user' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'access' => ['nullable', 'array'],
            'bcc' => ['nullable', 'array'],
            'bcc.*' => ['string'],
        ]);

        $settings = AgentSetting::current();
        $settings->update([
            'admin_notification_email' => ($validated['admin_notification_email'] ?? null) ?: null,
            'rate_limit_per_sender_per_hour' => $validated['rate_limit_per_sender_per_hour'],
            'daily_messages_per_user' => $validated['daily_messages_per_user'] ?? null,
        ]);

        $submitted = $request->input('access', []);
        foreach ($this->accessRoles() as $role) {
            foreach (array_keys(AgentAccessGate::ACTIONS) as $action) {
                DB::table('agent_access')->updateOrInsert(
                    ['role' => $role['name'], 'action' => $action],
                    ['allowed' => ($submitted[$role['name']][$action] ?? '0') === '1', 'updated_at' => now()],
                );
            }
        }

        $bcc = $request->input('bcc', []);
        foreach (AgentTaskController::TASK_TYPES as $taskType) {
            AgentNotificationSetting::updateOrCreate(
                ['task_type' => $taskType],
                ['admin_bcc_enabled' => ($bcc[$taskType] ?? '0') === '1'],
            );
        }

        return back()->with('success', 'Agent settings saved.');
    }

    /**
     * Roles for the access grid (admin is always allowed), each with the FM permissions
     * it has, so the grid can show where a tick won't help because the FM permission is missing.
     */
    private function accessRoles(): array
    {
        return Role::with('permissions:id,name')->withCount('users')->where('name', '<>', 'admin')->orderBy('name')->get()
            ->map(fn (Role $r) => [
                'name' => $r->name,
                'users' => $r->users_count,
                'permissions' => $r->permissions->pluck('name')->all(),
            ])->all();
    }
}
