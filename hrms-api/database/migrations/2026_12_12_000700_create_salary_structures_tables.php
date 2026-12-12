<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('component_type', 20)->default('earning'); // earning, deduction
            $table->boolean('is_basic')->default(false);
            $table->boolean('is_fixed')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('employee_salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('gross_salary', 12, 2);
            $table->text('revision_reason')->nullable();
            $table->string('status', 30)->default('active'); // active, superseded, pending_approval
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from', 'status'], 'emp_salary_eff_status_idx');
        });

        Schema::create('employee_salary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_structure_id')->constrained('employee_salary_structures')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('salary_components')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['salary_structure_id', 'salary_component_id'], 'salary_struct_comp_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_salary_items');
        Schema::dropIfExists('employee_salary_structures');
        Schema::dropIfExists('salary_components');
    }
};
