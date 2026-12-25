<?php

namespace App\Domains\Employees\Services;

use App\Domains\Attendance\Services\AttendanceService;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeEmploymentHistory;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function create(array $data, ?User $actor = null): Employee
    {
        return DB::transaction(function () use ($data, $actor) {
            if (! empty($data['reporting_manager_id']) && ! Employee::query()->whereKey($data['reporting_manager_id'])->exists()) {
                throw ValidationException::withMessages([
                    'reporting_manager_id' => ['Selected reporting manager does not exist.'],
                ]);
            }

            $employee = Employee::query()->create($data);

            EmployeeEmploymentHistory::query()->create([
                'employee_id' => $employee->id,
                'change_type' => 'hired',
                'department_id' => $employee->department_id,
                'designation_id' => $employee->designation_id,
                'reporting_manager_id' => $employee->reporting_manager_id,
                'employment_type' => $employee->employment_type,
                'employment_status' => $employee->employment_status,
                'effective_from' => $employee->date_of_joining,
                'notes' => 'Initial employee onboarding record',
                'changed_by' => $actor?->id,
                'created_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: 'employee.created',
                auditable: $employee,
                newValues: $employee->toArray(),
                actorUserId: $actor?->id,
            );

            app(AttendanceService::class)->reprocessUnmappedPunches($actor, $employee);

            return $employee->load(['department', 'designation', 'reportingManager']);
        });
    }

    public function update(Employee $employee, array $data, ?User $actor = null, ?string $effectiveFrom = null, ?string $notes = null): Employee
    {
        if (array_key_exists('reporting_manager_id', $data) && $data['reporting_manager_id'] !== null) {
            $this->assertNoManagerCycle($employee->id, (int) $data['reporting_manager_id']);
        }

        return DB::transaction(function () use ($employee, $data, $actor, $effectiveFrom, $notes) {
            $trackedFields = ['department_id', 'designation_id', 'reporting_manager_id', 'employment_type', 'employment_status'];
            $oldValues = $employee->getAttributes();

            $employee->fill($data);
            $dirty = $employee->getDirty();
            $employee->save();

            if (array_key_exists('date_of_joining', $dirty)) {
                $oldDoj = substr((string) ($oldValues['date_of_joining'] ?? ''), 0, 10);
                EmployeeEmploymentHistory::query()
                    ->where('employee_id', $employee->id)
                    ->where('change_type', 'hired')
                    ->when($oldDoj !== '', fn ($q) => $q->whereDate('effective_from', $oldDoj))
                    ->update(['effective_from' => $employee->date_of_joining]);
            }

            $historyChanges = array_intersect(array_keys($dirty), $trackedFields);
            if ($historyChanges !== []) {
                $changeDate = $effectiveFrom ?? DubaiTime::todayDate();
                $this->closePreviousHistory($employee->id, $changeDate);

                EmployeeEmploymentHistory::query()->create([
                    'employee_id' => $employee->id,
                    'change_type' => implode(',', $historyChanges),
                    'department_id' => $employee->department_id,
                    'designation_id' => $employee->designation_id,
                    'reporting_manager_id' => $employee->reporting_manager_id,
                    'employment_type' => $employee->employment_type,
                    'employment_status' => $employee->employment_status,
                    'effective_from' => $changeDate,
                    'notes' => $notes ?? 'Employee record updated',
                    'changed_by' => $actor?->id,
                    'created_at' => now('UTC'),
                ]);
            }

            if ($dirty !== []) {
                $this->auditLogger->record(
                    eventType: 'employee.updated',
                    auditable: $employee,
                    oldValues: array_intersect_key($oldValues, $dirty),
                    newValues: $dirty,
                    actorUserId: $actor?->id,
                );
            }

            if (array_key_exists('biometric_pin', $dirty)) {
                app(AttendanceService::class)->reconcilePinReassignment($employee, $oldValues['biometric_pin'] ?? null, $actor);
            }

            if (array_key_exists('biometric_pin', $dirty) || array_key_exists('employee_code', $dirty)) {
                app(AttendanceService::class)->reprocessUnmappedPunches($actor, $employee);
            }

            return $employee->fresh(['department', 'designation', 'reportingManager']);
        });
    }

    public function changeStatus(Employee $employee, string $status, ?string $lastWorkingDay, ?string $notes, ?User $actor = null): Employee
    {
        return DB::transaction(function () use ($employee, $status, $lastWorkingDay, $notes, $actor) {
            $oldStatus = $employee->employment_status;
            $oldLwd = $employee->last_working_day?->toDateString();

            $employee->update([
                'employment_status' => $status,
                'last_working_day' => $status === 'active' ? null : ($lastWorkingDay ?? DubaiTime::todayDate()),
            ]);

            $effectiveDate = $lastWorkingDay ?? DubaiTime::todayDate();
            $this->closePreviousHistory($employee->id, $effectiveDate);

            EmployeeEmploymentHistory::query()->create([
                'employee_id' => $employee->id,
                'change_type' => 'status',
                'department_id' => $employee->department_id,
                'designation_id' => $employee->designation_id,
                'reporting_manager_id' => $employee->reporting_manager_id,
                'employment_type' => $employee->employment_type,
                'employment_status' => $status,
                'effective_from' => $effectiveDate,
                'notes' => $notes ?? "Employment status changed from {$oldStatus} to {$status}",
                'changed_by' => $actor?->id,
                'created_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: 'employee.status_changed',
                auditable: $employee,
                oldValues: ['employment_status' => $oldStatus, 'last_working_day' => $oldLwd],
                newValues: ['employment_status' => $status, 'last_working_day' => $employee->last_working_day?->toDateString()],
                actorUserId: $actor?->id,
            );

            return $employee->fresh(['department', 'designation', 'reportingManager']);
        });
    }

    /**
     * @return array{imported_count: int, employees: list<array<string, mixed>>}
     */
    public function importCsv(UploadedFile $file, ?User $actor = null): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => ['Unable to read uploaded CSV file.']]);
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => ['CSV file is empty or malformed.']]);
        }

        $header = array_map(fn ($col) => strtolower(trim((string) $col)), $header);
        $requiredCols = ['employee_code', 'full_name', 'department_code', 'designation_title', 'date_of_joining'];
        foreach ($requiredCols as $req) {
            if (! in_array($req, $header, true)) {
                fclose($handle);
                throw ValidationException::withMessages([
                    'file' => ["Missing required CSV column: {$req}"],
                ]);
            }
        }

        $departments = Department::query()->get()->keyBy(fn (Department $d) => strtoupper($d->code));
        $imported = [];
        $rowErrors = [];
        $line = 1;

        try {
            return DB::transaction(function () use ($handle, $header, $departments, &$imported, &$rowErrors, &$line, $actor) {
                while (($row = fgetcsv($handle)) !== false) {
                    $line++;
                    if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                        continue;
                    }

                    $assoc = [];
                    foreach ($header as $idx => $col) {
                        $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
                    }

                    $deptCode = strtoupper($assoc['department_code'] ?? '');
                    $dept = $departments->get($deptCode);
                    if (! $dept) {
                        $rowErrors[] = "Line {$line}: Unknown department_code '{$deptCode}'.";
                        continue;
                    }

                    $designationTitle = trim($assoc['designation_title'] ?? '');
                    if ($designationTitle === '') {
                        $rowErrors[] = "Line {$line}: Missing designation_title.";
                        continue;
                    }
                    $designation = Designation::query()
                        ->where('department_id', $dept->id)
                        ->whereRaw('LOWER(title) = ?', [mb_strtolower($designationTitle)])
                        ->first();
                    if (! $designation) {
                        $designation = Designation::query()->create([
                            'department_id' => $dept->id,
                            'title' => $designationTitle,
                            'is_active' => true,
                        ]);
                    }

                    $empCode = $assoc['employee_code'] ?? '';
                    if ($empCode === '' || Employee::query()->where('employee_code', $empCode)->exists()) {
                        $rowErrors[] = "Line {$line}: Duplicate or empty employee_code '{$empCode}'.";
                        continue;
                    }

                    $bioPin = ($assoc['biometric_pin'] ?? '') !== '' ? trim($assoc['biometric_pin']) : null;
                    if ($bioPin !== null && Employee::query()->where('biometric_pin', $bioPin)->exists()) {
                        $rowErrors[] = "Line {$line}: Duplicate biometric_pin '{$bioPin}'.";
                        continue;
                    }

                    $emp = $this->create([
                        'employee_code' => $empCode,
                        'biometric_pin' => $bioPin,
                        'full_name' => $assoc['full_name'],
                        'department_id' => $dept->id,
                        'designation_id' => $designation->id,
                        'employment_type' => ($assoc['employment_type'] ?? '') !== '' ? $assoc['employment_type'] : 'permanent',
                        'employment_status' => 'active',
                        'date_of_joining' => $assoc['date_of_joining'],
                        'phone' => ($assoc['phone'] ?? '') !== '' ? $assoc['phone'] : null,
                        'email' => ($assoc['email'] ?? '') !== '' ? $assoc['email'] : null,
                        'residential_address' => ($assoc['residential_address'] ?? '') !== '' ? $assoc['residential_address'] : null,
                        'emergency_contact_name' => ($assoc['emergency_contact_name'] ?? '') !== '' ? $assoc['emergency_contact_name'] : null,
                        'emergency_contact_phone' => ($assoc['emergency_contact_phone'] ?? '') !== '' ? $assoc['emergency_contact_phone'] : null,
                        'passport_number' => ($assoc['passport_number'] ?? '') !== '' ? $assoc['passport_number'] : null,
                        'passport_expiry' => ($assoc['passport_expiry'] ?? '') !== '' ? $assoc['passport_expiry'] : null,
                        'visa_expiry' => ($assoc['visa_expiry'] ?? '') !== '' ? $assoc['visa_expiry'] : null,
                        'emirates_id_number' => ($assoc['emirates_id_number'] ?? '') !== '' ? $assoc['emirates_id_number'] : null,
                        'emirates_id_expiry' => ($assoc['emirates_id_expiry'] ?? '') !== '' ? $assoc['emirates_id_expiry'] : null,
                        'bank_name' => ($assoc['bank_name'] ?? '') !== '' ? $assoc['bank_name'] : null,
                        'iban' => ($assoc['iban'] ?? '') !== '' ? $assoc['iban'] : null,
                    ], $actor);

                    $imported[] = [
                        'id' => $emp->id,
                        'employee_code' => $emp->employee_code,
                        'full_name' => $emp->full_name,
                    ];
                }

                if ($rowErrors !== []) {
                    throw ValidationException::withMessages(['file' => $rowErrors]);
                }

                return [
                    'imported_count' => count($imported),
                    'employees' => $imported,
                ];
            });
        } finally {
            fclose($handle);
        }
    }

    private function assertNoManagerCycle(int $employeeId, int $proposedManagerId): void
    {
        if ($employeeId === $proposedManagerId) {
            throw ValidationException::withMessages([
                'reporting_manager_id' => ['An employee cannot be their own reporting manager.'],
            ]);
        }

        $visited = [$employeeId => true];
        $currentId = $proposedManagerId;

        while ($currentId !== null) {
            if (isset($visited[$currentId])) {
                throw ValidationException::withMessages([
                    'reporting_manager_id' => ['Reporting manager assignment creates a circular hierarchy.'],
                ]);
            }
            $visited[$currentId] = true;
            $currentId = Employee::query()->whereKey($currentId)->value('reporting_manager_id');
            $currentId = $currentId !== null ? (int) $currentId : null;
        }
    }

    private function closePreviousHistory(int $employeeId, string $effectiveTo): void
    {
        EmployeeEmploymentHistory::query()
            ->where('employee_id', $employeeId)
            ->whereNull('effective_to')
            ->update(['effective_to' => $effectiveTo]);
    }
}
