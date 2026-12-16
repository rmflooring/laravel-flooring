<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may email the agent (agent@rmflooring.ca): an admin-managed list of individual
 * addresses, replacing the old allowed-domains / allowed-addresses text boxes on
 * agent_settings. Existing entries are carried over:
 *   - every allowed address becomes a row
 *   - every allowed domain becomes one row per active FM user with an email on it
 *     (a whole-domain rule can't be kept — only listed people may email the agent now)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_email_senders', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $settings = DB::table('agent_settings')->first();
        if (! $settings) {
            return;
        }

        $addresses = json_decode($settings->allowed_sender_addresses ?? '[]', true) ?: [];
        $domains = json_decode($settings->allowed_sender_domains ?? '[]', true) ?: [];

        $emails = collect($addresses)->map(fn ($e) => strtolower(trim($e)));

        foreach ($domains as $domain) {
            $domain = strtolower(trim($domain));
            if ($domain === '') {
                continue;
            }
            $emails = $emails->merge(
                DB::table('users')
                    ->whereRaw('LOWER(email) LIKE ?', ['%@' . $domain])
                    ->pluck('email')
                    ->map(fn ($e) => strtolower($e))
            );
        }

        $now = now();
        foreach ($emails->filter()->unique() as $email) {
            DB::table('agent_email_senders')->insert([
                'email' => $email,
                'name' => DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->value('name'),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_email_senders');
    }
};
