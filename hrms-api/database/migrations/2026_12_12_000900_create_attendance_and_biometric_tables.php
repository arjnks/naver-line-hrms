<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_sn', 80)->unique();
            $table->string('device_name', 120);
            $table->string('location', 120)->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('biometric_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('sync_batch_uuid')->unique();
            $table->string('source', 40); // csv_import, biotime_agent
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('records_received')->default(0);
            $table->unsignedInteger('records_inserted')->default(0);
            $table->unsignedInteger('records_duplicate')->default(0);
            $table->string('status', 30)->default('success'); // success, partial, failed
            $table->text('error_message')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['status', 'started_at']);
        });

        Schema::create('biometric_raw_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_log_id')->constrained('biometric_sync_logs')->cascadeOnDelete();
            $table->string('device_sn', 80);
            $table->string('external_punch_id', 100)->nullable();
            $table->string('biometric_pin', 40);
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->dateTime('punched_at_utc');
            $table->string('punch_state', 30)->default('unknown'); // check_in, check_out, unknown
            $table->json('raw_payload')->nullable();
            $table->string('processing_status', 30)->default('pending'); // pending, processed, ignored_duplicate, unmapped_employee, error
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['device_sn', 'biometric_pin', 'punched_at_utc'], 'bio_punch_idempotent_unique');
            $table->index(['processing_status', 'punched_at_utc']);
        });

        Schema::create('attendance_daily_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('attendance_date'); // Business date in Asia/Dubai
            $table->foreignId('shift_schedule_id')->nullable()->constrained('shift_schedules')->nullOnDelete();
            $table->dateTime('check_in_utc')->nullable();
            $table->dateTime('check_out_utc')->nullable();
            $table->unsignedInteger('worked_minutes')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('early_departure_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->string('status', 40)->default('present');
            $table->string('source', 30)->default('manual'); // manual, csv_import, biometric, leave, system
            $table->text('notes')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'attendance_date'], 'att_emp_date_unique');
            $table->index(['attendance_date', 'status']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_daily_record_id')->constrained('attendance_daily_records')->cascadeOnDelete();
            $table->json('original_snapshot');
            $table->json('proposed_snapshot');
            $table->text('reason');
            $table->string('status', 30)->default('pending'); // pending, approved, rejected
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['attendance_daily_record_id', 'status'], 'att_corr_rec_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_daily_records');
        Schema::dropIfExists('biometric_raw_punches');
        Schema::dropIfExists('biometric_sync_logs');
        Schema::dropIfExists('biometric_devices');
    }
};
