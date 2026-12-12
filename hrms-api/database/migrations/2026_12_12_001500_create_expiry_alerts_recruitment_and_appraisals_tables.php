<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_expiry_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->enum('source', ['profile', 'document_vault']);
            $table->string('item_type', 40);
            $table->string('reference', 150)->nullable();
            $table->date('expiry_date');
            $table->integer('threshold_days');
            $table->integer('days_remaining');
            $table->enum('status', ['unread', 'acknowledged'])->default('unread');
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['employee_id', 'source', 'item_type', 'expiry_date', 'threshold_days'],
                'doc_expiry_alerts_unique'
            );
            $table->index(['status', 'threshold_days']);
        });

        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('title', 150);
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->nullOnDelete();
            $table->string('employment_type', 40)->default('permanent');
            $table->unsignedInteger('headcount')->default(1);
            $table->enum('status', ['open', 'on_hold', 'closed'])->default('open');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('nationality', 80)->nullable();
            $table->string('current_company', 150)->nullable();
            $table->decimal('expected_salary_aed', 12, 2)->nullable();
            $table->enum('stage', ['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'])->default('applied');
            $table->text('interview_notes')->nullable();
            $table->foreignId('hired_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('applied_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['job_opening_id', 'stage']);
        });

        Schema::create('appraisal_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->date('period_start');
            $table->date('period_end');
            $table->enum('status', ['draft', 'active', 'closed'])->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('performance_appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->constrained('appraisal_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('self_rating')->nullable();
            $table->unsignedTinyInteger('manager_rating')->nullable();
            $table->decimal('overall_score', 4, 2)->nullable();
            $table->text('goals_summary')->nullable();
            $table->text('self_comments')->nullable();
            $table->text('manager_feedback')->nullable();
            $table->enum('status', ['pending_self', 'pending_review', 'completed'])->default('pending_self');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['cycle_id', 'employee_id']);
            $table->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_appraisals');
        Schema::dropIfExists('appraisal_cycles');
        Schema::dropIfExists('job_candidates');
        Schema::dropIfExists('job_openings');
        Schema::dropIfExists('document_expiry_alerts');
    }
};
