<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which roles may do what through the agent (Agent page and agent@ email), set by an
 * admin in AI Agent Settings. It narrows, never widens: the person also needs the normal
 * Floor Manager permission for the action. Admins can always do everything.
 *
 * Seeded so nothing changes on deploy: each role gets the actions its FM permissions
 * already allow.
 */
return new class extends Migration
{
    /** action => FM permission, as in App\Services\Agent\AgentAccessGate::ACTIONS at the time. */
    private const SEED = [
        'look_up' => 'view opportunities',
        'create_customers' => 'create customers',
        'create_opportunities' => 'create opportunities',
        'update_opportunities' => 'edit opportunities',
        'book_measures' => 'create rfms',
        'change_measures' => 'edit rfms',
        'attach_files' => 'create documents',
        'add_notes' => 'view opportunities',
    ];

    public function up(): void
    {
        Schema::create('agent_access', function (Blueprint $table) {
            $table->id();
            $table->string('role');
            $table->string('action', 40);
            $table->boolean('allowed')->default(false);
            $table->timestamps();

            $table->unique(['role', 'action']);
        });

        Schema::table('agent_settings', function (Blueprint $table) {
            // Agent page messages per person per day (admins aren't limited); null = no limit
            $table->unsignedInteger('daily_messages_per_user')->nullable()->default(100)->after('rate_limit_per_sender_per_hour');
        });

        $guard = config('auth.defaults.guard', 'web');
        $roles = DB::table('roles')->where('name', '<>', 'admin')->get(['id', 'name']);
        $now = now();

        foreach ($roles as $role) {
            $has = DB::table('role_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $role->id)
                ->where('permissions.guard_name', $guard)
                ->pluck('permissions.name')
                ->all();

            foreach (self::SEED as $action => $permission) {
                DB::table('agent_access')->insert([
                    'role' => $role->name,
                    'action' => $action,
                    'allowed' => in_array($permission, $has, true),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('agent_settings', function (Blueprint $table) {
            $table->dropColumn('daily_messages_per_user');
        });
        Schema::dropIfExists('agent_access');
    }
};
