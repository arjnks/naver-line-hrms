<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('daily_rate_basis', 30)->default('calendar_days'); // calendar_days, fixed_days
            $table->decimal('fixed_days_divisor', 6, 2)->default(30.00);
            $table->string('overtime_base', 30)->default('basic_salary'); // basic_salary, gross_salary
            $table->decimal('overtime_monthly_hours', 6, 2)->default(240.00);
            $table->decimal('overtime_rate_multiplier', 5, 2)->default(1.25);
            $table->string('unpaid_leave_deduction_basis', 30)->default('gross_daily'); // gross_daily, basic_daily
            $table->string('absent_deduction_basis', 30)->default('none'); // gross_daily, basic_daily, none
            $table->boolean('is_confirmed_by_client')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('overtime_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('attendance_daily_record_id')->nullable()->constrained('attendance_daily_records')->nullOnDelete();
            $table->date('work_date')->index();
            $table->unsignedInteger('raw_minutes')->default(0);
            $table->unsignedInteger('approved_minutes')->default(0);
            $table->decimal('rate_multiplier', 5, 2)->nullable();
            $table->string('source', 30)->default('manual_adjustment'); // attendance, manual_adjustment
            $table->string('status', 30)->default('pending'); // pending, approved, rejected, paid
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date', 'status'], 'ot_emp_date_status_idx');
        });

        Schema::create('bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('title', 150);
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->default('pending'); // pending, approved, paid, cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['period_year', 'period_month', 'status'], 'bonus_period_status_idx');
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->date('cutoff_date');
            $table->foreignId('payroll_policy_id')->constrained('payroll_policies')->restrictOnDelete();
            $table->string('run_type', 30)->default('regular'); // regular, adjustment
            $table->foreignId('parent_payroll_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->string('status', 30)->default('draft'); // draft, calculated, reviewed, approved, finalized
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_earnings', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['period_year', 'period_month', 'status'], 'payroll_run_period_status_idx');
        });

        Schema::create('payroll_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('salary_structure_id')->constrained('employee_salary_structures')->restrictOnDelete();
            // Immutable snapshot fields
            $table->string('employee_code_snap', 40);
            $table->string('employee_name_snap', 150);
            $table->string('department_name_snap', 120);
            $table->string('designation_name_snap', 120);
            $table->string('bank_name_snap', 120)->nullable();
            $table->string('iban_snap', 50)->nullable();
            $table->decimal('paid_days', 5, 2)->default(0);
            $table->decimal('unpaid_leave_days', 5, 2)->default(0);
            $table->decimal('absent_days', 5, 2)->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('total_allowances', 12, 2);
            $table->decimal('gross_salary', 12, 2);
            $table->decimal('overtime_amount', 12, 2)->default(0);
            $table->decimal('bonus_amount', 12, 2)->default(0);
            $table->decimal('incentive_amount', 12, 2)->default(0);
            $table->decimal('other_earnings', 12, 2)->default(0);
            $table->decimal('total_earnings', 12, 2);
            $table->decimal('total_deductions', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2);
            $table->json('calculation_meta_json')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id'], 'payroll_rec_run_emp_unique');
        });

        Schema::create('payroll_record_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_record_id')->constrained('payroll_records')->cascadeOnDelete();
            $table->string('line_type', 20); // earning, deduction
            $table->string('code', 50);
            $table->string('label', 150);
            $table->decimal('amount', 12, 2);
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamps();

            $table->index(['payroll_record_id', 'line_type'], 'payroll_line_rec_type_idx');
        });

        Schema::create('payroll_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->string('stage', 30); // prepared, calculated, reviewed, approved, finalized, rejected
            $table->foreignId('acted_by')->constrained('users')->restrictOnDelete();
            $table->text('comments')->nullable();
            $table->timestamp('acted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_approvals');
        Schema::dropIfExists('payroll_record_lines');
        Schema::dropIfExists('payroll_records');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('bonuses');
        Schema::dropIfExists('overtime_records');
        Schema::dropIfExists('payroll_policies');
    }
};
