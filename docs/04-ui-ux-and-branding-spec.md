# UI/UX Architecture & Branding Specification

**Status:** Brand Tokens Extracted from Official NAVER LINE Logos (Vector/Transparent Masters Recommended)  

---

## 1. Official Brand Assets & Handling Rules

### 1.1 Supplied Logo Inventory
1. `logo_new.jpg` (`348 x 89` px, JPEG, light canvas `#F8F8F8`): Amber-gold directional arrow emblem (`#FFBC0B`), vibrant orange geometric sans wordmark `NAVER LINE` (`#FF6F0C`), deep navy italic tagline `We bring you the World.` (`#0C1744`).
2. `ngl_logo.jpg` (`539 x 118` px, JPEG, orange banner `#FF6800` with `#F05018` chevron pattern): Bright gold arrow emblem (`#F8D810`), white wordmark `NAVER LINE` (`#FFFFFF`), deep navy italic tagline (`#0C1744`).

### 1.2 Asset Usage & Placement Map
- **Login Page:** `ngl_logo.jpg` as a crisp top brand header banner (max rendered width `270px` at 2x DPI or exact native width `<= 539px` at 1x) OR `logo_new.jpg` inside a matching `#F8F8F8` header strip above the login card.
- **Main Application Navigation / Sidebar:** `logo_new.jpg` in a `#F8F8F8` sidebar header or top bar (rendered at `~180-220px` width so it stays crisp and undistorted), or `ngl_logo.jpg` in a `#FF6800` compact top brand strip.
- **PDF Payslips & Formal Reports:** `logo_new.jpg` in the top-left document header inside a light `#F8F8F8` header band (or clean borderless alignment) at `~150-175px` print-equivalent width (`300 DPI` crispness check required).
- **Favicon & Collapsed Sidebar Icon:** Request an official square emblem export / SVG master from the client rather than distorting a horizontal 4:1 wordmark into `32x32` px.

### 1.3 Strict Logo Preservation & Quality Constraints
- Never recreate, vector-trace inaccurately, recolor, stretch, crop unevenly, or stylize the official logo.
- Do not upscale `logo_new.jpg` (`348x89`) or `ngl_logo.jpg` (`539x118`) beyond native pixel bounds.
- Match container backgrounds to `#F8F8F8` (`logo_new.jpg`) or `#FF6800` (`ngl_logo.jpg`) to avoid visible rectangular JPEG seams until transparent PNG/SVG masters are provided.
- Maintain minimum clear-space padding (`>= 12px`) around all placements.

---

## 2. NAVER LINE Design System

- **Aesthetic Direction:** High-clarity freight & logistics enterprise UI anchored by NAVER LINE's deep navy (`#0C1744` / `#1E2547`) for authority and readability, paired with restrained vibrant orange (`#FF6800` / `#FF6F0C`) strictly for primary actions, active nav indicators, and key accents (avoiding orange visual fatigue on dense payroll/attendance tables).
- **Color Palette (Derived from Official Logos):**
  - **Primary Navy (`brand-navy`):** `#0C1744` (headers, sidebar dark theme option, primary text emphasis) and `#1E2547` / `#313759` (elevated surfaces / hover states).
  - **Primary Accent Orange (`brand-orange`):** `#FF6800` / `#FF6F0C` (primary CTAs, active tabs, focus accents) with `#FFF4EC` soft tint for active highlights.
  - **Secondary Gold (`brand-gold`):** `#FFBC0B` (secondary highlight/badge accent, warning emphasis).
  - **Neutral Surfaces:** `#F8F8F8` (app canvas & light logo header surface), `#FFFFFF` (cards/tables), `#E2E8F0` (1px borders), `#475569` (secondary body text).
  - **Semantic Status Badges:** Present/Approved (`#059669` Emerald), Late/Pending (`#D97706` Amber), Absent/Rejected/Expired (`#E11D48` Rose), Finalized/Locked (`#0C1744` Navy with lock icon).
- **Typography:** Crisp sans-serif UI font (Inter / Plus Jakarta Sans) paired with `tabular-nums` lining figures for all AED currency columns, hours, and Employee IDs.

---

## 3. Role-Scoped Navigation & Information Architecture

### 3.1 Management / Office Workspace (Desktop-First + Responsive Tablet)
- **Admin:** Full sidebar (Dashboard, Employees, Attendance & BioTime Sync, Leave, Payroll, Sales Incentives, Loans, Exit & Settlement, Reports, Settings & Policies, Users & Roles, Audit Logs).
- **HR Manager:** Dashboard (non-salary), Employees & Documents, Attendance & Corrections, Leave Management, Resignations & Asset Clearance, HR/Expiry Reports. *(Salary, Payroll, and Bank Files excluded from navigation and API).*
- **Accountant:** Dashboard (with Finance KPIs), Employee Salary Structures, Payroll Runs & Payslips, Bank Transfer Export, Sales Incentives Verification, Loans & Advances, Financial/Payroll Reports, Final Settlement Verification.
- **General Manager:** Executive Dashboard, Pending Approvals Inbox (Payroll, Salary Revisions, Loans, Sales Incentives, Final Settlements), Department Salary Cost & Management Reports, Audit Viewer.
- **Department Manager:** Team Dashboard (Attendance & Leave), My Team Roster (non-salary), Team Attendance View, Leave Approvals, Team Loan Recommendations *(plus Sales Incentive Recommendations for Sales Manager)*.

### 3.2 Employee Self-Service Portal (Mobile-First Responsive)
- Simplified bottom-tab / compact drawer navigation:
  1. **Home:** Today's check-in/out status, remaining annual leave balance, recent payslip shortcut.
  2. **My Attendance:** Monthly calendar/list view of punches, late/OT hours.
  3. **Leave:** Apply for leave, track approval status, view balance ledger.
  4. **Payslips:** View/download own monthly PDF payslips.
  5. **Requests & Profile:** View own non-editable profile/document expiry dates, submit loan/advance request or resignation.

---

## 4. Screen & Component Behavior Standards

Every screen across all 8 modules must implement the following consistent UI states:

| State / Pattern | Required Behavior |
|---|---|
| **Data Tables** | Server-side pagination, sortable columns, sticky header on wide payroll/attendance sheets, `tabular-nums` for currency/hours, URL-synced filters (search, department, status, date range). |
| **Forms & Validation** | Client-side Zod validation mirroring Laravel `FormRequest` rules; inline field-level server errors (`422`); unsaved-changes guard on multi-step payroll/employee forms. |
| **Empty States** | Contextual message + single primary action where permitted (e.g., "No salary structure assigned yet - Assign Structure" shown only to Accountant/Admin). |
| **Loading States** | Skeleton rows matching table/card layout; disabled submit buttons with spinner during async mutations to prevent double-submission of approvals or payroll runs. |
| **Error States** | Non-destructive inline alert banners with retry action; explicit `403 Unauthorized` boundary page if deep-linked without permission; session-expiry modal preserving context. |
| **Confirmation Dialogs** | Mandatory typed or explicit confirmation modal for irreversible/high-impact actions: Finalizing Payroll, Approving Final Settlement, Approving Salary Revision, Marking Employee Resigned/Terminated, Rejecting Leave/Loan (with mandatory reason field). |
| **Confidentiality Masking** | Financial components are never rendered in DOM for unauthorized roles (backed by API exclusion, not CSS hiding). |
