import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, Building2, CalendarCheck, CalendarDays, Clock, Users, Wallet } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { DashboardSummary } from '../types/hrms';

export function DashboardPage() {
  const { user, hasPermission } = useAuth();

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['dashboard-summary'],
    queryFn: async () => {
      const res = await api.get<{ data: DashboardSummary }>('/dashboard/summary');
      return res.data.data;
    },
  });

  if (isLoading) {
    return (
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {[1, 2, 3].map((n) => (
          <div key={n} className="h-32 animate-pulse rounded-xl border border-slate-200 bg-white p-5" />
        ))}
      </div>
    );
  }

  if (error) {
    return (
      <div className="rounded-xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-700 flex items-center justify-between">
        <span>{extractErrorMessage(error, 'Failed to load dashboard summary.')}</span>
        <button
          type="button"
          onClick={() => void refetch()}
          className="rounded-md bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 border border-rose-200 hover:bg-rose-100"
        >
          Retry
        </button>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="rounded-xl border border-slate-200 bg-white p-6">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h2 className="text-base font-bold text-[#0C1744]">Welcome, {user?.name}</h2>
            <p className="text-sm text-slate-500">
              {user?.employee?.designation ? `${user.employee.designation} - ${user.employee.department}` : user?.role?.label}
            </p>
          </div>
          <div className="flex items-center gap-2 rounded-lg bg-[#F4F6FA] border border-slate-200 px-3.5 py-2 text-xs text-slate-700 tabular-nums">
            <Clock className="h-4 w-4 text-[#FF6800]" />
            <span>
              Dubai Time: <strong>{data?.dubai_time}</strong> ({data?.timezone})
            </span>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {data?.organization && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Organization
              </span>
              <Building2 className="h-5 w-5 text-[#0C1744]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.organization.active_departments} Departments
            </p>
            <p className="mt-1 text-xs text-slate-500 tabular-nums">
              {data.organization.active_employees} active employees
            </p>
          </div>
        )}

        {data?.team && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                My Team
              </span>
              <Users className="h-5 w-5 text-[#0C1744]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.team.direct_reports} Direct Reports
            </p>
            <p className="mt-1 text-xs text-slate-500">Active reporting staff</p>
          </div>
        )}

        {data?.attendance_today && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Today ({data.attendance_today.date})
              </span>
              <Clock className="h-5 w-5 text-[#0C1744]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.attendance_today.present} Present
            </p>
            <p className="mt-1 text-xs text-slate-500 tabular-nums">
              Late: {data.attendance_today.late} | Absent: {data.attendance_today.absent}
            </p>
          </div>
        )}

        {data?.leave_overview && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Pending Leave
              </span>
              <CalendarDays className="h-5 w-5 text-[#FF6800]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.leave_overview.pending_requests} Requests
            </p>
            <p className="mt-1 text-xs text-slate-500">Awaiting review</p>
          </div>
        )}

        {data?.leave_balance_overview && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Leave Balances ({data.leave_balance_overview.year})
              </span>
              <CalendarCheck className="h-5 w-5 text-[#0C1744]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.leave_balance_overview.total_remaining_annual_days} Days
            </p>
            <p className="mt-1 text-xs text-slate-500 tabular-nums">
              Remaining annual pool ({data.leave_balance_overview.employees_tracked} staff)
            </p>
          </div>
        )}

        {typeof data?.expiry_alerts_unread === 'number' && (
          <Link to="/reports/expiries" className="rounded-xl border border-slate-200 bg-white p-5 hover:border-[#FF6800] transition-colors">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Document Expiry Alerts
              </span>
              <AlertTriangle className={`h-5 w-5 ${data.expiry_alerts_unread > 0 ? 'text-[#FF6800]' : 'text-slate-400'}`} />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              {data.expiry_alerts_unread} Unread
            </p>
            <p className="mt-1 text-xs text-slate-500">Passports, visas &amp; IDs</p>
          </Link>
        )}

        {data?.financial && (
          <div className="rounded-xl border border-slate-200 bg-white p-5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                Monthly Payroll ({data.financial.currency})
              </span>
              <Wallet className="h-5 w-5 text-[#FF6800]" />
            </div>
            <p className="mt-3 text-2xl font-bold text-[#0C1744] tabular-nums">
              AED {data.financial.monthly_payroll_expense ?? '0.00'}
            </p>
            <p className="mt-1 text-xs text-slate-500 capitalize">
              Status: {data.financial.payroll_status.replace('_', ' ')}
            </p>
          </div>
        )}
      </div>

      {data?.my_leave_balances && data.my_leave_balances.length > 0 && (
        <div className="rounded-xl border border-slate-200 bg-white p-5">
          <h3 className="text-sm font-bold text-[#0C1744] mb-3">My Leave Balances</h3>
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs tabular-nums">
            {data.my_leave_balances.map((b) => (
              <div key={b.leave_type_id} className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="font-semibold text-slate-700 truncate">{b.name}</div>
                <div className="mt-1 text-base font-bold text-[#0C1744]">{b.remaining_days}d</div>
                <div className="text-xs text-slate-500">
                  Used: {b.consumed_days} / {b.entitled_days}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Quick Actions */}
      <div className="rounded-xl border border-slate-200 bg-white p-5">
        <h3 className="text-sm font-bold text-[#0C1744] mb-3">Quick Actions</h3>
        <div className="flex flex-wrap gap-2.5 text-xs font-semibold">
          {user?.employee?.id && (
            <Link to={`/employees/${user.employee.id}`} className="rounded-lg border border-slate-200 bg-[#F4F6FA] px-3.5 py-2 text-[#0C1744] hover:border-[#FF6800]">
              My Profile &amp; Documents
            </Link>
          )}
          {hasPermission('attendance.view_all', 'attendance.view_team', 'attendance.view_own') && (
            <Link to="/attendance" className="rounded-lg border border-slate-200 bg-[#F4F6FA] px-3.5 py-2 text-[#0C1744] hover:border-[#FF6800]">
              Attendance
            </Link>
          )}
          {hasPermission('leave.apply', 'leave.view_all', 'leave.view_team', 'leave.view_own') && (
            <Link to="/leave" className="rounded-lg border border-slate-200 bg-[#F4F6FA] px-3.5 py-2 text-[#0C1744] hover:border-[#FF6800]">
              Leave &amp; Balances
            </Link>
          )}
          {hasPermission('payslips.view_own', 'payroll.view_summary', 'payroll.prepare') && (
            <Link to="/payroll" className="rounded-lg border border-slate-200 bg-[#F4F6FA] px-3.5 py-2 text-[#0C1744] hover:border-[#FF6800]">
              {hasPermission('payroll.view_summary', 'payroll.prepare') ? 'Payroll' : 'My Payslips'}
            </Link>
          )}
          {hasPermission('loans.request_own', 'loans.process', 'settlement.prepare') && (
            <Link to="/loans-exit" className="rounded-lg border border-slate-200 bg-[#F4F6FA] px-3.5 py-2 text-[#0C1744] hover:border-[#FF6800]">
              Loans &amp; Requests
            </Link>
          )}
        </div>
      </div>
    </div>
  );
}
