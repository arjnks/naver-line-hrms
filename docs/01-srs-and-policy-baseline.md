# Software Requirements Specification (SRS) & Policy Baseline

**Project:** HR & Payroll Management System (Dubai Freight & Logistics)  
**Document Status:** Phase 0 Draft (Pending Client Policy Sign-Off)  
**Business Timezone:** `Asia/Dubai` (UTC+4)  
**Base Currency:** AED (configurable)  
**Initial Language:** English  

---

## 1. Purpose & Scope Boundaries

### 1.1 Confirmed Project Baseline
- **Company Context:** Freight and logistics company operating in Dubai, UAE (50-100 employees initially; architecture must scale beyond 100 without redesign).
- **Access Model:** Internet-accessible web application (desktop, tablet, mobile responsive).
- **Development Model:** Solo developer based in India; maintainable modular codebase for future developers.
- **Payroll Cycle:** Monthly payroll **without WPS** (non-WPS bank salary transfer file required; format pending client confirmation).
- **Biometric Context:** ZKTeco BioPro SA40 terminal(s) connected to on-premises ZKTeco BioTime 9.5 in Dubai.
- **Delivery Strategy:** MVP-first phased delivery (Phases 1-5 for MVP; Phases 6-8 for extended modules and final reporting).

### 1.2 Excluded / Optional Scope (Not in MVP)
The following items remain excluded from MVP and require explicit commercial scope confirmation before scheduling:
- Recruitment and applicant tracking.
- Performance appraisal / employee review workflows.
- Automated push/email alerts for document expiry (Note: **Passport Expiry Report** and **Visa Expiry Report** ARE required in MVP/Reporting; automated alert workflows are optional).

---

## 2. User Roles, Confidentiality & Approval Hierarchy

### 2.1 Primary Roles
1. **Admin**: Full system, configuration, user/role, and audit access.
2. **HR Manager**: Employee lifecycle, documents, attendance, leave, and exit preparation.
3. **Accountant**: Compensation, payroll calculation/processing, loans/advances, sales incentive verification, financial reports.
4. **Department Manager**: Team attendance visibility, leave approvals, team loan recommendations (and sales incentive recommendations for Sales Manager).
5. **General Manager**: Executive dashboard, final financial/payroll/settlement/loan/incentive approvals.
6. **Employee**: Self-service profile view, own attendance, leave requests/balances, own payslips, own loan/exit status.

### 2.2 Proposed Default Approval & Confidentiality Matrix (Pending Client Approval)
> **Status:** Proposed default. Not confirmed company policy. Must be signed off by client before locking workflow transitions.

| Domain / Action | Visibility (Read) | Initiator / Preparer | Verifier / Recommender | Final Approver / Executor |
|---|---|---|---|---|
| Initial Salary Entry | Accountant, GM, Admin *(HR excluded by default)* | Accountant *(conditional: onboarding-only write flag for HR if client requires)* | - | Accountant |
| Ongoing Salary & Payslips | Accountant, GM, Admin, Employee *(own only)* | - | - | - |
| Salary Revisions | Accountant, GM, Admin | Accountant | - | General Manager |
| Employee Documents | Admin, HR Manager, GM, Employee *(own)* *(Dept Mgr/Accountant scoped TBD)* | HR Manager / Admin | - | HR Manager / Admin |
| Attendance Corrections | Admin, HR, Dept Mgr *(team)*, Employee *(own)* | HR Manager / Dept Manager *(Employee request TBD)* | - | HR Manager |
| Leave Applications | Admin, HR, Dept Mgr *(team)*, GM, Employee *(own)* | Employee / HR Manager | - | Dept Manager *(GM for managers)* |
| Loans & Salary Advances | Admin, Accountant, GM, HR *(view)*, Dept Mgr *(team)*, Employee *(own)* | Employee / HR | Department Manager *(recommends)* | General Manager *(approves)* -> Accountant *(processes)* |
| Sales Incentives | Admin, Accountant, GM, Sales Mgr *(Sales)*, Employee *(own)* | Sales Manager *(recommends)* | Accountant *(verifies)* | General Manager *(approves)* |
| Monthly Payroll Run | Admin, Accountant, GM | Accountant *(prepares & calculates)* | Accountant / GM *(reviews)* | General Manager *(approves)* -> Accountant *(finalizes & generates bank file)* |
| Resignation & Final Settlement | Admin, HR, Accountant, GM, Employee *(own finalized)* | HR Manager *(exit & leave input)* | Accountant *(financials, loans, EOS)* | General Manager *(approves)* |

### 2.3 Backend Authorization Mandate
- All authorization is enforced in backend API policies and database query scopes.
- Salary fields must never be included in non-privileged employee list/dashboard responses.
- Any attempt to access another employee's payslip, salary, loan, or private document must return `HTTP 403 Forbidden` and write a security audit event if appropriate.

---

## 3. Organization Structure Baseline

### 3.1 Proposed Department Consolidation (Pending Client Confirmation)
Departments and designations must be configurable database entities, seeded initially with the consolidated structure:

| Target Department | Legacy Category Mapping | Initial Designations (Configurable) |
|---|---|---|
| Management | Management | CEO, General Manager |
| Customer Service and Operations | Operations, Coordination | Operation Manager, Sales Coordinator, Sr. Sales Coordinator, Operations Executive, Sr. Operations Executive |
| Documentation | - | Documentation Executive |
| Customs | - | Customs Clearance Executive |
| Sales | Sales | Sales Executive, Sales Executive Supervisor, Sales Manager, Sr. Sales Manager |
| Accounts | Accounts | Accountant, Accounts Assistant |
| Warehouse | Warehouse staff | Warehouse Supervisor, Warehouse Staff |
| Transport | Messenger *(subject to role clarification)* | Drivers, Messenger *(if placed under Transport)* |

---

## 4. Functional Requirements by Module

### Module 1: Employee Management (MVP - Phase 2)
- **FR-1.1 Employee Profile**: Maintain `employee_code` (unique), full name, department, designation, date of joining, employment type (Permanent + configurable), passport (number, expiry), visa (type, expiry), Emirates ID (number, expiry), contact details (phone, email, residential address), bank details (bank name, IBAN), reporting manager, employment status (`active`, `resigned`, `terminated`).
- **FR-1.2 Compensation Separation**: Salary details (Basic + Allowances) stored in separate compensation tables with strict RBAC isolation from HR/Dept Manager views by default.
- **FR-1.3 Document Vault**: Upload, categorize (`passport`, `emirates_id`, `visa`, `contract`, `certificate`, `other`), store expiry dates, support versioned replacement and history, and restrict access via short-lived signed URLs after backend permission check.
- **FR-1.4 Search, Filter & History**: Search/filter by name, employee ID, department, designation, active/inactive/resigned/terminated status. Track historical changes to department, designation, reporting manager, and status.
- **FR-1.5 Retention**: Resigned/terminated employee records must never be permanently deleted; historical attendance, leave, and payroll remain queryable.

### Module 2: Attendance Management (MVP - Phase 3)
- **FR-2.1 Daily Attendance Tracking**: Capture check-in, check-out, total working hours, late arrival duration, early departure duration, overtime duration, attendance status, and source (`biometric`, `manual`, `leave`, `holiday`, `weekly_off`).
- **FR-2.2 Configurable Policies & Statuses**: Support Present, Absent, Late, Half-day, On Leave, Holiday, Weekly Off, plus custom configurable statuses, department/shift working hours, weekly off days, grace/late thresholds, and missing-punch handling rules.
- **FR-2.3 Manual Corrections**: Authorized users submit corrections storing immutable original payload, proposed values, reason, submitter, and timestamp. Requires approval (HR Manager by proposed default). Approved records are locked against further direct edits; subsequent changes require a new audited correction cycle.
- **FR-2.4 Biometric Integration (Gated on Live Inspection)**:
  - Flow: `BioPro SA40 -> BioTime 9.5 -> Dubai Outbound HTTPS Agent -> HRMS API -> Processing Engine`.
  - Never store fingerprint templates or biometric credentials.
  - Separate raw punch log (`biometric_raw_punches`) from processed daily records (`attendance_daily_records`).
  - Enforce idempotency (prevent duplicate punch ingestion), maintain sync logs, map device/BioTime PINs to HRMS employees, handle duplicate/missing punches, and support failed sync retry.
  - Fallback: Configurable CSV/Excel punch import if BioTime API/DB access is unavailable.

### Module 3: Leave Management (MVP - Phase 4)
- **FR-3.1 Leave Categories**: Annual, Sick, Emergency, Unpaid, Maternity, Other statutory leave, plus configurable custom types.
- **FR-3.2 Leave Workflow**: Employee selects leave type, start/end dates; system calculates duration (accounting for weekly offs/holidays per policy). Supports manager approval, rejection with mandatory reason, permitted cancellation, department-level leave calendar for managers, and monthly leave reports.
- **FR-3.3 Ledger-Based Balance Engine**: Track entitlement, accrual, consumed, adjustments, carry-forward, and remaining balance via an append-only transaction ledger. Track unpaid leave days separately for payroll deduction. All accrual/carry-forward/encashment rules must be policy-driven (no hardcoded statutory assumptions).

### Module 4: Payroll Management (MVP - Phase 5)
- **FR-4.1 Configurable Salary Structures**: Per-employee effective-dated structures combining Basic Salary and configurable Allowances (`Accommodation`, `Transport`, `Other`, etc.).
- **FR-4.2 Salary Revisions**: Track increments and changes to basic/allowances with effective dates, approval workflow, and preserved historical structures. Updating current salary must never alter past payroll snapshots.
- **FR-4.3 Monthly Calculation Engine**:
  - `Gross Salary = Basic Salary + Configured Allowances`
  - `Total Earnings = Gross Salary + Overtime + Bonuses + Incentives + Other Earnings`
  - `Net Salary = Total Earnings - Deductions` (unpaid leave, permitted absences, loan/advance instalments, other deductions)
  - All calculation bases (calendar days vs fixed days, overtime multipliers, proration, deduction rules) must be configurable via policy settings.
- **FR-4.4 Overtime**: Derived from approved attendance records using configurable rate rules; supports authorized manual adjustments with approval and audit history.
- **FR-4.5 Payroll Approval & Immutability**: Lifecycle `Draft -> Calculated -> Reviewed -> Approved -> Finalized`. Once finalized, payroll records are locked. Post-finalization corrections require controlled reversal/adjustment records with full audit history.
- **FR-4.6 Payslips & Bank File**:
  - Generate individual branded PDF payslips (accessible only to own employee + authorized finance/GM/Admin).
  - Generate non-WPS bank salary transfer file (exact bank format pending client confirmation).

### Module 5: Freight Operations Staff Management (Phase 6)
- **FR-5.1 Department Reporting & Costing**: Department-wise employee rosters, reporting manager hierarchies, department-wise monthly salary cost allocation and payroll reports.
- **FR-5.2 Warehouse Shift Attendance**: Support shift-based schedules and overtime/late rules specific to Warehouse (and Transport/Operations if required).
- **FR-5.3 Configurable Sales Incentives**: Rule engine supporting target-based thresholds, invoiced vs collected revenue basis, partial payment rules, collection milestones, and employee/role-specific commission tiers. Requires recommendation -> verification -> approval workflow prior to payroll inclusion.

### Module 6: Employee Loans & Salary Advances (Phase 7)
- **FR-6.1 Request & Approval**: Employee request for Loan or Salary Advance with requested amount, reason, and proposed repayment period; follows approval workflow (Dept Mgr recommends -> GM approves -> Accountant processes).
- **FR-6.2 Repayment Schedule & Payroll Integration**: Generate monthly instalment schedule upon approval/disbursement. Automatically include due instalments in monthly payroll only from approved active loans. Maintain outstanding balance and repayment history.
- **FR-6.3 Exit Clearance**: Surface outstanding loan and advance balances automatically in Final Settlement calculations.

### Module 7: Resignation & Final Settlement (Phase 7)
- **FR-7.1 Resignation Workflow**: Employee submits resignation (or HR records termination), approval tracking, notice period calculation, and confirmed Last Working Day (LWD).
- **FR-7.2 Asset Clearance**: Checklist of company assets (laptop, SIM, access cards, vehicle/warehouse gear, etc.) cleared by responsible department/manager before final settlement approval.
- **FR-7.3 Final Settlement Calculation**: Configurable computation covering pending/unpaid salary, unused leave balance settlement, configurable End-of-Service (EOS) gratuity, deduction of outstanding loans/advances, and approved manual adjustments. Requires multi-stage review and GM approval before completion and PDF report generation.

### Module 8: Dashboard & Reporting (MVP Core + Phase 8 Full Suite)
- **FR-8.1 Permission-Scoped Dashboard**: Active employees, present/absent/late today, pending leave requests, leave balances, and monthly salary expenses (financial KPIs hidden and stripped from API for unauthorized roles).
- **FR-8.2 Required Reports (14)**:
  1. Employee master list
  2. Department-wise employee list
  3. Monthly attendance report
  4. Monthly leave report
  5. Monthly payroll summary
  6. Individual employee payslip
  7. Overtime report
  8. Loan and advance report
  9. Salary increment report
  10. Visa expiry report
  11. Passport expiry report
  12. End-of-service report
  13. Department-wise salary cost report
  14. Annual payroll summary
- **FR-8.3 Exports**: Date range, department, and employee filters; PDF (with official company branding) and Excel (`.xlsx`) exports enforcing identical backend permissions.

---

## 5. Non-Functional Requirements

1. **Timezone & Localization**: Store timestamps in UTC; store calendar/business dates explicitly; execute all attendance cutoffs, leave dates, and payroll period boundaries in `Asia/Dubai`.
2. **Financial Precision**: Store all monetary amounts as `DECIMAL(12,2)` (or higher precision `DECIMAL(14,4)` for intermediate rates) - never floating-point arithmetic.
3. **Auditability**: Append-only audit logs capturing actor, action, entity type/ID, timestamp (UTC + Dubai display), IP/user-agent, and before/after JSON diffs for employee edits, salary changes, attendance corrections, leave approvals, payroll transitions, loan approvals, final settlements, role changes, and sensitive document views/downloads.
4. **Security**: HTTPS everywhere, Argon2id/Bcrypt password hashing, strict CORS, rate limiting, CSRF/token security, MIME/size-validated file uploads, encrypted database and document backups, least-privilege IAM, and UAE PDPL governance.
5. **Reliability & Backups**: Transaction-safe financial mutations (`DB::transaction` + pessimistic locking where needed), automated daily encrypted backups of MariaDB and private object storage, offsite replication, failure alerting, and documented/tested restore procedures.
6. **Maintainability**: Service-layer architecture, FormRequests, Policies, database migrations, automated PHPUnit/Pest feature tests (especially RBAC 403 assertions and payroll calculation test cases), and OpenAPI documentation.
