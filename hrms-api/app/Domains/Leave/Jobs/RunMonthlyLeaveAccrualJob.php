<?php

namespace App\Domains\Leave\Jobs;

use App\Domains\Leave\Services\LeaveService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunMonthlyLeaveAccrualJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $year,
        public readonly int $month,
    ) {}

    public function handle(LeaveService $leaveService): void
    {
        $leaveService->runMonthlyAccrual($this->year, $this->month);
    }
}
