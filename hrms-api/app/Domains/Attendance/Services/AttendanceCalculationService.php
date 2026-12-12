<?php

namespace App\Domains\Attendance\Services;

use App\Domains\Attendance\Models\Holiday;
use App\Domains\Attendance\Models\ShiftSchedule;
use App\Domains\Organization\Models\Employee;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;

class AttendanceCalculationService
{
    public function resolveShift(Employee $employee): ?ShiftSchedule
    {
        return ShiftSchedule::query()
            ->where('is_active', true)
            ->where('department_id', $employee->department_id)
            ->first()
            ?? ShiftSchedule::query()
                ->where('is_active', true)
                ->where('is_default', true)
                ->first();
    }

    /**
     * @return array{
     *   shift_schedule_id: int|null,
     *   worked_minutes: int,
     *   late_minutes: int,
     *   early_departure_minutes: int,
     *   overtime_minutes: int,
     *   status: string
     * }
     */
    public function computeMetrics(
        Employee $employee,
        string $attendanceDate,
        ?CarbonImmutable $checkInUtc,
        ?CarbonImmutable $checkOutUtc,
        ?ShiftSchedule $shift = null,
        ?string $explicitStatus = null,
    ): array {
        $shift = $shift ?? $this->resolveShift($employee);
        $tz = DubaiTime::timezone();
        $dubaiDay = CarbonImmutable::parse($attendanceDate, $tz)->startOfDay();

        $workedMinutes = 0;
        if ($checkInUtc && $checkOutUtc && $checkOutUtc->gt($checkInUtc)) {
            $workedMinutes = (int) $checkInUtc->diffInMinutes($checkOutUtc);
        }

        $lateMinutes = 0;
        $earlyMinutes = 0;
        $overtimeMinutes = 0;

        $isHoliday = Holiday::query()
            ->where('is_active', true)
            ->whereDate('holiday_date', $dubaiDay->toDateString())
            ->where(function ($q) use ($employee) {
                $q->whereNull('department_id')
                    ->orWhere('department_id', $employee->department_id);
            })
            ->exists();

        $isWeeklyOff = false;

        if ($shift) {
            $weeklyOffs = array_map('strtolower', $shift->weekly_off_days ?? []);
            $dayName = strtolower($dubaiDay->format('l'));
            $isWeeklyOff = in_array($dayName, $weeklyOffs, true);

            $shiftStart = CarbonImmutable::parse($attendanceDate.' '.$shift->start_time, $tz);
            $shiftEnd = CarbonImmutable::parse($attendanceDate.' '.$shift->end_time, $tz);
            if ($shift->is_overnight || $shiftEnd->lte($shiftStart)) {
                $shiftEnd = $shiftEnd->addDay();
            }

            if ($checkInUtc && ! $isHoliday && ! $isWeeklyOff) {
                $checkInDubai = $checkInUtc->setTimezone($tz);
                $graceDeadline = $shiftStart->addMinutes((int) $shift->grace_late_minutes);
                if ($checkInDubai->gt($graceDeadline)) {
                    $lateMinutes = (int) $shiftStart->diffInMinutes($checkInDubai);
                }
            }

            if ($checkOutUtc && ! $isHoliday && ! $isWeeklyOff) {
                $checkOutDubai = $checkOutUtc->setTimezone($tz);
                $earlyThreshold = $shiftEnd->subMinutes((int) $shift->grace_early_minutes);
                if ($checkOutDubai->lt($earlyThreshold)) {
                    $earlyMinutes = (int) $checkOutDubai->diffInMinutes($shiftEnd);
                } elseif ($checkOutDubai->gt($shiftEnd)) {
                    $overtimeMinutes = (int) $shiftEnd->diffInMinutes($checkOutDubai);
                }
            }
        }

        $status = $explicitStatus;
        if ($status === null) {
            if ($checkInUtc && ! $checkOutUtc) {
                $status = 'incomplete';
            } elseif (! $checkInUtc && ! $checkOutUtc) {
                if ($isHoliday) {
                    $status = 'holiday';
                } elseif ($isWeeklyOff) {
                    $status = 'weekly_off';
                } else {
                    $status = 'absent';
                }
            } elseif ($lateMinutes > 0) {
                $status = 'late';
            } else {
                $status = 'present';
            }
        }

        return [
            'shift_schedule_id' => $shift?->id,
            'worked_minutes' => $workedMinutes,
            'late_minutes' => $lateMinutes,
            'early_departure_minutes' => $earlyMinutes,
            'overtime_minutes' => $overtimeMinutes,
            'status' => $status,
        ];
    }
}
