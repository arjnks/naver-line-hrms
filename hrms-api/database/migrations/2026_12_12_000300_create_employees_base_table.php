<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 40)->unique();
            $table->string('biometric_pin', 40)->nullable()->unique();
            $table->string('full_name', 150);
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('designations')->restrictOnDelete();
            $table->foreignId('reporting_manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employment_type', 40)->default('permanent');
            $table->string('employment_status', 30)->default('active')->index();
            $table->date('date_of_joining');
            $table->date('last_working_day')->nullable();
            $table->string('passport_number', 60)->nullable();
            $table->date('passport_expiry')->nullable()->index();
            $table->string('visa_type', 60)->nullable();
            $table->date('visa_expiry')->nullable()->index();
            $table->string('emirates_id_number', 60)->nullable();
            $table->date('emirates_id_expiry')->nullable()->index();
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable()->index();
            $table->text('residential_address')->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('iban', 50)->nullable();
            $table->timestamps();

            $table->index(['department_id', 'employment_status']);
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('manager_employee_id')
                ->references('id')
                ->on('employees')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['manager_employee_id']);
        });
        Schema::dropIfExists('employees');
    }
};
