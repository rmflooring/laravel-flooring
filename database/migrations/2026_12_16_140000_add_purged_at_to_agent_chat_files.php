<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When agent:prune-chat-files deleted the stored copy (the row stays so the chat can show it). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_chat_files', function (Blueprint $table) {
            $table->timestamp('purged_at')->nullable()->after('size_bytes');
            $table->index(['purged_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_chat_files', function (Blueprint $table) {
            $table->dropIndex(['purged_at', 'created_at']);
            $table->dropColumn('purged_at');
        });
    }
};
