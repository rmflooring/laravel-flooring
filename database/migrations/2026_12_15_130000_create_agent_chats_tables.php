<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chats on the Agent page (where staff ask Claude to look things up and, from
 * checkpoint 3, do things in Floor Manager). Separate from the Knowledge Assistant's
 * agent_conversations/agent_queries, which store one question/answer pair per row;
 * Agent chats store each message on its own row plus the record cards it showed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'archived_at', 'updated_at']);
        });

        Schema::create('agent_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_chat_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10); // user | assistant
            $table->text('content');
            // Record cards shown under an assistant reply (customers, opportunities)
            $table->json('cards')->nullable();
            // Short note of the records behind this reply, replayed to Claude on later
            // turns so "the second one" or "that job" still make sense.
            $table->text('context')->nullable();
            $table->boolean('is_error')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_chat_messages');
        Schema::dropIfExists('agent_chats');
    }
};
