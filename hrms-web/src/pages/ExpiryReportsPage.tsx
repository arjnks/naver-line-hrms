import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing, Check, Download, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import { getRegionLabels } from '../lib/branch';
import type { DepartmentItem, DocumentExpiryAlertItem, ExpiryReportRow } from '../types/hrms';

export function ExpiryReportsPage() {
  const { branch, timezone, region } = useAuth();
  const labels = getRegionLabels(region);
  const [type, setType] = useState('all');
  const [daysAhead, setDaysAhead] = useState('90');
  const [departmentId, setDepartmentId] = useState('');
  const [alertNotice, setAlertNotice] = useState<string | null>(null);
  const queryClient = useQueryClient();

  const alertsQuery = useQuery({
    queryKey: ['expiry-alerts'],
    queryFn: async () => (await api.get<{ unread_count: number; data: DocumentExpiryAlertItem[] }>('/reports/expiry-alerts')).data,
  });

  const scanMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post<{ data: { scanned_items: number; alerts_created: number; emailed_recipients: number } }>('/reports/expiry-alerts/scan');
      return res.data.data;
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['expiry-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['dashboard-summary'] });
      setAlertNotice(`Scan finished: ${res.scanned_items} expiring item(s) checked, ${res.alerts_created} new alert(s) triggered.`);
    },
  });

  const ackMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/reports/expiry-alerts/${id}/acknowledge`);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['expiry-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['dashboard-summary'] });
    },
  });

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => {
      const res = await api.get<{ data: DepartmentItem[] }>('/departments');
      return res.data.data;
    },
  });

  const reportQuery = useQuery({
    queryKey: ['expiry-report', type, daysAhead, departmentId],
    queryFn: async () => {
      const res = await api.get<{
        as_of_dubai_date: string;
        count: number;
        data: ExpiryReportRow[];
      }>('/reports/expiries', {
        params: {
          type,
          days_ahead: daysAhead,
          department_id: departmentId || undefined,
        },
      });
      return res.data;
    },
  });

  const exportCsv = () => {
    const rows = reportQuery.data?.data ?? [];
    if (!rows.length) return;
    const header = 'Employee ID,Employee Name,Department,Category,Reference,Expiry Date,Days Remaining,Status\n';
    const body = rows
      .map((r) =>
        [
          r.employee_code,
          `"${r.full_name.replace(/"/g, '""')}"`,
          `"${(r.department ?? '').replace(/"/g, '""')}"`,
          r.item_type,
          `"${(r.reference ?? '').replace(/"/g, '""')}"`,
          r.expiry_date,
          r.days_remaining,
          r.status,
        ].join(','),
      )
      .join('\n');
    const blob = new Blob([header + body], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `naver-line-expiry-report-${reportQuery.data?.as_of_dubai_date ?? branch.id}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Passport, Visa &amp; Document Expiry Report</h2>
          <p className="text-sm text-slate-500">
            Evaluated against {branch.shortLabel} business date ({reportQuery.data?.as_of_dubai_date ?? timezone}).
          </p>
        </div>

        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            disabled={scanMutation.isPending}
            onClick={() => scanMutation.mutate()}
            className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] disabled:opacity-50 cursor-pointer"
          >
            <RefreshCw className="h-4 w-4" />
            {scanMutation.isPending ? 'Scanning...' : 'Scan & Trigger Alerts'}
          </button>
          <button
            type="button"
            disabled={!reportQuery.data?.data.length}
            onClick={exportCsv}
            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-[#0C1744] hover:bg-slate-50 disabled:opacity-50 cursor-pointer"
          >
            <Download className="h-4 w-4" />
            Export CSV
          </button>
        </div>
      </div>

      {alertNotice && (
        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          {alertNotice}
        </div>
      )}

      {(alertsQuery.data?.data.length ?? 0) > 0 && (
        <div className="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2 text-sm font-bold text-[#0C1744]">
              <BellRing className="h-4 w-4 text-[#B94800]" />
              <span>Automated Expiry Alerts ({alertsQuery.data?.unread_count ?? 0} Unread)</span>
            </div>
            <span className="text-xs text-slate-500">Scheduled daily at 08:00 {timezone}</span>
          </div>
          <div className="divide-y divide-slate-100 max-h-56 overflow-y-auto text-xs">
            {alertsQuery.data?.data.map((a) => (
              <div key={a.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <div>
                  <span className={`mr-2 inline-block rounded-full px-2 py-0.5 text-xs font-semibold ${a.status === 'unread' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600'}`}>
                    {a.threshold_days === 0 ? 'Expired' : `<= ${a.threshold_days}d`}
                  </span>
                  <strong className="text-[#0C1744]">{a.employee?.employee_code} - {a.employee?.full_name}</strong>
                  <span className="text-slate-600 ml-2 capitalize">
                    {a.item_type.replace('_', ' ')} ({a.reference ?? '-'}) | Expiry: {a.expiry_date.slice(0, 10)}
                  </span>
                </div>
                {a.status === 'unread' ? (
                  <button
                    type="button"
                    onClick={() => ackMutation.mutate(a.id)}
                    className="inline-flex items-center gap-1 rounded bg-[#0C1744] px-2.5 py-1 text-xs font-semibold text-white cursor-pointer"
                  >
                    <Check className="h-3 w-3" /> Acknowledge
                  </button>
                ) : (
                  <span className="text-xs text-slate-600">Acknowledged by {a.acknowledged_by?.name ?? 'User'}</span>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <select
          value={type}
          onChange={(e) => setType(e.target.value)}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        >
          <option value="all">All Categories</option>
          <option value="passport">Passport</option>
          <option value="visa">Visa</option>
          <option value="emirates_id">{labels.idDocLabel}</option>
          <option value="document">Vault Documents</option>
        </select>

        <select
          value={daysAhead}
          onChange={(e) => setDaysAhead(e.target.value)}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        >
          <option value="-1">Expired Only</option>
          <option value="30">Expired or Expiring in 30 Days</option>
          <option value="60">Expired or Expiring in 60 Days</option>
          <option value="90">Expired or Expiring in 90 Days</option>
        </select>

        <select
          value={departmentId}
          onChange={(e) => setDepartmentId(e.target.value)}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        >
          <option value="">All Departments</option>
          {departmentsQuery.data?.map((d) => (
            <option key={d.id} value={d.id}>
              {d.name}
            </option>
          ))}
        </select>
      </div>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {reportQuery.isLoading ? (
          <div className="p-8 text-center text-sm text-slate-500">Generating expiry report...</div>
        ) : reportQuery.error ? (
          <div className="p-8 text-center text-sm text-rose-600">
            {extractErrorMessage(reportQuery.error, 'Failed to load expiry report.')}
          </div>
        ) : !reportQuery.data?.data.length ? (
          <div className="p-10 text-center text-sm text-slate-500">
            No documents or IDs expiring within the selected window.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                  <th className="px-4 py-3">Emp ID</th>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Category</th>
                  <th className="px-4 py-3">Reference</th>
                  <th className="px-4 py-3">Expiry Date</th>
                  <th className="px-4 py-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {reportQuery.data.data.map((row, idx) => (
                  <tr key={`${row.employee_id}-${row.item_type}-${idx}`} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-mono text-xs font-semibold text-[#0C1744] tabular-nums">
                      {row.employee_code}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-800">{row.full_name}</div>
                      <div className="text-xs text-slate-500">{row.department ?? '-'}</div>
                    </td>
                    <td className="px-4 py-3 capitalize text-xs font-medium text-slate-700">
                      {row.item_type.replace('_', ' ')}
                    </td>
                    <td className="px-4 py-3 text-xs text-slate-600">{row.reference ?? '-'}</td>
                    <td className="px-4 py-3 text-xs text-slate-700 tabular-nums">{row.expiry_date}</td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums ${
                          row.status === 'expired'
                            ? 'bg-rose-50 text-rose-700 border border-rose-200'
                            : 'bg-amber-50 text-amber-800 border border-amber-200'
                        }`}
                      >
                        {row.days_remaining < 0
                          ? `OVERDUE: Expired ${Math.abs(row.days_remaining)}d ago`
                          : row.days_remaining <= 14
                            ? `URGENT: Due in ${row.days_remaining}d`
                            : row.days_remaining <= 30
                              ? `DUE SOON: ${row.days_remaining}d left`
                              : `Upcoming: ${row.days_remaining}d left`}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
