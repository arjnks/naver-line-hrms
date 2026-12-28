<?php

namespace App\Domains\Employees\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeSalaryItem;
use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalaryStructureService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array<int, array{salary_component_id: int, amount: string|int|float}>  $items
     */
    public function assignStructure(
        Employee $employee,
        string $effectiveFrom,
        array $items,
        ?string $revisionReason,
        User $actor,
    ): EmployeeSalaryStructure {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => ['At least one salary component is required.']]);
        }

        $components = SalaryComponent::query()
            ->whereIn('id', collect($items)->pluck('salary_component_id'))
            ->get()
            ->keyBy('id');

        $basicSalary = '0.00';
        $grossSalary = '0.00';

        foreach ($items as $entry) {
            $component = $components->get($entry['salary_component_id']);
            if (! $component || ! $component->is_active) {
                throw ValidationException::withMessages([
                    'items' => ['Invalid or inactive salary component referenced.'],
                ]);
            }

            $amount = number_format((float) $entry['amount'], 2, '.', '');
            if (bccomp($amount, '0.00', 2) < 0) {
                throw ValidationException::withMessages([
                    'items' => ['Salary component amounts cannot be negative.'],
                ]);
            }

            if ($component->component_type === 'earning') {
                $grossSalary = bcadd($grossSalary, $amount, 2);
                if ($component->is_basic) {
                    $basicSalary = bcadd($basicSalary, $amount, 2);
                }
            }
        }

        if (bccomp($basicSalary, '0.00', 2) <= 0) {
            $currency = config('hrms.currency', 'AED');
            throw ValidationException::withMessages([
                'items' => ["Basic salary must be greater than 0.00 {$currency}."],
            ]);
        }

        return DB::transaction(function () use ($employee, $effectiveFrom, $items, $revisionReason, $actor, $basicSalary, $grossSalary) {
            $previous = EmployeeSalaryStructure::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $oldSummary = $previous ? [
                'structure_id' => $previous->id,
                'basic_salary' => $previous->basic_salary,
                'gross_salary' => $previous->gross_salary,
            ] : null;

            if ($previous) {
                $effectiveFromDate = CarbonImmutable::parse($effectiveFrom);
                $prevEnd = $effectiveFromDate->subDay();
                if ($prevEnd->lt($previous->effective_from)) {
                    $prevEnd = $previous->effective_from;
                }

                $previous->update([
                    'effective_to' => $prevEnd->toDateString(),
                    'status' => 'superseded',
                ]);
            }

            $structure = EmployeeSalaryStructure::query()->create([
                'employee_id' => $employee->id,
                'effective_from' => $effectiveFrom,
                'basic_salary' => $basicSalary,
                'gross_salary' => $grossSalary,
                'revision_reason' => $revisionReason,
                'status' => 'active',
                'prepared_by' => $actor->id,
                'approved_by' => $actor->id,
                'approved_at' => now('UTC'),
            ]);

            foreach ($items as $entry) {
                EmployeeSalaryItem::query()->create([
                    'salary_structure_id' => $structure->id,
                    'salary_component_id' => $entry['salary_component_id'],
                    'amount' => number_format((float) $entry['amount'], 2, '.', ''),
                ]);
            }

            $this->auditLogger->record(
                eventType: $previous ? 'salary_structure.revised' : 'salary_structure.assigned',
                auditable: $structure,
                oldValues: $oldSummary,
                newValues: [
                    'employee_id' => $employee->id,
                    'effective_from' => $effectiveFrom,
                    'basic_salary' => $basicSalary,
                    'gross_salary' => $grossSalary,
                    'reason' => $revisionReason,
                ],
                actorUserId: $actor->id,
            );

            return $structure->load(['items.component', 'preparedBy:id,username,name']);
        });
    }
}
