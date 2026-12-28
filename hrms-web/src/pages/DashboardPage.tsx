import { useQuery } from '@tanstack/react-query';
import {
  AlertTriangle,
  ArrowRight,
  Building2,
  CalendarCheck,
  CalendarDays,
  Clock,
  Users,
  Wallet,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { Badge, Button, Card, CardHeader } from '../components/ui';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { DashboardSummary } from '../types/hrms';

export function DashboardPage() {
  const { user, branch, currency, timezone, hasPermission } = useAuth();

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['dashboard-summary'],
    queryFn: async () => {
      const res = await api.get<{ data: DashboardSummary }>('/dashboard/summary');
      return res.data.data;
    },
  });

  if (isLoading) {
    return (
      <div className="space-y-6" aria-busy="true" aria-label="Loading dashboard">
        <div className="h-20 animate-pulse rounded-[var(--radius-card)] border border-[var(--color-border-default)] bg-white" />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {[1, 2, 3].map((n) => (
            <div key={n} className="h-32 animate-pulse rounded-[var(--radius-card)] border border-[var(--color-border-default)] bg-white" />
          ))}
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div
        role="alert"
        className="rounded-[var(--radius-card)] border border-[var(--color-status-danger-border)] bg-[var(--color-status-danger-bg)] p-5 text-sm text-[var(--color-status-danger)] flex flex-wrap items-center justify-between gap-3"
      >
        <span>{extractErrorMessage(error, 'Failed to load dashboard summary.')}</span>
        <Button variant="outline" size="sm" onClick={() => void refetch()}>
          Retry
        </Button>
      </div>
    );
  }

  const att = data?.attendance_today;
  const attTotal = att ? Math.max(0, att.present + att.late + att.absent) : 0;
  const presentPct = att && attTotal > 0 ? Math.round((att.present / attTotal) * 100) : 0;
  const latePct = att && attTotal > 0 ? Math.round((att.late / attTotal) * 100) : 0;
  const absentPct = att && attTotal > 0 ? Math.max(0, 100 - presentPct - latePct) : 0;

  return (
    <div className="space-y-6">
      {/* Greeting & Operational Clock Strip */}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between border-b border-[var(--color-border-default)] pb-4">
        <div>
          <h2 className="text-xl font-bold tracking-[-0.015em] text-[var(--color-text-primary)]">
            Welcome, {user?.name}
          </h2>
          <p className="mt-0.5 text-sm text-[var(--color-text-secondary)]">
            {user?.employee?.designation
              ? `${user.employee.designation} · ${user.employee.department}`
              : user?.role?.label}
          </p>
        </div>
        <div className="inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-[var(--color-border-default)] bg-white px-3.5 py-2 text-xs text-[var(--color-text-secondary)] tabular-nums shrink-0">
          <Clock className="h-4 w-4 text-[var(--color-brand-orange)]" aria-hidden="true" />
          <span>
            {branch.shortLabel} Time: <strong className="text-[var(--color-text-primary)]">{data?.dubai_time}</strong> ({data?.timezone ?? timezone})
          </span>
        </div>
      </div>

      {/* Primary KPI Grid */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {data?.organization && (
          <Card>
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Active Workforce
              </span>
              <Building2 className="h-4 w-4 text-[var(--color-brand-navy)]" aria-hidden="true" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.organization.active_employees}
            </p>
            <p className="mt-1 text-xs text-[var(--color-text-secondary)] tabular-nums">
              Across {data.organization.active_departments} active departments
            </p>
          </Card>
        )}

        {data?.team && (
          <Card>
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Direct Reports
              </span>
              <Users className="h-4 w-4 text-[var(--color-brand-navy)]" aria-hidden="true" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.team.direct_reports}
            </p>
            <p className="mt-1 text-xs text-[var(--color-text-secondary)]">Active reporting staff</p>
          </Card>
        )}

        {data?.leave_overview && (
          <Card>
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Pending Leave
              </span>
              <CalendarDays className="h-4 w-4 text-[var(--color-brand-orange)]" aria-hidden="true" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.leave_overview.pending_requests}
            </p>
            <p className="mt-1 text-xs text-[var(--color-text-secondary)]">
              {data.leave_overview.pending_requests > 0 ? 'Awaiting manager or HR review' : 'No pending requests'}
            </p>
          </Card>
        )}

        {data?.leave_balance_overview && (
          <Card>
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Annual Leave Pool ({data.leave_balance_overview.year})
              </span>
              <CalendarCheck className="h-4 w-4 text-[var(--color-brand-navy)]" aria-hidden="true" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.leave_balance_overview.total_remaining_annual_days} days
            </p>
            <p className="mt-1 text-xs text-[var(--color-text-secondary)] tabular-nums">
              Remaining across {data.leave_balance_overview.employees_tracked} staff
            </p>
          </Card>
        )}

        {typeof data?.expiry_alerts_unread === 'number' && (
          <Link
            to="/reports/expiries"
            className="block rounded-[var(--radius-card)] border border-[var(--color-border-default)] bg-white p-5 hover:border-[var(--color-brand-orange)] transition-colors"
          >
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Document Expiries
              </span>
              <AlertTriangle
                className={`h-4 w-4 ${data.expiry_alerts_unread > 0 ? 'text-[var(--color-status-warning)]' : 'text-[var(--color-status-success)]'}`}
                aria-hidden="true"
              />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.expiry_alerts_unread} Unread
            </p>
            <p className="mt-1 text-xs text-[var(--color-text-secondary)]">
              {data.expiry_alerts_unread > 0 ? 'Action needed on passports, visas or IDs' : 'All alerts acknowledged'}
            </p>
          </Link>
        )}

        {data?.financial && (
          <Card>
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
                Monthly Payroll ({data.financial.currency})
              </span>
              <Wallet className="h-4 w-4 text-[var(--color-brand-navy)]" aria-hidden="true" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[var(--color-text-primary)] tabular-nums">
              {data.financial.currency ?? currency} {data.financial.monthly_payroll_expense ?? '0.00'}
            </p>
            <div className="mt-2">
              <Badge
                variant={
                  data.financial.payroll_status === 'finalized'
                    ? 'success'
                    : data.financial.payroll_status === 'pending_approval'
                      ? 'warning'
                      : 'neutral'
                }
                dot
              >
                {data.financial.payroll_status.replace('_', ' ')}
              </Badge>
            </div>
          </Card>
        )}
      </div>

      {/* Real Data-Backed Attendance Distribution Bar */}
      {att && (
        <Card>
          <CardHeader
            title={`Today's Attendance Breakdown (${att.date})`}
            description={
              attTotal > 0
                ? `${attTotal} attendance records captured for today.`
                : 'No attendance records have been recorded for today yet.'
            }
            actions={
              <Link
                to="/attendance"
                className="inline-flex items-center gap-1 text-xs font-semibold text-[var(--color-brand-orange-text)] hover:underline"
              >
                Open Attendance
                <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
              </Link>
            }
          />
          {attTotal > 0 ? (
            <div className="space-y-3">
              <div
                className="flex h-3 w-full overflow-hidden rounded-full bg-[var(--color-surface-subtle)]"
                role="img"
                aria-label={`Present ${att.present}, Late ${att.late}, Absent ${att.absent}`}
              >
                {presentPct > 0 && (
                  <div
                    className="h-full bg-[var(--color-status-success)] transition-[width] duration-300"
                    style={{ width: `${presentPct}%` }}
                  />
                )}
                {latePct > 0 && (
                  <div
                    className="h-full bg-[var(--color-brand-orange)] transition-[width] duration-300"
                    style={{ width: `${latePct}%` }}
                  />
                )}
                {absentPct > 0 && (
                  <div
                    className="h-full bg-[var(--color-status-danger)] transition-[width] duration-300"
                    style={{ width: `${absentPct}%` }}
                  />
                )}
              </div>
              <div className="flex flex-wrap gap-5 text-xs tabular-nums">
                <div className="inline-flex items-center gap-2">
                  <span className="h-2.5 w-2.5 rounded-sm bg-[var(--color-status-success)]" aria-hidden="true" />
                  <span className="text-[var(--color-text-secondary)]">Present:</span>
                  <strong className="text-[var(--color-text-primary)]">{att.present} ({presentPct}%)</strong>
                </div>
                <div className="inline-flex items-center gap-2">
                  <span className="h-2.5 w-2.5 rounded-sm bg-[var(--color-brand-orange)]" aria-hidden="true" />
                  <span className="text-[var(--color-text-secondary)]">Late:</span>
                  <strong className="text-[var(--color-text-primary)]">{att.late} ({latePct}%)</strong>
                </div>
                <div className="inline-flex items-center gap-2">
                  <span className="h-2.5 w-2.5 rounded-sm bg-[var(--color-status-danger)]" aria-hidden="true" />
                  <span className="text-[var(--color-text-secondary)]">Absent:</span>
                  <strong className="text-[var(--color-text-primary)]">{att.absent} ({absentPct}%)</strong>
                </div>
              </div>
            </div>
          ) : (
            <p className="text-xs text-[var(--color-text-secondary)]">
              Synced biometric punches appear automatically during {branch.shortLabel} office hours.
            </p>
          )}
        </Card>
      )}

      {/* Personal Leave Balance Bars */}
      {data?.my_leave_balances && data.my_leave_balances.length > 0 && (
        <Card>
          <CardHeader title="My Leave Balances" description="Entitled vs consumed days for the current leave year." />
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 text-xs tabular-nums">
            {data.my_leave_balances.map((b) => {
              const entitled = Number(b.entitled_days) || 0;
              const consumed = Number(b.consumed_days) || 0;
              const pct = entitled > 0 ? Math.min(100, Math.round((consumed / entitled) * 100)) : 0;
              return (
                <div key={b.leave_type_id} className="space-y-1.5 border-b border-[var(--color-border-default)] pb-3 sm:border-b-0 sm:pb-0">
                  <div className="flex items-baseline justify-between gap-2">
                    <span className="font-semibold text-[var(--color-text-primary)] truncate">{b.name}</span>
                    <span className="text-sm font-bold text-[var(--color-text-primary)]">{b.remaining_days}d left</span>
                  </div>
                  <div className="h-1.5 w-full overflow-hidden rounded-full bg-[var(--color-surface-subtle)]">
                    <div
                      className="h-full rounded-full bg-[var(--color-brand-navy)] transition-[width] duration-300"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                  <p className="text-[var(--color-text-secondary)]">
                    Used {b.consumed_days} of {b.entitled_days} entitled day(s)
                  </p>
                </div>
              );
            })}
          </div>
        </Card>
      )}

      {/* Quick Actions */}
      <div className="flex flex-wrap items-center gap-2 pt-1">
        <span className="mr-1 text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
          Quick Links:
        </span>
        {user?.employee?.id && (
          <Link
            to={`/employees/${user.employee.id}`}
            className="inline-flex h-8 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:border-[var(--color-brand-orange)] transition-colors"
          >
            My Profile &amp; Documents
          </Link>
        )}
        {hasPermission('attendance.view_all', 'attendance.view_team', 'attendance.view_own') && (
          <Link
            to="/attendance"
            className="inline-flex h-8 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:border-[var(--color-brand-orange)] transition-colors"
          >
            Attendance
          </Link>
        )}
        {hasPermission('leave.apply', 'leave.view_all', 'leave.view_team', 'leave.view_own') && (
          <Link
            to="/leave"
            className="inline-flex h-8 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:border-[var(--color-brand-orange)] transition-colors"
          >
            Leave &amp; Balances
          </Link>
        )}
        {hasPermission('payslips.view_own', 'payroll.view_summary', 'payroll.prepare') && (
          <Link
            to="/payroll"
            className="inline-flex h-8 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:border-[var(--color-brand-orange)] transition-colors"
          >
            {hasPermission('payroll.view_summary', 'payroll.prepare') ? 'Payroll' : 'My Payslips'}
          </Link>
        )}
        {hasPermission('loans.request_own', 'loans.process', 'settlement.prepare') && (
          <Link
            to="/loans-exit"
            className="inline-flex h-8 items-center gap-1.5 rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:border-[var(--color-brand-orange)] transition-colors"
          >
            Loans &amp; Exit
          </Link>
        )}
      </div>
    </div>
  );
}
