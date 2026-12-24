import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type {
  EmployeeRecord,
  LeaveApplicationItem,
  LeaveBalanceRow,
  LeavePolicyItem,
  LeaveTypeItem,
  PaginatedResponse,
} from '../types/hrms';

type LeaveTab = 'applications' | 'balances' | 'policies';

export function LeavePage() {
  const { user, hasPermission } = useAuth();
  const canManage = hasPermission('leave.manage');
  const canApprove = hasPermission('leave.approve_team', 'leave.manage');
  const canApply = hasPermission('leave.apply', 'leave.manage');
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<LeaveTab>('applications');
  const [year, setYear] = useState(2026);
  const [showApply, setShowApply] = useState(false);
  const [leaveTypeId, setLeaveTypeId] = useState('');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [reason, setReason] = useState('');
  const [targetEmpId, setTargetEmpId] = useState('');

  const [rejectTarget, setRejectTarget] = useState<LeaveApplicationItem | null>(null);
  const [rejectReason, setRejectReason] = useState('');

  const [adjEmpId, setAdjEmpId] = useState('');
  const [adjTypeId, setAdjTypeId] = useState('');
  const [adjDays, setAdjDays] = useState('');
  const [adjNotes, setAdjNotes] = useState('');

  const [polTypeId, setPolTypeId] = useState('');
  const [polEntitlement, setPolEntitlement] = useState('30');
  const [polAccrual, setPolAccrual] = useState<'monthly' | 'upfront' | 'none'>('monthly');

  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const typesQuery = useQuery({
    queryKey: ['leave-types'],
    queryFn: async () => (await api.get<{ data: LeaveTypeItem[] }>('/leave/types')).data.data,
  });

  const appsQuery = useQuery({
    queryKey: ['leave-applications'],
    queryFn: async () => (await api.get<PaginatedResponse<LeaveApplicationItem>>('/leave/applications')).data,
    enabled: tab === 'applications',
  });

  const balancesQuery = useQuery({
    queryKey: ['leave-balances', year],
    queryFn: async () => (await api.get<{ data: LeaveBalanceRow[] }>('/leave/balances', { params: { year } })).data.data,
    enabled: tab === 'balances',
  });

  const policiesQuery = useQuery({
    queryKey: ['leave-policies'],
    queryFn: async () => (await api.get<{ data: LeavePolicyItem[] }>('/leave/policies')).data.data,
    enabled: tab === 'policies' && canManage,
  });

  const employeesQuery = useQuery({
    queryKey: ['employees-lookup'],
    queryFn: async () => (await api.get<PaginatedResponse<EmployeeRecord>>('/employees', { params: { per_page: 100 } })).data.data,
    enabled: canManage,
  });

  const applyMutation = useMutation({
    mutationFn: async () => {
      await api.post('/leave/applications', {
        employee_id: targetEmpId ? Number(targetEmpId) : undefined,
        leave_type_id: Number(leaveTypeId),
        start_date: startDate,
        end_date: endDate,
        reason,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['leave-applications'] });
      setShowApply(false);
      setReason('');
      setErr(null);
      setMsg('Leave application submitted.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to submit leave.')),
  });

  const reviewMutation = useMutation({
    mutationFn: async ({ id, decision, rejection_reason }: { id: number; decision: 'approved' | 'rejected'; rejection_reason?: string }) => {
      await api.post(`/leave/applications/${id}/review`, { decision, rejection_reason });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['leave-applications'] });
      await queryClient.invalidateQueries({ queryKey: ['leave-balances'] });
      setRejectTarget(null);
      setRejectReason('');
      setErr(null);
      setMsg('Leave status updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Review action failed.')),
  });

  const cancelMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.post(`/leave/applications/${id}/cancel`);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['leave-applications'] });
      await queryClient.invalidateQueries({ queryKey: ['leave-balances'] });
      setMsg('Leave cancelled.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Cancel failed.')),
  });

  const adjustMutation = useMutation({
    mutationFn: async () => {
      await api.post('/leave/balances/adjust', {
        employee_id: Number(adjEmpId),
        leave_type_id: Number(adjTypeId),
        leave_year: year,
        transaction_type: 'manual_adjustment',
        delta_days: Number(adjDays),
        notes: adjNotes || 'Manual adjustment',
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['leave-balances'] });
      setAdjDays('');
      setAdjNotes('');
      setErr(null);
      setMsg('Leave balance ledger updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Adjustment failed.')),
  });

  const policyMutation = useMutation({
    mutationFn: async () => {
      await api.post('/leave/policies', {
        leave_type_id: Number(polTypeId),
        employment_type: 'permanent',
        annual_entitlement_days: Number(polEntitlement),
        accrual_method: polAccrual,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['leave-policies'] });
      setErr(null);
      setMsg('Leave policy saved.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to save policy.')),
  });

  const accrualMutation = useMutation({
    mutationFn: async () => {
      return (await api.post<{ data: { entries_created: number } }>('/leave/accruals/run', { year })).data.data;
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['leave-balances'] });
      setMsg(`Monthly leave accrual completed: ${res.entries_created} ledger entries posted.`);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Accrual run failed.')),
  });

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Leave Management</h2>
          <p className="text-sm text-slate-500">Ledger-based balances, configurable leave policies, and manager approvals.</p>
        </div>
        {canApply && (
          <button
            type="button"
            onClick={() => {
              setErr(null);
              setShowApply(true);
            }}
            className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
          >
            <Plus className="h-4 w-4" /> Apply Leave
          </button>
        )}
      </div>

      {msg && (
        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex justify-between">
          <span>{msg}</span>
          <button type="button" onClick={() => setMsg(null)}><X className="h-4 w-4" /></button>
        </div>
      )}
      {err && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex justify-between">
          <span>{err}</span>
          <button type="button" onClick={() => setErr(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      <div className="flex gap-2 border-b border-slate-200">
        {(['applications', 'balances', ...(canManage ? ['policies'] : [])] as LeaveTab[]).map((t) => (
          <button
            key={t}
            type="button"
            onClick={() => setTab(t)}
            className={`px-4 py-2.5 text-sm font-semibold capitalize border-b-2 cursor-pointer ${
              tab === t ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'
            }`}
          >
            {t}
          </button>
        ))}
      </div>

      {tab === 'applications' && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          {appsQuery.isLoading ? (
            <div className="p-8 text-center text-sm text-slate-500">Loading applications...</div>
          ) : !appsQuery.data?.data.length ? (
            <div className="p-10 text-center text-sm text-slate-500">No leave applications found.</div>
          ) : (
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Type &amp; Dates</th>
                  <th className="px-4 py-3">Days</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {appsQuery.data.data.map((a) => (
                  <tr key={a.id}>
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{a.employee?.full_name}</td>
                    <td className="px-4 py-3 text-xs">
                      <div className="font-semibold">{a.leave_type?.name}</div>
                      <div className="text-slate-500 tabular-nums">{a.start_date.slice(0, 10)} to {a.end_date.slice(0, 10)}</div>
                    </td>
                    <td className="px-4 py-3 text-xs font-semibold tabular-nums">{a.total_days}</td>
                    <td className="px-4 py-3">
                      <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize">{a.status}</span>
                    </td>
                    <td className="px-4 py-3 text-right space-x-2">
                      {canApprove && a.status === 'pending' && a.employee_id !== user?.employee?.id && (
                        <>
                          <button
                            type="button"
                            onClick={() => reviewMutation.mutate({ id: a.id, decision: 'approved' })}
                            className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white cursor-pointer"
                          >
                            <Check className="h-3.5 w-3.5" /> Approve
                          </button>
                          <button
                            type="button"
                            onClick={() => setRejectTarget(a)}
                            className="rounded border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 cursor-pointer"
                          >
                            Reject
                          </button>
                        </>
                      )}
                      {(a.status === 'pending' || (canManage && a.status === 'approved')) && (
                        <button
                          type="button"
                          onClick={() => cancelMutation.mutate(a.id)}
                          className="rounded border border-slate-300 px-2.5 py-1 text-xs text-slate-600 cursor-pointer"
                        >
                          Cancel
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
        </div>
      )}

      {tab === 'balances' && (
        <div className="space-y-4">
          {canManage && (
            <div className="rounded-xl border border-slate-200 bg-white p-4 flex flex-wrap items-center gap-2 text-xs">
              <input type="number" value={year} onChange={(e) => setYear(Number(e.target.value))} className="w-24 rounded border border-slate-300 px-2.5 py-1.5 tabular-nums" />
              <select value={adjEmpId} onChange={(e) => setAdjEmpId(e.target.value)} className="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                <option value="">Employee...</option>
                {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
              </select>
              <select value={adjTypeId} onChange={(e) => setAdjTypeId(e.target.value)} className="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                <option value="">Leave Type...</option>
                {typesQuery.data?.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </select>
              <input type="number" step="0.5" value={adjDays} onChange={(e) => setAdjDays(e.target.value)} placeholder="Days (+/-)" className="w-28 rounded border border-slate-300 px-2.5 py-1.5" />
              <input value={adjNotes} onChange={(e) => setAdjNotes(e.target.value)} placeholder="Notes" className="flex-1 min-w-36 rounded border border-slate-300 px-2.5 py-1.5" />
              <button
                type="button"
                disabled={!adjEmpId || !adjTypeId || !adjDays || adjustMutation.isPending}
                onClick={() => adjustMutation.mutate()}
                className="rounded bg-[#0C1744] px-3 py-1.5 font-semibold text-white disabled:opacity-50"
              >
                Post Ledger Entry
              </button>
            </div>
          )}
          <div className="rounded-xl border border-slate-200 bg-white overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Leave Balances ({year})</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {balancesQuery.data?.map((row) => (
                  <tr key={row.employee_id}>
                    <td className="px-4 py-3 font-semibold text-[#0C1744]">{row.employee_code} - {row.full_name}</td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-2">
                        {row.balances.map((b) => (
                          <span key={b.leave_type_id} className="rounded border border-slate-200 bg-[#F4F6FA] px-2.5 py-1 tabular-nums">
                            <strong>{b.name}:</strong> {b.remaining_days}d (Used {b.consumed_days}d)
                          </span>
                        ))}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {tab === 'policies' && canManage && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="text-xs font-semibold text-slate-600">Configure Leave Policies &amp; Trigger Monthly Accruals</span>
            <button
              type="button"
              disabled={accrualMutation.isPending}
              onClick={() => accrualMutation.mutate()}
              className="rounded bg-[#C2410C] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#9A3412] disabled:opacity-50 cursor-pointer"
            >
              {accrualMutation.isPending ? 'Running...' : 'Run Monthly Accrual Now'}
            </button>
          </div>
          <div className="flex flex-wrap gap-2 text-xs">
            <select value={polTypeId} onChange={(e) => setPolTypeId(e.target.value)} className="rounded border border-slate-300 bg-white px-3 py-2">
              <option value="">Leave Type...</option>
              {typesQuery.data?.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
            </select>
            <input type="number" value={polEntitlement} onChange={(e) => setPolEntitlement(e.target.value)} placeholder="Annual Days" className="w-28 rounded border border-slate-300 px-3 py-2" />
            <select value={polAccrual} onChange={(e) => setPolAccrual(e.target.value as 'monthly' | 'upfront' | 'none')} className="rounded border border-slate-300 bg-white px-3 py-2">
              <option value="monthly">Monthly Accrual</option>
              <option value="upfront">Upfront</option>
              <option value="none">None</option>
            </select>
            <button
              type="button"
              disabled={!polTypeId || policyMutation.isPending}
              onClick={() => policyMutation.mutate()}
              className="rounded bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50"
            >
              Save Policy
            </button>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            {policiesQuery.data?.map((p) => (
              <div key={p.id} className="rounded border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="font-bold text-[#0C1744]">{p.leave_type?.name} ({p.employment_type})</div>
                <div className="text-slate-600 mt-1 tabular-nums">Entitlement: {p.annual_entitlement_days}d | Accrual: {p.accrual_method}</div>
              </div>
            ))}
          </div>
        </div>
      )}

      {showApply && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Submit Leave Application</h3>
            {canManage && (
              <select value={targetEmpId} onChange={(e) => setTargetEmpId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                <option value="">Myself</option>
                {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
              </select>
            )}
            <select value={leaveTypeId} onChange={(e) => setLeaveTypeId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Select leave type...</option>
              {typesQuery.data?.map((t) => <option key={t.id} value={t.id}>{t.name} ({t.is_paid ? 'Paid' : 'Unpaid'})</option>)}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <input type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
              <input type="date" value={endDate} onChange={(e) => setEndDate(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <textarea value={reason} onChange={(e) => setReason(e.target.value)} rows={2} placeholder="Reason..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowApply(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!leaveTypeId || !startDate || !endDate || reason.length < 3} onClick={() => applyMutation.mutate()} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">Submit</button>
            </div>
          </div>
        </div>
      )}

      {rejectTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Reject Leave Application</h3>
            <textarea value={rejectReason} onChange={(e) => setRejectReason(e.target.value)} rows={2} placeholder="Mandatory rejection reason..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setRejectTarget(null)} className="rounded-lg border border-slate-300 px-3 py-2">Cancel</button>
              <button type="button" disabled={!rejectReason.trim()} onClick={() => reviewMutation.mutate({ id: rejectTarget.id, decision: 'rejected', rejection_reason: rejectReason })} className="rounded-lg bg-rose-600 px-3 py-2 font-semibold text-white disabled:opacity-50">Reject</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
