<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->boolean('is_paid')->default(true);
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('is_system')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('leave_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->string('employment_type', 40)->default('permanent');
            $table->decimal('annual_entitlement_days', 6, 2)->default(0);
            $table->string('accrual_method', 30)->default('none'); // upfront, monthly, none
            $table->decimal('max_carry_forward_days', 6, 2)->default(0);
            $table->boolean('allow_encashment')->default(false);
            $table->boolean('exclude_weekly_offs')->default(false);
            $table->boolean('exclude_holidays')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['leave_type_id', 'employment_type'], 'leave_policy_type_emp_unique');
        });

        Schema::create('leave_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_days', 5, 2);
            $table->text('reason');
            $table->string('status', 30)->default('pending'); // pending, approved, rejected, cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status', 'start_date'], 'leave_app_emp_status_idx');
        });

        Schema::create('leave_balance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('leave_year');
            $table->string('transaction_type', 40); // opening, accrual, consumption, cancellation_reversal, carry_forward, encashment, manual_adjustment
            $table->decimal('delta_days', 6, 2);
            $table->string('reference_type', 120)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['employee_id', 'leave_type_id', 'leave_year'], 'leave_ledger_emp_type_yr_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_balance_transactions');
        Schema::dropIfExists('leave_applications');
        Schema::dropIfExists('leave_policies');
        Schema::dropIfExists('leave_types');
    }
};
