<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dateTime('reminded_at')->nullable()->after('note');     // forgot-to-clock-out push sent
            $table->boolean('auto_closed')->default(false)->after('reminded_at'); // closed by the system, needs review
        });

        // Overtime only counts once approved. One decision per employee per day:
        // reviewed_minutes = the overtime there was when decided; anything above it is pending again.
        Schema::create('time_overtime_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->unsignedInteger('reviewed_minutes');
            $table->unsignedInteger('approved_minutes');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });

        // An approved (locked) pay period: no more changes to its time.
        Schema::create('time_pay_periods', function (Blueprint $table) {
            $table->id();
            $table->date('start_date');
            $table->date('end_date')->unique();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('locked_at');
            $table->timestamps();
        });

        // Every admin correction or approval, with the reason.
        Schema::create('time_entry_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('time_entry_id')->nullable(); // kept after the entry is deleted
            $table->date('work_date')->nullable();
            $table->string('action', 40); // edited | added | deleted | extra_reviewed | overtime_reviewed | auto_closed | period_locked | period_unlocked
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entry_changes');
        Schema::dropIfExists('time_pay_periods');
        Schema::dropIfExists('time_overtime_decisions');
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropColumn(['reminded_at', 'auto_closed']);
        });
    }
};
