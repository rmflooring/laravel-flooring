<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An SMS conversation can belong to an installer or a customer's project manager, not only a customer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_conversations', function (Blueprint $table) {
            $table->foreignId('installer_id')->nullable()->after('opportunity_id')->constrained('installers')->nullOnDelete();
            $table->foreignId('project_manager_id')->nullable()->after('installer_id')->constrained('project_managers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sms_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_manager_id');
            $table->dropConstrainedForeignId('installer_id');
        });
    }
};
