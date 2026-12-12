# ZKTeco BioTime 9.5 & BioPro SA40 Discovery Checklist

**Status:** Mandatory Prerequisite Before Module 2 Sync Implementation  
**Target Hardware:** ZKTeco BioPro SA40  
**Target Software:** ZKTeco BioTime 9.5 (Dubai Office)  

> **Rule:** Do not write biometric sync code or assume REST API availability until a live technical inspection of the Dubai installation completes this checklist.

---

## 1. Environment & Access Verification

| Check # | Question / Item to Verify | Evidence Required | Status |
|---|---|---|---|
| 1.1 | Who is the Dubai-side IT point of contact for BioTime server inspection? | Name, phone/email, availability window | Pending |
| 1.2 | What OS hosts BioTime 9.5 (Windows Server, Windows 10/11, Linux)? | OS version & architecture | Pending |
| 1.3 | Is the BioTime host machine always powered on and online 24/7? | Uptime confirmation / UPS status | Pending |
| 1.4 | Exact BioTime 9.5 build version & active license modules? | Screenshot of BioTime About/License page | Pending |
| 1.5 | Can outbound HTTPS (port 443) connections reach the cloud HRMS API from that machine? | `curl` / PowerShell TLS test result | Pending |

---

## 2. Integration Method Discovery (Priority Order)

### Option A: BioTime 9.5 REST API (Preferred)
- [ ] Confirm whether BioTime API endpoints (`/iclock/api/transactions/` or `/personnel/api/employees/` depending on BioTime 9.x distribution) are enabled and accessible locally on `http(s)://localhost:<port>`.
- [ ] Confirm API authentication mechanism (JWT token via `/jwt-api-token-auth/` or API key).
- [ ] Verify exact JSON fields returned per punch: `id` (unique punch ID), `emp_code`, `punch_time`, `punch_state`, `terminal_sn`, `terminal_alias`.
- [ ] Verify timezone of `punch_time` stored in BioTime (Dubai local UTC+4 vs UTC) to avoid double-offsetting!

### Option B: Read-Only Local Database Query (Secondary)
- [ ] Identify BioTime 9.5 backend database engine (PostgreSQL bundled with BioTime, MS SQL Server, or MySQL).
- [ ] Confirm whether a dedicated **read-only** DB user can be created for the local sync agent to query `iclock_transaction` (or equivalent table) incrementally by `id` / `punch_time`.

### Option C: Automated CSV / Excel Export Fallback (Minimum Viable Fallback)
- [ ] If neither API nor read-only DB access is permitted/available, verify whether BioTime 9.5 supports scheduled auto-export of transaction CSV/Excel files to a local folder that the sync agent watches, or manual HR upload into HRMS.

---

## 3. Device, Employee Mapping & Punch Semantics

- [ ] **Device Serial Numbers:** Record exact serial number(s) of all BioPro SA40 units (`terminal_sn`).
- [ ] **Employee ID Mapping:** Inspect how employees are enrolled in BioTime (`emp_code` / `pin`). Does `emp_code` match the company's HR Employee ID, or does BioTime use arbitrary sequential IDs (`1, 2, 3...`)?
- [ ] **Punch State Keys:** Confirm what `punch_state` codes the BioPro SA40 emits (`0` = Check-In, `1` = Check-Out, `2` = Break-Out, `4` = OT-In, or if staff simply tap without pressing In/Out keys).
- [ ] **Duplicate & Missing Punches:** Confirm real-world behavior at the Dubai office (e.g., double-taps within 2 minutes, warehouse night shifts crossing midnight, forgotten check-outs).
- [ ] **Biometric Privacy Confirmation:** Verify the sync agent extracts **only** attendance transaction logs and device metadata - zero fingerprint templates, face vectors, or user photos.

---

## 4. Sync Agent Acceptance Criteria (Before Production)

1. Zero inbound firewall ports opened on the Dubai office router.
2. Sync agent stores cursor/last-synced timestamp in local SQLite and retries automatically after internet outages without losing punches.
3. Re-sending the same punch batch to `POST /api/v1/integrations/biotime/punches` produces `0` duplicate attendance entries.
4. Heartbeat failure (>30-60 mins missed during work hours) surfaces an Admin/HR warning banner in the HRMS.
