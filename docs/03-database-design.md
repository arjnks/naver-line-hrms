# Database Design Document (ERD & Schema Architecture)

**Target RDBMS:** MariaDB 10.11 LTS / 11.4 LTS (`InnoDB`, `utf8mb4_unicode_ci`)  
**Status:** Phase 0 Baseline Schema  

---

## 1. Schema Conventions & Financial Integrity Rules

1. **Primary Keys:** `BIGINT UNSIGNED AUTO_INCREMENT` (or UUIDv7 string where externally referenced like `document_uuid`).
2. **Monetary Precision:** `DECIMAL(12,2)` for all AED balances/payouts; `DECIMAL(14,4)` for intermediate hourly/daily rates or commission percentages. Never `FLOAT` or `DOUBLE`.
3. **Time & Dates:**
   - System/event timestamps (`created_at`, `updated_at`, `punched_at_utc`, `approved_at`): `TIMESTAMP` or `DATETIME(6)` stored in **UTC**.
   - Business calendar dates (`attendance_date`, `date_of_joining`, `effective_from`, `expiry_date`, `start_date`, `end_date`): `DATE` interpreted in `Asia/Dubai`.
4. **No Hard Deletes on Financial/Historical Records:** Use `ON DELETE RESTRICT` on foreign keys referencing employees, departments, salary components, payroll runs, or loans. Employee termination changes `employment_status` rather than deleting rows.
5. **Immutability Boundaries:**
   - `biometric_raw_punches` is append-only.
   - `leave_balance_transactions` is an append-only ledger.
   - `employee_salary_structures` is effective-dated (new revision closes old row, never edits in place).
   - `payroll_records` & `payroll_record_lines` copy snapshot values at calculation time and lock permanently once `payroll_runs.status = 'finalized'`.
   - `audit_logs` is append-only with no application-level `UPDATE`/`DELETE`.

---

## 2. High-Level Entity Relationship Diagram

```mermaid
erDiagram
    users ||--o| employees : "authenticates"
    roles ||--o{ users : "assigned_to"
    departments ||--o{ employees : "contains"
    designations ||--o{ employees : "holds"
    employees ||--o{ employees : "reporting_manager"
    employees ||--o{ employee_documents : "owns"
    employees ||--o{ employee_employment_history : "tracks"

    biometric_devices ||--o{ biometric_raw_punches : "captures"
    employees ||--o{ attendance_daily_records : "logs"
    attendance_daily_records ||--o{ attendance_corrections : "amended_by"

    leave_types ||--o{ leave_applications : "categorizes"
    employees ||--o{ leave_applications : "submits"
    employees ||--o{ leave_balance_transactions : "accrues_spends"

    employees ||--o{ employee_salary_structures : "has_history"
    employee_salary_structures ||--o{ employee_salary_items : "composed_of"
    salary_components ||--o{ employee_salary_items : "defines"

    payroll_runs ||--o{ payroll_records : "contains"
    employees ||--o{ payroll_records : "paid_in"
    payroll_records ||--o{ payroll_record_lines : "itemizes"

    employees ||--o{ loans_and_advances : "borrows"
    loans_and_advances ||--o{ loan_repayment_schedules : "repays_via"

    employees ||--o{ sales_incentive_records : "earns"
    sales_incentive_rules ||--o{ sales_incentive_records : "calculates"

    employees ||--o{ resignations : "initiates"
    resignations ||--o| final_settlements : "settles"
    final_settlements ||--o{ asset_clearances : "verifies"
```

---

## 3. Detailed Table Specifications

### 3.1 Identity, RBAC, Configuration & Audit

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `roles` | `id`, `name` (unique: `admin`, `hr_manager`, `accountant`, `department_manager`, `general_manager`, `employee`), `label`, `description` | `UNIQUE(name)` |
| `permissions` | `id`, `code` (unique, e.g. `payroll.approve`), `module`, `description` | `UNIQUE(code)` |
| `role_permissions` | `role_id` (FK), `permission_id` (FK) | `PRIMARY(role_id, permission_id)` |
| `users` | `id`, `employee_id` (nullable FK -> `employees.id`), `username` (unique), `email` (unique), `password_hash`, `role_id` (FK), `is_active`, `last_login_at`, `created_at`, `updated_at` | `UNIQUE(username)`, `UNIQUE(email)`, `UNIQUE(employee_id)` |
| `system_settings` | `id`, `group_key` (`payroll`, `attendance`, `leave`, `company`), `setting_key`, `value_json` (`JSON`), `updated_by` (FK), `updated_at` | `UNIQUE(group_key, setting_key)` |
| `audit_logs` | `id`, `actor_user_id` (nullable FK), `event_type`, `auditable_type`, `auditable_id`, `old_values` (`JSON` nullable), `new_values` (`JSON` nullable), `ip_address`, `user_agent`, `created_at` (UTC) | `INDEX(auditable_type, auditable_id)`, `INDEX(actor_user_id, created_at)`, `INDEX(event_type, created_at)` |

### 3.2 Organization & Employee Master

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `departments` | `id`, `code` (unique), `name` (unique), `legacy_category` (nullable), `manager_employee_id` (nullable FK), `is_active`, `created_at`, `updated_at` | `UNIQUE(code)`, `UNIQUE(name)` |
| `designations` | `id`, `department_id` (nullable FK), `title`, `is_active`, `created_at`, `updated_at` | `UNIQUE(department_id, title)` |
| `employees` | `id`, `employee_code` (unique), `biometric_pin` (nullable unique), `full_name`, `department_id` (FK), `designation_id` (FK), `reporting_manager_id` (nullable self-FK), `employment_type` (`permanent`, configurable), `employment_status` (`active`, `resigned`, `terminated`), `date_of_joining` (`DATE`), `last_working_day` (`DATE` nullable), `passport_number`, `passport_expiry` (`DATE` nullable), `visa_type`, `visa_expiry` (`DATE` nullable), `emirates_id_number`, `emirates_id_expiry` (`DATE` nullable), `phone`, `email`, `residential_address`, `bank_name`, `iban`, `created_at`, `updated_at` | `UNIQUE(employee_code)`, `UNIQUE(biometric_pin)`, `INDEX(department_id, employment_status)`, `INDEX(reporting_manager_id)`, `INDEX(passport_expiry)`, `INDEX(visa_expiry)`, `INDEX(emirates_id_expiry)` |
| `employee_employment_history` | `id`, `employee_id` (FK), `change_type` (`department`, `designation`, `manager`, `status`, `employment_type`), `department_id`, `designation_id`, `reporting_manager_id`, `employment_status`, `effective_from` (`DATE`), `effective_to` (`DATE` nullable), `notes`, `changed_by` (FK), `created_at` | `INDEX(employee_id, effective_from)` |
| `employee_documents` | `id`, `document_uuid` (CHAR 36 unique), `employee_id` (FK), `category` (`passport`, `emirates_id`, `visa`, `contract`, `certificate`, `other`), `title`, `storage_disk`, `storage_key`, `original_filename`, `mime_type`, `file_size_bytes`, `expiry_date` (`DATE` nullable), `version` (INT), `replaces_document_id` (nullable self-FK), `is_current` (BOOLEAN), `uploaded_by` (FK), `created_at` | `UNIQUE(document_uuid)`, `INDEX(employee_id, category, is_current)`, `INDEX(expiry_date)` |

### 3.3 Biometric Integration & Attendance

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `biometric_devices` | `id`, `device_sn` (unique), `device_name` (e.g. BioPro SA40), `location`, `last_heartbeat_at`, `is_active`, `created_at`, `updated_at` | `UNIQUE(device_sn)` |
| `biometric_sync_logs` | `id`, `sync_batch_uuid`, `source` (`biotime_agent`, `csv_import`), `started_at`, `completed_at`, `records_received`, `records_inserted`, `records_duplicate`, `status` (`success`, `partial`, `failed`), `error_message` (TEXT nullable) | `INDEX(status, started_at)` |
| `biometric_raw_punches` | `id`, `sync_log_id` (FK), `device_sn`, `external_punch_id` (nullable), `biometric_pin`, `employee_id` (nullable FK if unmapped), `punched_at_utc` (`DATETIME`), `punch_state` (`check_in`, `check_out`, `unknown`), `raw_payload` (`JSON`), `processing_status` (`pending`, `processed`, `ignored_duplicate`, `unmapped_employee`, `error`), `created_at` | `UNIQUE(device_sn, biometric_pin, punched_at_utc)` or `UNIQUE(device_sn, external_punch_id)` *(confirm idempotency key in BioTime audit)*, `INDEX(processing_status, punched_at_utc)` |
| `shift_schedules` | `id`, `name`, `department_id` (nullable FK), `start_time` (`TIME`), `end_time` (`TIME`), `is_overnight` (BOOLEAN), `grace_late_minutes` (SMALLINT), `grace_early_minutes` (SMALLINT), `weekly_off_days` (`JSON`), `is_active` | `INDEX(department_id, is_active)` |
| `attendance_daily_records` | `id`, `employee_id` (FK), `attendance_date` (`DATE` in Dubai), `shift_schedule_id` (nullable FK), `check_in_utc` (`DATETIME` nullable), `check_out_utc` (`DATETIME` nullable), `worked_minutes` (INT), `late_minutes` (INT), `early_departure_minutes` (INT), `overtime_minutes` (INT), `status` (`present`, `absent`, `late`, `half_day`, `on_leave`, `holiday`, `weekly_off` + configurable), `source` (`biometric`, `manual`, `leave`, `system`), `is_locked` (BOOLEAN), `locked_by_payroll_run_id` (nullable FK), `created_at`, `updated_at` | `UNIQUE(employee_id, attendance_date)`, `INDEX(attendance_date, status)` |
| `attendance_corrections` | `id`, `attendance_daily_record_id` (FK), `original_snapshot` (`JSON`), `proposed_snapshot` (`JSON`), `reason` (TEXT), `status` (`pending`, `approved`, `rejected`), `requested_by` (FK), `reviewed_by` (nullable FK), `review_notes` (nullable), `reviewed_at` (nullable), `created_at` | `INDEX(attendance_daily_record_id, status)`, `INDEX(status, created_at)` |
| `overtime_records` | `id`, `employee_id` (FK), `attendance_daily_record_id` (nullable FK), `work_date` (`DATE`), `raw_overtime_minutes` (INT), `approved_overtime_minutes` (INT), `rate_multiplier` (`DECIMAL(5,2)`), `source` (`attendance`, `manual_adjustment`), `status` (`pending`, `approved`, `rejected`), `approved_by` (nullable FK), `notes`, `created_at`, `updated_at` | `INDEX(employee_id, work_date, status)` |

### 3.4 Leave Management

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `leave_types` | `id`, `code` (unique), `name`, `is_paid` (BOOLEAN), `requires_attachment` (BOOLEAN), `is_active`, `created_at`, `updated_at` | `UNIQUE(code)` |
| `leave_policies` | `id`, `leave_type_id` (FK), `employment_type`, `annual_entitlement_days` (`DECIMAL(6,2)`), `accrual_method` (`upfront`, `monthly`, `custom`), `max_carry_forward_days` (`DECIMAL(6,2)`), `allow_encashment` (BOOLEAN), `rules_json` (`JSON`), `is_active` | `INDEX(leave_type_id, is_active)` |
| `leave_applications` | `id`, `employee_id` (FK), `leave_type_id` (FK), `start_date` (`DATE`), `end_date` (`DATE`), `total_days` (`DECIMAL(5,2)`), `reason` (TEXT), `attachment_document_id` (nullable FK), `status` (`pending`, `approved`, `rejected`, `cancelled`), `approved_by` (nullable FK), `rejection_reason` (nullable), `approved_at` (nullable), `cancelled_at` (nullable), `created_at`, `updated_at` | `INDEX(employee_id, status, start_date)`, `INDEX(status, start_date)` |
| `leave_balance_transactions` | `id`, `employee_id` (FK), `leave_type_id` (FK), `leave_year` (SMALLINT), `transaction_type` (`opening`, `accrual`, `consumption`, `cancellation_reversal`, `carry_forward`, `encashment`, `manual_adjustment`), `delta_days` (`DECIMAL(6,2)`), `reference_type` (nullable), `reference_id` (nullable), `notes`, `created_by` (nullable FK), `created_at` | `INDEX(employee_id, leave_type_id, leave_year)` |

### 3.5 Salary Structures & Payroll (Immutable Snapshot Core)

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `salary_components` | `id`, `code` (unique, e.g. `BASIC`, `ACCOM`, `TRANS`), `name`, `component_type` (`earning`, `deduction`), `is_basic` (BOOLEAN), `is_fixed` (BOOLEAN), `is_active` | `UNIQUE(code)` |
| `employee_salary_structures` | `id`, `employee_id` (FK), `effective_from` (`DATE`), `effective_to` (`DATE` nullable), `basic_salary` (`DECIMAL(12,2)`), `gross_salary` (`DECIMAL(12,2)`), `revision_reason` (nullable), `status` (`draft`, `pending_approval`, `active`, `superseded`), `prepared_by` (FK), `approved_by` (nullable FK), `approved_at` (nullable), `created_at` | `INDEX(employee_id, effective_from, status)` |
| `employee_salary_items` | `id`, `salary_structure_id` (FK), `salary_component_id` (FK), `amount` (`DECIMAL(12,2)`) | `UNIQUE(salary_structure_id, salary_component_id)` |
| `payroll_runs` | `id`, `period_year` (SMALLINT), `period_month` (TINYINT), `cutoff_date` (`DATE`), `run_type` (`regular`, `adjustment`), `parent_payroll_run_id` (nullable self-FK), `status` (`draft`, `calculated`, `reviewed`, `approved`, `finalized`), `total_gross` (`DECIMAL(14,2)`), `total_earnings` (`DECIMAL(14,2)`), `total_deductions` (`DECIMAL(14,2)`), `total_net` (`DECIMAL(14,2)`), `prepared_by` (FK), `finalized_at` (nullable), `created_at`, `updated_at` | `INDEX(period_year, period_month, status)` *(Unique active regular run per year/month enforced via unique partial/status guard)* |
| `payroll_records` | `id`, `payroll_run_id` (FK), `employee_id` (FK), `salary_structure_id` (FK), **Snapshot fields:** `employee_code_snap`, `employee_name_snap`, `department_name_snap`, `designation_name_snap`, `bank_name_snap`, `iban_snap`, `paid_days` (`DECIMAL(5,2)`), `unpaid_leave_days` (`DECIMAL(5,2)`), `absent_days` (`DECIMAL(5,2)`), `overtime_minutes` (INT), `basic_salary` (`DECIMAL(12,2)`), `total_allowances` (`DECIMAL(12,2)`), `gross_salary` (`DECIMAL(12,2)`), `overtime_amount` (`DECIMAL(12,2)`), `bonus_amount` (`DECIMAL(12,2)`), `incentive_amount` (`DECIMAL(12,2)`), `other_earnings` (`DECIMAL(12,2)`), `total_earnings` (`DECIMAL(12,2)`), `total_deductions` (`DECIMAL(12,2)`), `net_salary` (`DECIMAL(12,2)`), `payslip_pdf_key` (nullable), `created_at` | `UNIQUE(payroll_run_id, employee_id)`, `INDEX(employee_id, created_at)` |
| `payroll_record_lines` | `id`, `payroll_record_id` (FK), `line_type` (`earning`, `deduction`), `code`, `label`, `amount` (`DECIMAL(12,2)`), `source_type` (nullable, e.g. `loan_instalment`, `sales_incentive`, `overtime`, `bonus`), `source_id` (nullable), `notes` | `INDEX(payroll_record_id, line_type)` |
| `payroll_approvals` | `id`, `payroll_run_id` (FK), `stage` (`prepared`, `reviewed`, `approved`, `finalized`, `rejected`), `acted_by` (FK), `comments` (TEXT nullable), `acted_at` (UTC) | `INDEX(payroll_run_id, acted_at)` |
| `bonuses` | `id`, `employee_id` (FK), `period_year` (SMALLINT), `period_month` (TINYINT), `title`, `amount` (`DECIMAL(12,2)`), `status` (`pending`, `approved`, `paid`, `cancelled`), `approved_by` (nullable FK), `payroll_record_id` (nullable FK), `created_at` | `INDEX(period_year, period_month, status)` |

### 3.6 Freight Sales Incentives

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `sales_incentive_rules` | `id`, `name`, `designation_id` (nullable FK), `employee_id` (nullable FK), `calculation_basis` (`invoiced_revenue`, `collected_revenue`, `milestone`, `custom`), `config_json` (`JSON`: thresholds, tiers, percentages), `effective_from` (`DATE`), `effective_to` (`DATE` nullable), `is_active` | `INDEX(employee_id, is_active)`, `INDEX(designation_id, is_active)` |
| `sales_targets` | `id`, `employee_id` (FK), `period_year` (SMALLINT), `period_month` (TINYINT), `target_amount` (`DECIMAL(14,2)`), `invoiced_amount` (`DECIMAL(14,2)`), `collected_amount` (`DECIMAL(14,2)`), `created_by` (FK), `updated_at` | `UNIQUE(employee_id, period_year, period_month)` |
| `sales_incentive_records` | `id`, `employee_id` (FK), `rule_id` (FK), `period_year` (SMALLINT), `period_month` (TINYINT), `eligible_amount` (`DECIMAL(14,2)`), `calculated_incentive` (`DECIMAL(12,2)`), `approved_incentive` (`DECIMAL(12,2)` nullable), `status` (`draft`, `recommended`, `verified`, `approved`, `paid`, `rejected`), `recommended_by`, `verified_by`, `approved_by`, `payroll_record_id` (nullable FK), `created_at` | `INDEX(period_year, period_month, status)` |

### 3.7 Loans, Advances & Final Settlement

| Table | Key Columns & Types | Indexes & Constraints |
|---|---|---|
| `loans_and_advances` | `id`, `employee_id` (FK), `request_type` (`loan`, `salary_advance`), `requested_amount` (`DECIMAL(12,2)`), `approved_amount` (`DECIMAL(12,2)` nullable), `repayment_months` (SMALLINT), `instalment_amount` (`DECIMAL(12,2)` nullable), `outstanding_balance` (`DECIMAL(12,2)`), `reason` (TEXT), `status` (`pending`, `recommended`, `approved`, `disbursed`, `repaying`, `settled`, `rejected`), `recommended_by`, `approved_by`, `disbursed_at` (nullable), `created_at` | `INDEX(employee_id, status)` |
| `loan_repayment_schedules` | `id`, `loan_id` (FK), `instalment_number` (SMALLINT), `due_year` (SMALLINT), `due_month` (TINYINT), `scheduled_amount` (`DECIMAL(12,2)`), `paid_amount` (`DECIMAL(12,2)`), `status` (`pending`, `deducted`, `settled_on_exit`, `waived`), `payroll_record_id` (nullable FK), `final_settlement_id` (nullable FK), `paid_at` (nullable) | `INDEX(due_year, due_month, status)`, `UNIQUE(loan_id, instalment_number)` |
| `resignations` | `id`, `employee_id` (FK), `exit_type` (`resignation`, `termination`), `submitted_date` (`DATE`), `notice_period_days` (SMALLINT), `last_working_day` (`DATE`), `reason` (TEXT), `status` (`submitted`, `approved`, `withdrawn`, `completed`), `approved_by` (nullable FK), `created_at` | `INDEX(employee_id, status)` |
| `asset_clearances` | `id`, `resignation_id` (FK), `asset_name`, `asset_tag` (nullable), `department_id` (nullable FK), `status` (`pending`, `cleared`, `deduction_required`), `deduction_amount` (`DECIMAL(12,2)` default 0), `cleared_by` (nullable FK), `cleared_at` (nullable), `notes` | `INDEX(resignation_id, status)` |
| `final_settlements` | `id`, `resignation_id` (unique FK), `employee_id` (FK), `basic_salary_snap` (`DECIMAL(12,2)`), `service_years` (`DECIMAL(6,3)`), `pending_salary_amount` (`DECIMAL(12,2)`), `leave_encashment_days` (`DECIMAL(6,2)`), `leave_encashment_amount` (`DECIMAL(12,2)`), `gratuity_amount` (`DECIMAL(12,2)`), `loan_deduction_amount` (`DECIMAL(12,2)`), `other_adjustments` (`DECIMAL(12,2)`), `net_settlement_amount` (`DECIMAL(12,2)`), `calculation_breakdown_json` (`JSON`), `status` (`draft`, `verified`, `approved`, `paid`), `prepared_by` (FK), `verified_by` (nullable FK), `approved_by` (nullable FK), `settlement_pdf_key` (nullable), `approved_at` (nullable), `created_at` | `UNIQUE(resignation_id)`, `INDEX(employee_id, status)` |
| `final_settlement_lines` | `id`, `final_settlement_id` (FK), `line_type` (`earning`, `deduction`), `label`, `amount` (`DECIMAL(12,2)`), `notes` | `INDEX(final_settlement_id)` |
