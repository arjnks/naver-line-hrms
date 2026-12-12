# Phased Implementation Roadmap, Testing Strategy & Pending Client Confirmation Register

---

## 1. Phased Delivery Roadmap (Solo Developer, MVP-First)

### Phase 0: Discovery, Design & Sign-Off (1-2 Weeks) - *Current Phase*
- **Deliverables:** SRS, System Architecture, Database ERD, BioTime 9.5 Inspection Report, Official Logo Intake & Design System, Commercial SOW & Milestone Sign-off.
- **Exit Gate:** Client signs off on RBAC matrix, department mapping, payroll/leave formulas, hosting ownership, and MVP scope boundary.

### Phase 1: Core Foundation & RBAC (2 Weeks) - *MVP*
- **Scope:** Git repositories (`hrms-api`, `hrms-web`), CI/CD & staging setup, Laravel + MariaDB + Redis + React/TS/Tailwind scaffold, Sanctum auth, 6-role RBAC & Laravel Policies, append-only Audit Log service, branded login & navigation shell.
- **Exit Gate:** Automated RBAC feature tests passing across all 6 roles.

### Phase 2: Employee & Document Management (2-3 Weeks) - *MVP*
- **Scope:** Configurable departments/designations, employee CRUD & employment history, reporting hierarchy, private S3/UAE object storage with signed URLs, versioned document vault, passport/visa/Emirates ID expiry reports, initial Excel employee import script.
- **Exit Gate:** HR can manage employees and private documents; unauthorized roles receive `403` on document endpoints.

### Phase 3: Attendance & BioTime Integration (3 Weeks) - *MVP*
- **Scope:** Shift/attendance policy config, daily attendance processing engine, manual entry, correction request + HR approval + lock workflow, Dubai Outbound Sync Agent (or CSV fallback per Phase 0 audit), monthly attendance summary & report.
- **Exit Gate:** Idempotent punch ingestion verified; midnight/late/early/missing-punch rules verified against test scenarios.

### Phase 4: Leave Management (2 Weeks) - *MVP*
- **Scope:** Configurable leave types & accrual/carry-forward policies, ledger-based balance engine, employee leave portal, manager approval/rejection/cancellation workflow, department leave calendar, monthly leave report.
- **Exit Gate:** Unpaid leave days accurately feed attendance/payroll inputs; balance ledger reconciles to zero discrepancy.

### Phase 5: Core Payroll Engine & Payslips (3-4 Weeks) - *MVP LAUNCH GATE*
- **Scope:** Salary components & effective-dated salary revisions, monthly payroll run engine (Basic + Allowances + OT + Bonuses - Unpaid Leave/Absences), multi-stage approval (`Prepare -> Review -> Approve -> Finalize`), snapshot locking, adjustment runs, branded PDF payslips, non-WPS bank salary transfer file export (pending bank spec).
- **Exit Gate:** **1-2 month parallel payroll validation** matching client's existing Excel payroll to the exact fil, signed off by Accountant & GM.

---

### Phase 6: Freight Dept Costing, Warehouse Shifts & Sales Incentives (2-3 Weeks) - *Post-MVP 1*
- **Scope:** Department-wise salary cost reports, warehouse rotating/multi-shift support, configurable sales incentive engine (targets, invoiced vs collected revenue, partial payments, milestones, tiered commissions, Sales Mgr -> Accountant -> GM approval) integrated into payroll runs.

### Phase 7: Loans, Advances & Final Settlement (3 Weeks) - *Post-MVP 2*
- **Scope:** Loan & salary advance requests, repayment schedule generator, automated monthly payroll instalment deductions, resignation submission, notice period & LWD tracking, department asset clearance checklist, configurable EOS gratuity & final settlement calculator + PDF statement.

### Phase 8: Full Reporting Suite, Hardening & Production Handover (2 Weeks) - *Final*
- **Scope:** Remaining reports (all 14 reports with PDF/Excel exports), security/penetration verification, query indexing & load testing, automated encrypted daily backups + documented restore drill, operational runbooks & developer handover documentation.

---

## 2. Commercial & Delivery Boundaries

To protect both solo developer capacity and client financial accuracy:
1. **Milestone-Gated Acceptance:** MVP (Phases 1-5) and Post-MVP expansions (Phases 6-8) should be contracted as separate deliverable milestones with written acceptance per phase.
2. **Client Account Ownership:** Client purchases and owns the domain name, cloud VPS, private object storage, and backup storage accounts directly; developer holds scoped administrative/deployment access.
3. **Scope Control:** Recruitment, Performance Appraisal, and Automated Document Expiry Alerts require formal Change Requests (CR) if requested later.
4. **Statutory & Payroll Sign-Off:** Client's Accountant/GM/legal counsel must verify and sign off on all UAE Labour Law, EOS gratuity, leave accrual, and overtime formulas in writing prior to production payroll execution.
5. **Post-Launch Warranty & Maintenance:** Define explicit bug-fix warranty window (e.g., 30-60 days post-MVP launch for defects within agreed spec) separate from ongoing hosting ops, feature enhancements, and BioTime firmware/OS changes.

---

## 3. Comprehensive Testing Strategy

| Test Layer | Mandatory Coverage |
|---|---|
| **1. RBAC & Security Feature Tests (Automated)** | Matrix test hitting every API endpoint across all 6 roles: confirm `Employee` cannot read other employees' profiles/payslips/docs (`403`), `HR Manager` cannot read salary/payroll endpoints (`403`), `Department Manager` cannot read outside assigned department (`403`), and unauthorized dashboard API calls strip financial totals. |
| **2. Financial & Payroll Unit/Feature Tests (Automated)** | Synthetic anonymized staff covering: varied allowances, mid-month join/exit proration, paid vs unpaid leave, absent deductions, overtime tiers, salary revision mid-year without mutating historical snapshots, loan instalments, sales incentives, and finalized payroll immutability (post-finalize edit blocked). |
| **3. Parallel Payroll Run (UAT)** | Run HRMS payroll alongside client's actual monthly Excel sheet for 1-2 cycles on anonymized or staging data; reconcile every employee's gross, deductions, and net AED amount before go-live. |
| **4. BioTime Integration & Recovery Tests** | Duplicate punch replay test (assert zero duplicate rows), offline network outage simulation on Dubai Sync Agent (assert local spooling & recovery), unmapped biometric PIN quarantine test, midnight shift boundary (`Asia/Dubai` vs UTC). |
| **5. Deployment & Disaster Recovery Tests** | Verify HTTPS/HSTS, Redis queue recovery after worker restart, encrypted daily DB + document backup creation, and **full restore drill** onto a clean MariaDB instance verifying row counts and document decryption. |

---

## 4. Master Pending-Client-Confirmation Register

All 52 original questions plus architectural/RBAC items identified in Phase 0, mapped to the phase they gate:

| ID | Category | Unresolved Question / Dependency | Gates Phase |
|---|---|---|---|
| **G-01** | Governance | Approve Proposed Default RBAC & Approval Matrix (Section 2 of SRS) | Phase 1 |
| **G-02** | Governance | Decide if HR Manager gets write-only initial salary entry on onboarding or zero salary access | Phase 1 / 2 |
| **G-03** | Governance | Confirm whether Employees can submit manual attendance correction requests | Phase 3 |
| **G-04** | Governance | Confirm Department Consolidation mapping (especially `Messenger` -> `Transport` vs other) | Phase 2 |
| **G-05** | Governance | Confirm whether Recruitment, Performance Appraisal, and Expiry Alerts remain excluded from MVP | Phase 0 / SOW |
| **Q-01..05** | Company Policies | Exact dept hierarchy, non-permanent employment types (probation/contract/part-time), multi-manager rules, existing Excel employee data format | Phase 2 |
| **BT-01..04** | BioTime 9.5 | Dubai IT contact, live BioTime 9.5 API/DB inspection, always-on LAN machine availability, `emp_code` mapping | Phase 3 |
| **Q-06..15** | Attendance | Dept working hours, weekly off days, fixed vs rotating warehouse shifts, public holidays, late/early grace thresholds, missing-punch rules, OT approval flow | Phase 3 / 6 |
| **Q-16..21** | Leave | Annual leave entitlement, accrual basis, carry-forward caps, encashment policy, sick/maternity/statutory rules, manager leave approver hierarchy | Phase 4 |
| **Q-22..31** | Payroll | Calendar days vs 30-day calculation basis, OT multiplier formula, unpaid leave/absence deduction formula, permitted deductions, loan deduction rules, bonus rules, revision approval, monthly cutoff date | Phase 5 |
| **Q-32..33** | Bank Export | UAE bank name(s) and exact non-WPS bulk salary transfer file specification/template | Phase 5 |
| **Q-34..39** | Sales Incentives | Definition of achieved sales, invoiced vs collected revenue, partial payment handling, minimum thresholds, role/employee commission rates, incentive approval & payout timing | Phase 6 |
| **Q-40..45** | Final Settlement | Contract types, notice period rules, leave settlement formula, exact UAE EOS gratuity formula, final settlement approvers, company asset clearance list | Phase 7 |
| **Q-46..52** | Security & Ops | UAE data residency requirement (DB, docs, backups), client ownership of domain/cloud accounts, cross-border India developer access authorization, document retention period, backup retention period, production admin ownership | Phase 1 / 8 |
| **BR-01** | Branding | Received `logo_new.jpg` (`348x89`) and `ngl_logo.jpg` (`539x118`). **Still pending:** SVG/transparent high-res masters (for crisp 300-DPI PDFs and square favicon emblem) plus company legal name/TRN/address for PDF payslip headers. | Phase 1 / 5 |
