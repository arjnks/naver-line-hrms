# System Architecture Document (SAD)

**Project:** HR & Payroll Management System  
**Status:** Phase 0 Architecture Baseline  

---

## 1. Architectural Style & Topology

For a 50-100 employee company developed solo, a **Modular Monolith Backend + Single-Page Application (SPA) Frontend** is selected over microservices or serverless functions.

### High-Level Component Diagram

```text
+-----------------------------------+        HTTPS (TLS 1.3)       +-----------------------------------+
|  Client Browsers (Desktop/Mobile) | ---------------------------> |  Frontend SPA (React + TS)        |
|  Dubai Staff & Management         |                              |  Hosted on Vercel or UAE Nginx    |
+-----------------------------------+                              +-----------------+-----------------+
                                                                                     |
                                                                       REST API (/api/v1, JSON)
                                                                                     |
                                                                                     v
+-----------------------------------+   HTTPS Outbound (HMAC+Key)  +-----------------------------------+
|  Dubai Office LAN (Private)       | ---------------------------> |  Backend Cloud VPS (UAE Region)   |
|  BioPro SA40 -> BioTime 9.5       |                              |  - Nginx Reverse Proxy            |
|  -> Outbound Sync Agent           |                              |  - Laravel 11/12 API (PHP 8.3+)   |
+-----------------------------------+                              |  - Laravel Queue Worker (Redis)   |
                                                                   |  - Laravel Scheduler (Cron)       |
                                                                   |  - MariaDB 10.11+ / 11.4+         |
                                                                   +--------+-----------------+--------+
                                                                            |                 |
                                                        Signed URLs / S3 API|                 | Encrypted Backups
                                                                            v                 v
                                                           +-------------------+   +-------------------+
                                                           | Private Object    |   | Offsite Backup    |
                                                           | Storage (UAE S3 / |   | Storage (Encrypted|
                                                           | R2 pending PDPL)  |   | Daily Snapshots)  |
                                                           +-------------------+   +-------------------+
```

---

## 2. Key Architectural Decisions & Trade-Offs

### 2.1 Backend: Laravel Modular Monolith
- **Decision:** Single Laravel codebase organized into domain directories (`app/Domains/Employee`, `Attendance`, `Leave`, `Payroll`, `Incentives`, `Loans`, `Settlement`, `Reporting`, `Audit`).
- **Why:** Guarantees ACID database transactions across interdependent operations (e.g., finalizing payroll while marking loan instalments as paid and locking attendance records) without distributed-system failure modes.
- **Constraint:** Do NOT deploy Laravel, MariaDB, or persistent queue workers on serverless platforms (e.g., Vercel Functions / Lambda). Long-running PDF/Excel exports, payroll batches, and cron schedules require a persistent VPS/container environment.

### 2.2 Frontend Hosting & Authentication Coupling
- **Proposed Baseline:** React + TypeScript + Tailwind CSS on Vercel; Laravel API on UAE Cloud VPS.
- **Auth Trade-Off:**
  - *Option A (Recommended if using Vercel):* Use a shared root domain (`app.company.ae` on Vercel, `api.company.ae` on UAE VPS). This allows **Laravel Sanctum stateful SPA cookies** (`HttpOnly`, `Secure`, `SameSite=Lax`, CSRF protection) without third-party cookie blocking.
  - *Option B (Same-VPS Hosting):* Serve the compiled Vite/React static bundle directly via Nginx on the UAE VPS alongside `/api`. Eliminates cross-origin latency and split hosting bills, at the cost of losing Vercel's automatic PR preview links.
  - *Avoid:* Using unrelated domains (e.g., `*.vercel.app` calling a raw IP or unrelated API domain) with cookie auth, or storing long-lived bearer tokens in `localStorage` where XSS can exfiltrate them.

### 2.3 Private Document Storage & Data Residency
- **Decision:** Store all employee documents (passports, Emirates IDs, visas, contracts) in a **private object storage bucket** with zero public access.
- **Access Flow:**
  1. Browser requests `GET /api/v1/employees/{id}/documents/{docId}/download`.
  2. Laravel Policy verifies user role and ownership/department scope.
  3. Laravel writes an audit log entry for sensitive document access.
  4. Backend returns a short-lived (60-120 second) pre-signed URL or streams the file through an authenticated response with `Content-Disposition: attachment` and `X-Content-Type-Options: nosniff`.
- **Residency Caveat:** Cloudflare R2 does not guarantee UAE-only physical storage pinning by default. Pending client UAE PDPL confirmation, prefer **AWS S3 `me-central-1` (UAE)** or an encrypted UAE VPS/MinIO volume over non-UAE object storage.

### 2.4 Dubai Biometric Synchronization Architecture
- **Rule:** Never expose the Dubai office BioTime 9.5 server or LAN ports to the public internet.
- **Pattern:** Outbound Push Agent (`Dubai Sync Agent`).
  - Runs on an always-on machine inside the Dubai office LAN (Windows service or Linux daemon, pending Phase 0 inspection).
  - Polls BioTime 9.5 locally via its REST API (preferred) or read-only DB/scheduled export fallback.
  - Buffers unsent punches in a local SQLite queue if internet connectivity drops.
  - Pushes batches outbound over HTTPS to `POST /api/v1/integrations/biotime/punches`.
  - Authenticated via dedicated machine API key + HMAC-SHA256 request signature + timestamp replay window.
  - Sends periodic heartbeat (`POST /api/v1/integrations/biotime/heartbeat`) so HR/Admin are alerted in the dashboard if sync stops.

### 2.5 Timezone & Temporal Architecture
- **Database Storage:** All `created_at`, `updated_at`, punch timestamps (`punched_at_utc`), and audit timestamps stored in **UTC**.
- **Business Dates:** Attendance date (`attendance_date`), leave start/end dates, salary effective dates, and payroll periods (`year`, `month`) stored as timezone-agnostic `DATE` / integer fields interpreted strictly in `Asia/Dubai`.
- **Conversion Layer:** Centralize conversion in a backend `DubaiTime` helper so attendance cutoff logic (e.g., a punch at `2026-12-12 20:30:00 UTC` = `2026-12-13 00:30:00 Asia/Dubai`) is never misclassified by server OS timezone drift.

---

## 3. Security Architecture

1. **Transport & Edge:** TLS 1.2/1.3 only, HSTS enabled, strict security headers (`CSP`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`).
2. **Authentication & Sessions:** Password complexity rules, Bcrypt/Argon2id hashing, brute-force rate limiting (`throttle:login`), short idle session timeouts, explicit logout invalidation.
3. **Backend RBAC Enforcement:**
   - Every route protected by `auth:sanctum` and explicit Laravel Policy / Gate checks.
   - Eloquent Global/Local Scopes or dedicated Query Services ensure Department Managers only query their assigned scope and Employees only query `employee_id = auth()->user()->employee_id`.
   - Separate API Resource/DTO classes for `EmployeePublicResource` vs `EmployeeCompensationResource` so salary columns are structurally absent from non-authorized endpoints.
4. **File Upload Hardening:** Validate MIME type by magic bytes (not file extension alone), enforce size limits, generate UUID object keys (never trust user filenames in storage paths), strip executable permissions.
5. **Cross-Border Developer Access (India -> UAE):**
   - Local development in India must NEVER use real production DB dumps containing UAE employee PII/passports/salaries. Use deterministic factory/faker seeders.
   - Production server SSH/DB access restricted to SSH key auth over WireGuard/Tailscale/bastion, logged, and approved by client management.

---

## 4. Background Jobs, Scheduling & Exports

- **Redis + Supervisor:** Run dedicated `laravel-worker` processes (at least 2 workers) and `cron` calling `php artisan schedule:run` every minute.
- **Queued Workloads:**
  - Raw biometric punch normalization into daily attendance records.
  - Monthly payroll batch calculation & locking.
  - Bulk PDF payslip zip/generation and large Excel report generation (user polls/downloads ready file rather than blocking HTTP threads).
  - Daily leave accrual jobs (per configured policy).

---

## 5. Backup, Recovery & Monitoring Strategy

| Asset | Frequency | Encryption & Storage | Retention (Pending Client Confirmation) |
|---|---|---|---|
| MariaDB Database | Daily automated (`mariabackup` / `mysqldump --single-transaction`) | GPG/AES-256 encrypted before upload to offsite UAE/approved bucket | Suggested: 30 daily, 12 monthly |
| Employee Documents | Continuous object versioning + daily sync to backup bucket | Server-side encryption (SSE-KMS / AES-256) | Match legal retention policy (TBD) |
| Audit Logs | Included in DB backups + optional immutable append export | Encrypted | Minimum 5-7 years recommended |

- **Mandatory Verification:** Automated backup failure notifications (email/webhook to Admin) + quarterly documented restore test onto an isolated staging DB to verify integrity.
- **Application Monitoring:** Structured JSON logs, Sentry/Bugsnag (scrubbing all PII/salary fields before transmission), Uptime health check (`/api/health` checking DB + Redis + queue heartbeat).
