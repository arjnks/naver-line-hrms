<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans_and_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('request_type', 30); // loan, salary_advance
            $table->decimal('requested_amount', 12, 2);
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->unsignedSmallInteger('repayment_months')->default(1);
            $table->decimal('instalment_amount', 12, 2)->nullable();
            $table->decimal('outstanding_balance', 12, 2)->default(0);
            $table->text('reason');
            $table->string('status', 30)->default('pending'); // pending, recommended, approved, disbursed, repaying, settled, rejected
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disbursed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'loan_emp_status_idx');
        });

        Schema::create('loan_repayment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('loans_and_advances')->cascadeOnDelete();
            $table->unsignedSmallInteger('instalment_number');
            $table->unsignedSmallInteger('due_year');
            $table->unsignedTinyInteger('due_month');
            $table->decimal('scheduled_amount', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('pending'); // pending, deducted, settled_on_exit, waived
            $table->foreignId('payroll_record_id')->nullable()->constrained('payroll_records')->nullOnDelete();
            $table->unsignedBigInteger('final_settlement_id')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'instalment_number'], 'loan_inst_unique');
            $table->index(['due_year', 'due_month', 'status'], 'loan_due_period_status_idx');
        });

        Schema::create('resignations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('exit_type', 30)->default('resignation'); // resignation, termination
            $table->date('submitted_date');
            $table->unsignedSmallInteger('notice_period_days')->default(30);
            $table->date('last_working_day');
            $table->text('reason');
            $table->string('status', 30)->default('submitted'); // submitted, approved, withdrawn, completed
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'resign_emp_status_idx');
        });

        Schema::create('asset_clearances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resignation_id')->constrained('resignations')->cascadeOnDelete();
            $table->string('asset_name', 150);
            $table->string('asset_tag', 80)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('status', 30)->default('pending'); // pending, cleared, deduction_required
            $table->decimal('deduction_amount', 12, 2)->default(0);
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cleared_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('eos_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->decimal('min_service_years', 5, 2)->default(1.00);
            $table->decimal('first_tier_years', 5, 2)->default(5.00);
            $table->decimal('first_tier_days_per_year', 6, 2)->default(21.00);
            $table->decimal('subsequent_days_per_year', 6, 2)->default(30.00);
            $table->decimal('daily_divisor', 6, 2)->default(30.00);
            $table->boolean('exclude_unpaid_leave')->default(true);
            $table->boolean('is_confirmed_by_client')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('final_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resignation_id')->unique()->constrained('resignations')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('eos_policy_id')->nullable()->constrained('eos_policies')->nullOnDelete();
            $table->decimal('basic_salary_snap', 12, 2);
            $table->decimal('service_years', 6, 3);
            $table->decimal('pending_salary_amount', 12, 2)->default(0);
            $table->decimal('unpaid_salary_amount', 12, 2)->default(0);
            $table->decimal('leave_encashment_days', 6, 2)->default(0);
            $table->decimal('leave_encashment_amount', 12, 2)->default(0);
            $table->decimal('gratuity_amount', 12, 2)->default(0);
            $table->decimal('loan_deduction_amount', 12, 2)->default(0);
            $table->decimal('asset_deduction_amount', 12, 2)->default(0);
            $table->decimal('other_adjustments', 12, 2)->default(0);
            $table->decimal('net_settlement_amount', 12, 2);
            $table->json('calculation_breakdown_json')->nullable();
            $table->string('status', 30)->default('draft'); // draft, verified, approved, paid
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('final_settlement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('final_settlement_id')->constrained('final_settlements')->cascadeOnDelete();
            $table->string('line_type', 20); // earning, deduction
            $table->string('label', 150);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('final_settlement_lines');
        Schema::dropIfExists('final_settlements');
        Schema::dropIfExists('eos_policies');
        Schema::dropIfExists('asset_clearances');
        Schema::dropIfExists('resignations');
        Schema::dropIfExists('loan_repayment_schedules');
        Schema::dropIfExists('loans_and_advances');
    }
};
