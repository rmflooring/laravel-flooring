<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files someone sends with a message on the Agent page. They sit here (on the private
 * local disk) until the agent attaches them to a job, which copies them into the job's
 * folder as normal opportunity documents. Which job each file went to is recorded on
 * the attach_files agent_actions row, so it can be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_chat_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_chat_message_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->string('extension', 20)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_chat_files');
    }
};
