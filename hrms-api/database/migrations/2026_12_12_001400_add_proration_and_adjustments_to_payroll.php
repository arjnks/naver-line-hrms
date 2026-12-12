<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_policies', function (Blueprint $table) {
            $table->boolean('prorate_mid_month')->default(true)->after('absent_deduction_basis');
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('adjustment_type', 20); // earning, deduction
            $table->string('title', 150);
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->default('pending'); // pending, approved, applied, cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['period_year', 'period_month', 'status'], 'pay_adj_period_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::table('payroll_policies', function (Blueprint $table) {
            $table->dropColumn('prorate_mid_month');
        });
    }
};
