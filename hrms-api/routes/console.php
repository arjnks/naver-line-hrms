<?php

use App\Domains\Employees\Services\ExpiryAlertService;
use App\Domains\Identity\Models\Role;
use App\Domains\Leave\Jobs\RunMonthlyLeaveAccrualJob;
use App\Models\User;
use App\Support\DubaiTime;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('hrms:leave-accrual {year?} {month?}', function (?int $year = null, ?int $month = null) {
    $now = DubaiTime::now();
    $targetYear = $year ?? $now->year;
    $targetMonth = $month ?? $now->month;

    RunMonthlyLeaveAccrualJob::dispatchSync($targetYear, $targetMonth);
    $this->info("Monthly leave accrual executed for {$targetYear}-{$targetMonth}.");
})->purpose('Run idempotent monthly leave accrual in Asia/Dubai timezone');

Artisan::command('hrms:expiry-alerts', function (ExpiryAlertService $expiryAlertService) {
    $result = $expiryAlertService->scanAndDispatch();
    $this->info("Expiry alert scan completed: {$result['alerts_created']} new alerts created.");
})->purpose('Scan passports, visas, Emirates IDs, and documents for upcoming expiries');

Artisan::command('hrms:bootstrap-admin', function () {
    if (User::query()->exists()) {
        $this->info('Users already exist; skipping admin bootstrap.');

        return;
    }

    $password = (string) env('ADMIN_BOOTSTRAP_PASSWORD', '');
    if (strlen($password) < 8) {
        $this->warn('ADMIN_BOOTSTRAP_PASSWORD is not set (>= 8 chars); skipping initial admin creation.');

        return;
    }

    $adminRoleId = Role::query()->where('name', Role::ADMIN)->value('id');
    if (! $adminRoleId) {
        $this->error('Admin role not found. Run RolePermissionSeeder first.');

        return;
    }

    $username = (string) env('ADMIN_BOOTSTRAP_USERNAME', 'admin');
    $email = (string) env('ADMIN_BOOTSTRAP_EMAIL', 'admin@naverline-hrms.ae');

    User::query()->create([
        'username' => $username,
        'name' => 'System Administrator',
        'email' => $email,
        'password' => Hash::make($password),
        'role_id' => $adminRoleId,
        'is_active' => true,
    ]);

    $this->info("Bootstrapped initial admin user '{$username}'.");
})->purpose('Create initial Admin user only when users table is empty');

Schedule::call(function () {
    $now = DubaiTime::now();
    RunMonthlyLeaveAccrualJob::dispatch($now->year, $now->month);
})
    ->monthlyOn(1, '00:15')
    ->timezone(DubaiTime::timezone())
    ->name('monthly-leave-accrual')
    ->withoutOverlapping();

Schedule::call(function () {
    app(ExpiryAlertService::class)->scanAndDispatch();
})
    ->dailyAt('08:00')
    ->timezone(DubaiTime::timezone())
    ->name('daily-document-expiry-alerts')
    ->withoutOverlapping();
