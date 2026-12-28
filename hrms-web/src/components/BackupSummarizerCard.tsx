import { useMutation } from '@tanstack/react-query';
import { FileArchive, FileSearch, FileText, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import { middleTruncate } from '../lib/format';
import { Badge, Button, Card, CardHeader, TableContainer, useToast } from './ui';

interface BackupSummaryData {
  uploaded_filename: string;
  uploaded_size_bytes: number;
  manifest: {
    app: string;
    company: string;
    created_at_utc: string | null;
    created_at_dubai: string | null;
    created_by: string;
    database_driver: string;
    documents_warning: string | null;
  };
  totals: {
    tables: number;
    total_rows: number;
    documents: number;
    changed_tables_vs_live: number;
  };
  employees: {
    total: number;
    by_status: Record<string, number>;
    with_biometric_pin: number;
    by_department: Record<string, number>;
  };
  attendance: {
    daily_records: number;
    date_from: string | null;
    date_to: string | null;
    by_status: Record<string, number>;
    total_worked_hours: number;
    total_overtime_hours: number;
    raw_punches: number;
    punches_by_status: Record<string, number>;
  };
  leave: {
    applications: number;
    by_status: Record<string, number>;
    approved_days: number;
  };
  payroll: {
    runs: number;
    runs_by_status: Record<string, number>;
    payslips: number;
    latest_run: {
      id: number | null;
      status: string | null;
      total_net: string;
    } | null;
  };
  loans_and_exit: {
    loans: number;
    loans_by_status: Record<string, number>;
    outstanding_balance_aed: number;
    resignations: number;
    final_settlements: number;
  };
  security: {
    users_total: number;
    users_active: number;
    audit_events: number;
    audit_from: string | null;
    audit_to: string | null;
    top_events: Array<{ event_type: string; count: number }>;
    recent_activity: Array<{
      event_type: string;
      actor: string;
      auditable_type: string | null;
      auditable_id: number | string | null;
      created_at: string;
    }>;
  };
  documents: Array<{ path: string; size_bytes: number }>;
  table_comparison: Array<{
    table: string;
    backup_count: number;
    live_count: number | null;
    delta: number | null;
  }>;
}

function formatBytes(bytes: number): string {
  if (!bytes || bytes <= 0) return '0 B';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function BackupSummarizerCard() {
  const { branch, currency } = useAuth();
  const toast = useToast();
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [summary, setSummary] = useState<BackupSummaryData | null>(null);
  const [showAllTables, setShowAllTables] = useState(false);

  const summarizeMutation = useMutation({
    mutationFn: async (file: File) => {
      const fd = new FormData();
      fd.append('file', file);
      const res = await api.post<{ data: BackupSummaryData }>('/backup/summarize', fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
        timeout: 120000,
      });
      return res.data.data;
    },
    onSuccess: (data) => {
      setSummary(data);
      setShowAllTables(false);
      toast.success(`Backup analyzed: ${data.totals.tables} tables, ${data.totals.total_rows} total rows, ${data.totals.documents} document(s).`);
    },
    onError: (e) => toast.error(extractErrorMessage(e, 'Unable to analyze backup ZIP file.')),
  });

  const changedOrAllTables = summary
    ? showAllTables
      ? summary.table_comparison
      : summary.table_comparison.filter((t) => t.delta !== 0 || t.backup_count > 0)
    : [];

  return (
    <Card className="space-y-5">
      <CardHeader
        title={
          <span className="inline-flex items-center gap-2">
            <FileSearch className="h-4 w-4 text-[var(--color-brand-orange)]" aria-hidden="true" />
            Backup Summariser (Read-Only Inspector)
          </span>
        }
        description="Upload any downloaded NAVER LINE HRMS backup .zip to view a plain-English summary of employees, attendance, leave, payroll, documents, recent activity, and differences vs your live database. Nothing is modified or restored."
        actions={
          summary ? (
            <Button
              variant="outline"
              size="sm"
              leftIcon={<X className="h-3.5 w-3.5" />}
              onClick={() => {
                setSummary(null);
                setSelectedFile(null);
                if (fileInputRef.current) fileInputRef.current.value = '';
              }}
            >
              Clear Summary
            </Button>
          ) : undefined
        }
      />

      <div className="flex flex-wrap items-center gap-3 rounded-[var(--radius-control)] border border-dashed border-[var(--color-border-strong)] bg-[var(--color-background)] p-4">
        <FileArchive className="h-5 w-5 text-[var(--color-brand-navy)] shrink-0" aria-hidden="true" />
        <label htmlFor="backup-zip-upload" className="sr-only">
          Upload backup ZIP file
        </label>
        <input
          ref={fileInputRef}
          id="backup-zip-upload"
          type="file"
          accept=".zip,application/zip"
          onChange={(e) => setSelectedFile(e.target.files?.[0] ?? null)}
          className="flex-1 min-w-48 text-xs text-[var(--color-text-secondary)] file:mr-3 file:rounded-[var(--radius-control)] file:border file:border-[var(--color-border-strong)] file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[var(--color-text-primary)] file:cursor-pointer hover:file:bg-slate-50"
        />
        <Button
          variant="brand"
          size="sm"
          disabled={!selectedFile}
          loading={summarizeMutation.isPending}
          leftIcon={<Upload className="h-3.5 w-3.5" />}
          onClick={() => {
            if (selectedFile) summarizeMutation.mutate(selectedFile);
          }}
        >
          {summarizeMutation.isPending ? 'Analyzing ZIP...' : 'Analyze Backup'}
        </Button>
      </div>

      {summary && (
        <div className="space-y-5 border-t border-[var(--color-border-default)] pt-5">
          {/* Archive Metadata */}
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] bg-[var(--color-background)] px-4 py-3 text-xs">
            <div className="space-y-0.5 min-w-0">
              <div className="font-semibold text-[var(--color-text-primary)] font-mono" title={summary.uploaded_filename}>
                {middleTruncate(summary.uploaded_filename, 46)} ({formatBytes(summary.uploaded_size_bytes)})
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Taken:{' '}
                <strong className="text-[var(--color-text-primary)]">
                  {summary.manifest.created_at_dubai
                    ? summary.manifest.created_at_dubai.slice(0, 19).replace('T', ' ')
                    : summary.manifest.created_at_utc ?? 'Unknown'}
                </strong>{' '}
                ({branch.shortLabel}) &middot; By: {summary.manifest.created_by} &middot; DB: {summary.manifest.database_driver}
              </div>
            </div>
            <div className="flex flex-wrap gap-2">
              <Badge variant="info">{summary.totals.tables} Tables</Badge>
              <Badge variant="neutral">{summary.totals.total_rows} Rows</Badge>
              <Badge variant="neutral">{summary.totals.documents} Docs</Badge>
              <Badge variant={summary.totals.changed_tables_vs_live > 0 ? 'warning' : 'success'} dot>
                {summary.totals.changed_tables_vs_live > 0
                  ? `${summary.totals.changed_tables_vs_live} table(s) changed since backup`
                  : 'Matches live row counts'}
              </Badge>
            </div>
          </div>

          {summary.manifest.documents_warning && (
            <div role="alert" className="rounded-[var(--radius-control)] border border-[var(--color-status-warning-border)] bg-[var(--color-status-warning-bg)] px-4 py-2.5 text-xs text-[var(--color-status-warning)]">
              Document warning recorded in manifest: {summary.manifest.documents_warning}
            </div>
          )}

          {/* Executive Summary Grid */}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 text-xs">
            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Workforce</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.employees.total} Employees
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Active: {summary.employees.by_status.active ?? 0} &middot; Resigned: {summary.employees.by_status.resigned ?? 0} &middot; Terminated: {summary.employees.by_status.terminated ?? 0}
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                BioTime PIN mapped: {summary.employees.with_biometric_pin} / {summary.employees.total}
              </div>
            </div>

            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Attendance &amp; Biometric</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.attendance.daily_records} Days
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Range: {summary.attendance.date_from ?? '-'} to {summary.attendance.date_to ?? '-'}
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Worked: {summary.attendance.total_worked_hours}h &middot; OT: {summary.attendance.total_overtime_hours}h &middot; Raw punches: {summary.attendance.raw_punches}
              </div>
            </div>

            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Leave Applications</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.leave.applications} Requests
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Approved: {summary.leave.by_status.approved ?? 0} ({summary.leave.approved_days}d) &middot; Pending: {summary.leave.by_status.pending ?? 0}
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Rejected: {summary.leave.by_status.rejected ?? 0} &middot; Cancelled: {summary.leave.by_status.cancelled ?? 0}
              </div>
            </div>

            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Payroll</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.payroll.runs} Runs / {summary.payroll.payslips} Payslips
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                {summary.payroll.latest_run
                  ? `Latest Run #${summary.payroll.latest_run.id} (${summary.payroll.latest_run.status}): ${currency} ${summary.payroll.latest_run.total_net}`
                  : 'No payroll runs in archive'}
              </div>
            </div>

            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Loans &amp; Exits</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.loans_and_exit.loans} Loans
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Outstanding: {currency} {summary.loans_and_exit.outstanding_balance_aed.toFixed(2)}
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Resignations: {summary.loans_and_exit.resignations} &middot; Settlements: {summary.loans_and_exit.final_settlements}
              </div>
            </div>

            <div className="rounded-[var(--radius-control)] border border-[var(--color-border-default)] p-4 space-y-1.5">
              <div className="font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">Access &amp; Audit Trail</div>
              <div className="text-xl font-bold text-[var(--color-text-primary)] tabular-nums">
                {summary.security.audit_events} Events
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Users: {summary.security.users_active} active / {summary.security.users_total} total
              </div>
              <div className="text-[var(--color-text-secondary)] tabular-nums">
                Last event: {summary.security.audit_to ? summary.security.audit_to.slice(0, 19).replace('T', ' ') : '-'}
              </div>
            </div>
          </div>

          {/* Breakdown Pills */}
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 text-xs">
            <div className="space-y-2">
              <h4 className="font-semibold text-[var(--color-text-primary)]">Headcount by Department</h4>
              <div className="flex flex-wrap gap-1.5">
                {Object.entries(summary.employees.by_department).length ? (
                  Object.entries(summary.employees.by_department).map(([dept, count]) => (
                    <Badge key={dept} variant="neutral">
                      {dept}: {count}
                    </Badge>
                  ))
                ) : (
                  <span className="text-[var(--color-text-secondary)]">No employee records.</span>
                )}
              </div>
            </div>

            <div className="space-y-2">
              <h4 className="font-semibold text-[var(--color-text-primary)]">Top Recorded Actions (Audit Log)</h4>
              <div className="flex flex-wrap gap-1.5">
                {summary.security.top_events.length ? (
                  summary.security.top_events.map((ev) => (
                    <Badge key={ev.event_type} variant="info">
                      <span className="font-mono">{ev.event_type}</span>: {ev.count}
                    </Badge>
                  ))
                ) : (
                  <span className="text-[var(--color-text-secondary)]">No audit events recorded.</span>
                )}
              </div>
            </div>
          </div>

          {/* Recent Activity Timeline */}
          <div className="space-y-2">
            <h4 className="text-sm font-bold text-[var(--color-text-primary)]">
              Recent Activity Inside Backup (Latest {summary.security.recent_activity.length})
            </h4>
            <TableContainer label="Backup recent activity">
              <table className="w-full min-w-[600px] text-left text-xs">
                <thead className="bg-[var(--color-background)] border-b border-[var(--color-border-default)] font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                  <tr>
                    <th className="px-4 py-2.5">Timestamp (UTC)</th>
                    <th className="px-4 py-2.5">Event</th>
                    <th className="px-4 py-2.5">Actor</th>
                    <th className="px-4 py-2.5">Target</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[var(--color-border-default)]">
                  {summary.security.recent_activity.length ? (
                    summary.security.recent_activity.map((ev, idx) => (
                      <tr key={`${ev.created_at}-${idx}`}>
                        <td className="px-4 py-2 font-mono text-[var(--color-text-secondary)] tabular-nums">
                          {ev.created_at ? ev.created_at.slice(0, 19).replace('T', ' ') : '-'}
                        </td>
                        <td className="px-4 py-2 font-mono font-semibold text-[var(--color-text-primary)]">
                          {ev.event_type}
                        </td>
                        <td className="px-4 py-2 text-[var(--color-text-strong)]">{ev.actor}</td>
                        <td className="px-4 py-2 text-[var(--color-text-secondary)] font-mono">
                          {ev.auditable_type ? `${ev.auditable_type}${ev.auditable_id ? ` #${ev.auditable_id}` : ''}` : '-'}
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td colSpan={4} className="px-4 py-6 text-center text-[var(--color-text-secondary)]">
                        No audit log events inside this archive.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </TableContainer>
          </div>

          {/* Backup vs Live Comparison */}
          <div className="space-y-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h4 className="text-sm font-bold text-[var(--color-text-primary)]">
                What Changed Since This Backup (Backup vs Live Database)
              </h4>
              <button
                type="button"
                onClick={() => setShowAllTables((v) => !v)}
                className="text-xs font-semibold text-[var(--color-brand-orange-text)] hover:underline cursor-pointer"
              >
                {showAllTables ? 'Hide empty unchanged tables' : `Show all ${summary.table_comparison.length} tables`}
              </button>
            </div>
            <TableContainer label="Backup vs live database comparison">
              <table className="w-full min-w-[540px] text-left text-xs">
                <thead className="bg-[var(--color-background)] border-b border-[var(--color-border-default)] font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                  <tr>
                    <th className="px-4 py-2.5">Table</th>
                    <th className="px-4 py-2.5 text-right">In Backup</th>
                    <th className="px-4 py-2.5 text-right">Live Now</th>
                    <th className="px-4 py-2.5 text-right">Change</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[var(--color-border-default)]">
                  {changedOrAllTables.map((row) => (
                    <tr key={row.table} className={row.delta ? 'bg-[var(--color-status-warning-bg)]/40' : ''}>
                      <td className="px-4 py-2 font-mono text-[var(--color-text-primary)]">{row.table}</td>
                      <td className="px-4 py-2 text-right tabular-nums">{row.backup_count}</td>
                      <td className="px-4 py-2 text-right tabular-nums">{row.live_count ?? '-'}</td>
                      <td className="px-4 py-2 text-right tabular-nums font-semibold">
                        {row.delta === null ? (
                          <span className="text-[var(--color-text-secondary)]">N/A</span>
                        ) : row.delta === 0 ? (
                          <span className="text-[var(--color-status-success)]">0</span>
                        ) : (
                          <span className="text-[var(--color-status-warning)]">
                            {row.delta > 0 ? `+${row.delta}` : row.delta}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableContainer>
          </div>

          {/* Documents List */}
          {summary.documents.length > 0 && (
            <div className="space-y-2">
              <h4 className="text-sm font-bold text-[var(--color-text-primary)]">
                Employee Documents Included ({summary.totals.documents})
              </h4>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                {summary.documents.map((doc) => (
                  <div
                    key={doc.path}
                    className="flex items-center justify-between gap-2 rounded-[var(--radius-control)] border border-[var(--color-border-default)] bg-[var(--color-background)] px-3 py-2"
                  >
                    <span className="inline-flex items-center gap-2 min-w-0 font-mono text-[var(--color-text-primary)]" title={doc.path}>
                      <FileText className="h-3.5 w-3.5 shrink-0 text-[var(--color-brand-navy)]" aria-hidden="true" />
                      <span className="truncate">{middleTruncate(doc.path, 38)}</span>
                    </span>
                    <span className="tabular-nums text-[var(--color-text-secondary)] shrink-0">
                      {formatBytes(doc.size_bytes)}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      )}
    </Card>
  );
}
