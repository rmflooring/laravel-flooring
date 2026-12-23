<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which employees clock in, and the login they clock in with (set by an admin).
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')->constrained('users')->nullOnDelete();
            $table->boolean('tracks_time')->default(false)->after('status');
        });

        // Approved weekly schedule: one row per working weekday (no row = day off).
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0 = Sunday … 6 = Saturday
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'weekday']);
        });

        // One-off changes for a date: a day off, or different hours.
        Schema::create('employee_schedule_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_off')->default(false);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        // One clock-in → clock-out shift. The schedule is copied in at clock-in so later
        // schedule edits never rewrite past hours.
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('work_date');
            $table->dateTime('clock_in_at');
            $table->dateTime('clock_out_at')->nullable();
            $table->dateTime('sched_start')->nullable();
            $table->dateTime('sched_end')->nullable();
            $table->unsignedSmallInteger('sched_break_minutes')->default(0);
            $table->unsignedInteger('counted_minutes')->default(0);  // inside the schedule, after rounding
            $table->unsignedInteger('extra_minutes')->default(0);    // outside the schedule: needs approval
            $table->unsignedInteger('extra_approved_minutes')->nullable();
            $table->string('extra_status', 20)->default('none');     // none | pending | approved | declined
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->string('status', 20)->default('open');           // open | closed
            $table->string('source', 20)->nullable();                // web | mobile
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
            $table->index(['extra_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('employee_schedule_overrides');
        Schema::dropIfExists('employee_schedules');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('tracks_time');
        });
    }
};
