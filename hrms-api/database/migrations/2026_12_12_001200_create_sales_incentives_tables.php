<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_incentive_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('calculation_basis', 40); // invoiced_revenue, collected_revenue, milestone, tiered
            $table->json('config_json'); // min_target, commission_percent, tiers, etc.
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->decimal('target_amount', 14, 2)->default(0);
            $table->decimal('invoiced_amount', 14, 2)->default(0);
            $table->decimal('collected_amount', 14, 2)->default(0);
            $table->decimal('milestone_bonus_amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'period_year', 'period_month'], 'sales_target_emp_period_unique');
        });

        Schema::create('sales_incentive_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('rule_id')->constrained('sales_incentive_rules')->restrictOnDelete();
            $table->foreignId('sales_target_id')->constrained('sales_targets')->restrictOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->decimal('eligible_amount', 14, 2);
            $table->decimal('calculated_incentive', 12, 2);
            $table->decimal('approved_incentive', 12, 2)->nullable();
            $table->string('status', 30)->default('draft'); // draft, recommended, verified, approved, paid, rejected
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('payroll_record_id')->nullable()->constrained('payroll_records')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['period_year', 'period_month', 'status'], 'sales_inc_period_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_incentive_records');
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('sales_incentive_rules');
    }
};
