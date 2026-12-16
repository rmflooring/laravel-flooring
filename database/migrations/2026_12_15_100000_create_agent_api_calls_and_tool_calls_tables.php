<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared logging for every AI agent (email agent, knowledge chat, and the upcoming
 * Agent page), written by App\Services\Agent\AgentRunner:
 *   - agent_api_calls: one row per Claude API request (model + token usage, for cost)
 *   - agent_tool_calls: one row per tool the agent called (the audit log)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_api_calls', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20); // email | knowledge | command
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('agent_task_id')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('model', 60);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->string('stop_reason', 30)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['channel', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('agent_task_id');
        });

        Schema::create('agent_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('agent_task_id')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('tool', 60);
            $table->json('input')->nullable();
            $table->boolean('is_error')->default(false);
            $table->text('result_summary')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['channel', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('agent_task_id');
            $table->index('conversation_id');
            $table->index('tool');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_tool_calls');
        Schema::dropIfExists('agent_api_calls');
    }
};
