import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { Archive, Calculator, Check, CheckCircle2, Download, Eye, FileDown, Lock, Plus, RefreshCw, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '../components/ui';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type {
  BonusItem,
  EmployeeRecord,
  OvertimeRecordItem,
  PaginatedResponse,
  PayrollAdjustmentItem,
  PayrollPolicyItem,
  PayrollRecordItem,
  PayrollRunItem,
} from '../types/hrms';

type PayrollTab = 'runs' | 'overtime' | 'bonuses' | 'adjustments' | 'policies' | 'my_payslips';

export function PayrollPage() {
  const { user, currency, hasPermission } = useAuth();
  const canPrepare = hasPermission('payroll.prepare');
  const canApprove = hasPermission('payroll.approve');
  const canViewSummary = hasPermission('payroll.view_summary', 'payroll.prepare');
  const canBankExport = hasPermission('bank_transfer.generate');
  const canOtManage = hasPermission('payroll.prepare', 'attendance.manage');
  const canOtApprove = hasPermission('payroll.prepare', 'attendance.correct_approve');
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<PayrollTab>(canViewSummary ? 'runs' : 'my_payslips');
  const [selectedRunId, setSelectedRunId] = useState<number | null>(null);
  const [showCreateRun, setShowCreateRun] = useState(false);
  const [year, setYear] = useState('2026');
  const [month, setMonth] = useState('12');
  const [cutoffDate, setCutoffDate] = useState('2026-12-31');
  const [policyId, setPolicyId] = useState('');
  const [runType, setRunType] = useState<'regular' | 'adjustment'>('regular');
  const [parentRunId, setParentRunId] = useState('');

  const [otEmpId, setOtEmpId] = useState('');
  const [otDate, setOtDate] = useState('');
  const [otMinutes, setOtMinutes] = useState('');
  const [otMultiplier, setOtMultiplier] = useState('');
  const [otNotes, setOtNotes] = useState('');
  const [otSyncYear, setOtSyncYear] = useState('2026');
  const [otSyncMonth, setOtSyncMonth] = useState('12');

  const [bonusEmpId, setBonusEmpId] = useState('');
  const [bonusTitle, setBonusTitle] = useState('');
  const [bonusAmount, setBonusAmount] = useState('');

  const [adjEmpId, setAdjEmpId] = useState('');
  const [adjType, setAdjType] = useState<'earning' | 'deduction'>('earning');
  const [adjTitle, setAdjTitle] = useState('');
  const [adjAmount, setAdjAmount] = useState('');
  const [adjNotes, setAdjNotes] = useState('');
  const [adjYear, setAdjYear] = useState('2026');
  const [adjMonth, setAdjMonth] = useState('12');

  const [polName, setPolName] = useState('');
  const [polDailyBasis, setPolDailyBasis] = useState<'calendar_days' | 'fixed_days'>('fixed_days');
  const [polDivisor, setPolDivisor] = useState('30');
  const [polOtBase, setPolOtBase] = useState<'basic_salary' | 'gross_salary'>('basic_salary');
  const [polOtHours, setPolOtHours] = useState('240');
  const [polOtMult, setPolOtMult] = useState('1.25');
  const [polUnpaidBasis, setPolUnpaidBasis] = useState<'gross_daily' | 'basic_daily'>('gross_daily');
  const [polAbsentBasis, setPolAbsentBasis] = useState<'gross_daily' | 'basic_daily' | 'none'>('none');
  const [polProrate, setPolProrate] = useState(true);

  const [inspectRecord, setInspectRecord] = useState<{ record: PayrollRecordItem; periodLabel: string } | null>(null);
  const [confirmDeleteRunId, setConfirmDeleteRunId] = useState<number | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const employeesQuery = useQuery({
    queryKey: ['employees-lookup'],
    queryFn: async () => (await api.get<PaginatedResponse<EmployeeRecord>>('/employees', { params: { per_page: 100 } })).data.data,
    enabled: canPrepare || canOtManage,
  });

  const runsQuery = useQuery({
    queryKey: ['payroll-runs'],
    queryFn: async () => (await api.get<{ data: PayrollRunItem[] }>('/payroll/runs')).data.data,
    enabled: canViewSummary && tab === 'runs',
  });

  const runDetailQuery = useQuery({
    queryKey: ['payroll-run', selectedRunId],
    queryFn: async () => (await api.get<{ data: PayrollRunItem }>(`/payroll/runs/${selectedRunId}`)).data.data,
    enabled: canViewSummary && selectedRunId !== null,
  });

  const overtimeQuery = useQuery({
    queryKey: ['payroll-overtime'],
    queryFn: async () => (await api.get<PaginatedResponse<OvertimeRecordItem>>('/payroll/overtime')).data,
    enabled: canViewSummary && tab === 'overtime',
  });

  const bonusesQuery = useQuery({
    queryKey: ['payroll-bonuses'],
    queryFn: async () => (await api.get<PaginatedResponse<BonusItem>>('/payroll/bonuses')).data,
    enabled: canViewSummary && tab === 'bonuses',
  });

  const adjustmentsQuery = useQuery({
    queryKey: ['payroll-adjustments'],
    queryFn: async () => (await api.get<PaginatedResponse<PayrollAdjustmentItem>>('/payroll/adjustments')).data,
    enabled: canViewSummary && tab === 'adjustments',
  });

  const policiesQuery = useQuery({
    queryKey: ['payroll-policies'],
    queryFn: async () => (await api.get<{ data: PayrollPolicyItem[] }>('/payroll/policies')).data.data,
    enabled: canViewSummary,
  });

  const myPayslipsQuery = useQuery({
    queryKey: ['my-payslips'],
    queryFn: async () => (await api.get<{ data: PayrollRecordItem[] }>('/payroll/my-payslips')).data.data,
    enabled: tab === 'my_payslips',
  });

  const createRunMutation = useMutation({
    mutationFn: async () => {
      await api.post('/payroll/runs', {
        period_year: Number(year),
        period_month: Number(month),
        cutoff_date: cutoffDate,
        payroll_policy_id: Number(policyId),
        run_type: runType,
        parent_payroll_run_id: runType === 'adjustment' && parentRunId ? Number(parentRunId) : null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      setShowCreateRun(false);
      setErr(null);
      setMsg('Payroll run created.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to create payroll run.')),
  });

  const defaultCutoffFor = (yStr: string, mStr: string): string => {
    const yNum = Number(yStr);
    const mNum = Number(mStr);
    if (!Number.isInteger(yNum) || !Number.isInteger(mNum) || mNum < 1 || mNum > 12 || yNum < 2000) {
      return cutoffDate;
    }
    const lastDay = new Date(yNum, mNum, 0).getDate();
    return `${yNum}-${String(mNum).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`;
  };

  const handleYearChange = (nextYear: string) => {
    setYear(nextYear);
    setCutoffDate(defaultCutoffFor(nextYear, month));
  };

  const handleMonthChange = (nextMonth: string) => {
    setMonth(nextMonth);
    setCutoffDate(defaultCutoffFor(year, nextMonth));
  };

  const calcMutation = useMutation({
    mutationFn: async (id: number) => {
      const res = await api.post<{ data: PayrollRunItem }>(`/payroll/runs/${id}/calculate`);
      return res.data.data;
    },
    onSuccess: async (run, id) => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      await queryClient.invalidateQueries({ queryKey: ['payroll-run', id] });
      if (!run.records?.length) {
        setMsg(null);
        setErr('Payroll calculated with 0 employees. Assign a Salary Structure (Effective From <= cutoff date) and check Date of Joining <= cutoff date before finalizing.');
      } else {
        const pendingOt = run.records.reduce((s, r) => s + (r.calculation_meta_json?.pending_ot_count ?? 0), 0);
        const unsyncedOt = run.records.reduce((s, r) => s + (r.calculation_meta_json?.unsynced_attendance_ot_count ?? 0), 0);
        if (pendingOt > 0 || unsyncedOt > 0) {
          setErr(`Calculated ${run.records.length} employee(s), but ${pendingOt} pending Overtime entry/entries and ${unsyncedOt} unsynced Attendance OT entry/entries exist for this month. Sync & approve them in the Overtime tab, then click Calculate again.`);
          setMsg(null);
        } else {
          setErr(null);
          setMsg(`Payroll calculated for ${run.records.length} employee(s).`);
        }
      }
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Calculation failed.')),
  });

  const deleteRunMutation = useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/payroll/runs/${id}`);
    },
    onSuccess: async (_, id) => {
      if (selectedRunId === id) {
        setSelectedRunId(null);
      }
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      setErr(null);
      setMsg('Draft payroll run deleted.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to delete draft run.')),
  });

  const transitionMutation = useMutation({
    mutationFn: async ({ id, action }: { id: number; action: string }) => {
      await api.post(`/payroll/runs/${id}/transition`, { action });
    },
    onSuccess: async (_, vars) => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      await queryClient.invalidateQueries({ queryKey: ['payroll-run', vars.id] });
      setMsg(`Payroll stage updated (${vars.action}).`);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Transition failed.')),
  });

  const createOtMutation = useMutation({
    mutationFn: async () => {
      await api.post('/payroll/overtime', {
        employee_id: Number(otEmpId),
        work_date: otDate,
        approved_minutes: Number(otMinutes),
        rate_multiplier: otMultiplier ? Number(otMultiplier) : null,
        notes: otNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-overtime'] });
      setOtMinutes('');
      setOtMultiplier('');
      setOtNotes('');
      setErr(null);
      setMsg('Overtime entry logged (pending approval before payroll calculation).');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to log overtime.')),
  });

  const approvePendingOtMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post<{ data: { approved_count: number } }>('/payroll/overtime/approve-pending', {
        year: Number(otSyncYear),
        month: Number(otSyncMonth),
      });
      return res.data.data;
    },
    onSuccess: async (summary) => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-overtime'] });
      setErr(null);
      setMsg(`Approved ${summary.approved_count} pending overtime record(s) for ${otSyncYear}-${otSyncMonth.padStart(2, '0')}. Recalculate open payroll runs to apply.`);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to bulk approve overtime.')),
  });

  const reviewOtMutation = useMutation({
    mutationFn: async ({ id, decision }: { id: number; decision: 'approved' | 'rejected' }) => {
      await api.post(`/payroll/overtime/${id}/review`, { decision });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-overtime'] });
      setMsg('Overtime updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to review overtime.')),
  });

  const syncAttendanceOtMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post<{ data: { created: number; skipped: number } }>('/payroll/overtime/sync-attendance', {
        year: Number(otSyncYear),
        month: Number(otSyncMonth),
      });
      return res.data.data;
    },
    onSuccess: async (summary) => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-overtime'] });
      setErr(null);
      setMsg(`Attendance OT synced: ${summary.created} imported for approval, ${summary.skipped} already synced.`);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to sync attendance overtime.')),
  });

  const createAdjustmentMutation = useMutation({
    mutationFn: async () => {
      await api.post('/payroll/adjustments', {
        employee_id: Number(adjEmpId),
        period_year: Number(adjYear),
        period_month: Number(adjMonth),
        adjustment_type: adjType,
        title: adjTitle,
        amount: Number(adjAmount),
        notes: adjNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-adjustments'] });
      setAdjTitle('');
      setAdjAmount('');
      setAdjNotes('');
      setErr(null);
      setMsg('One-off payroll adjustment queued for GM approval.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to add adjustment.')),
  });

  const reviewAdjustmentMutation = useMutation({
    mutationFn: async ({ id, decision }: { id: number; decision: 'approved' | 'cancelled' }) => {
      await api.post(`/payroll/adjustments/${id}/review`, { decision });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-adjustments'] });
      setErr(null);
      setMsg('Adjustment status updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to update adjustment.')),
  });

  const createBonusMutation = useMutation({
    mutationFn: async () => {
      await api.post('/payroll/bonuses', {
        employee_id: Number(bonusEmpId),
        period_year: Number(year),
        period_month: Number(month),
        title: bonusTitle,
        amount: Number(bonusAmount),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-bonuses'] });
      setBonusTitle('');
      setBonusAmount('');
      setMsg('Bonus added.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to add bonus.')),
  });

  const reviewBonusMutation = useMutation({
    mutationFn: async ({ id, decision }: { id: number; decision: 'approved' | 'cancelled' }) => {
      await api.post(`/payroll/bonuses/${id}/review`, { decision });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-bonuses'] });
      setMsg('Bonus status updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to update bonus.')),
  });

  const createPolicyMutation = useMutation({
    mutationFn: async () => {
      await api.post('/payroll/policies', {
        name: polName,
        daily_rate_basis: polDailyBasis,
        fixed_days_divisor: Number(polDivisor),
        overtime_base: polOtBase,
        overtime_monthly_hours: Number(polOtHours),
        overtime_rate_multiplier: Number(polOtMult),
        unpaid_leave_deduction_basis: polUnpaidBasis,
        absent_deduction_basis: polAbsentBasis,
        prorate_mid_month: polProrate,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-policies'] });
      setPolName('');
      setMsg('Payroll policy saved (pending client confirmation).');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to save policy.')),
  });

  const downloadBlob = async (url: string, filename: string) => {
    try {
      const res = await api.get(url, {
        responseType: 'blob',
        headers: { Accept: '*/*' },
      });
      const blobUrl = URL.createObjectURL(res.data as Blob);
      const a = document.createElement('a');
      a.href = blobUrl;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
    } catch (e) {
      if (axios.isAxiosError(e) && e.response?.data instanceof Blob) {
        try {
          const parsed = JSON.parse(await e.response.data.text()) as { message?: string };
          if (parsed.message) {
            setErr(parsed.message);
            return;
          }
        } catch {
          // Fall through to standard extractor
        }
      }
      setErr(extractErrorMessage(e, 'Download failed.'));
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Payroll &amp; Payslips ({currency})</h2>
          <p className="text-sm text-slate-500">Monthly payroll without WPS. Finalized snapshots are immutable.</p>
        </div>
        {canPrepare && tab === 'runs' && (
          <button
            type="button"
            onClick={() => setShowCreateRun(true)}
            className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
          >
            <Plus className="h-4 w-4" /> New Payroll Run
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

      <div className="flex flex-wrap gap-2 border-b border-slate-200">
        {canViewSummary && (
          <>
            <button type="button" onClick={() => setTab('runs')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'runs' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Payroll Runs</button>
            <button type="button" onClick={() => setTab('overtime')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'overtime' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Overtime</button>
            <button type="button" onClick={() => setTab('bonuses')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'bonuses' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Bonuses</button>
            <button type="button" onClick={() => setTab('adjustments')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'adjustments' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Adjustments</button>
            <button type="button" onClick={() => setTab('policies')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'policies' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Policies</button>
          </>
        )}
        <button type="button" onClick={() => setTab('my_payslips')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'my_payslips' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>My Payslips</button>
      </div>

      {tab === 'runs' && canViewSummary && (
        <div className="space-y-4">
          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Period</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">Total Net ({currency})</th>
                  <th className="px-4 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {runsQuery.data?.map((r) => (
                  <tr key={r.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-semibold text-[#0C1744] tabular-nums">
                      <div>{r.period_year}-{String(r.period_month).padStart(2, '0')} ({r.run_type})</div>
                      <div className="text-xs font-normal text-slate-500">Cutoff: {r.cutoff_date.slice(0, 10)}</div>
                    </td>
                    <td className="px-4 py-3">
                      <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize">
                        {r.status === 'finalized' && <Lock className="h-3 w-3" />}
                        {r.status}
                      </span>
                    </td>
                    <td className="px-4 py-3 font-semibold tabular-nums">{currency} {r.total_net}</td>
                    <td className="px-4 py-3 text-right space-x-1.5">
                      <button type="button" onClick={() => setSelectedRunId(r.id)} className="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium cursor-pointer">Inspect</button>
                      {canPrepare && (r.status === 'draft' || r.status === 'calculated') && (
                        <button type="button" onClick={() => calcMutation.mutate(r.id)} className="inline-flex items-center gap-1 rounded bg-[#0C1744] px-2.5 py-1 text-xs font-semibold text-white cursor-pointer">
                          <Calculator className="h-3 w-3" /> Calculate
                        </button>
                      )}
                      {canPrepare && r.status === 'draft' && (
                        <button
                          type="button"
                          onClick={() => setConfirmDeleteRunId(r.id)}
                          className="inline-flex items-center gap-1 rounded border border-rose-300 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 cursor-pointer"
                        >
                          <Trash2 className="h-3 w-3" /> Delete
                        </button>
                      )}
                      {canPrepare && r.status === 'calculated' && (
                        <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'review' })} className="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium cursor-pointer">Mark Reviewed</button>
                      )}
                      {canApprove && (r.status === 'calculated' || r.status === 'reviewed') && (
                        <>
                          <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'approve' })} className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white cursor-pointer">
                            <CheckCircle2 className="h-3 w-3" /> Approve
                          </button>
                          <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'reject' })} className="rounded border border-rose-300 px-2.5 py-1 text-xs font-semibold text-rose-700 cursor-pointer">Reject</button>
                        </>
                      )}
                      {canPrepare && r.status === 'approved' && (
                        <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'finalize' })} className="rounded bg-[#C2410C] px-2.5 py-1 text-xs font-semibold text-white cursor-pointer">Finalize &amp; Lock</button>
                      )}
                      {canBankExport && (r.status === 'approved' || r.status === 'finalized') && (
                        <button type="button" onClick={() => void downloadBlob(`/payroll/runs/${r.id}/bank-transfer-export`, `bank-transfer-${r.period_year}-${r.period_month}.csv`)} className="inline-flex items-center gap-1 rounded border border-slate-300 px-2.5 py-1 text-xs font-medium cursor-pointer">
                          <FileDown className="h-3.5 w-3.5" /> Bank CSV
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          </div>

          {runDetailQuery.data && (
            <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-base font-bold text-[#0C1744]">Run #{runDetailQuery.data.id} Employee Breakdown</h3>
                {(runDetailQuery.data.records?.length ?? 0) > 0 && (
                  <button
                    type="button"
                    onClick={() => void downloadBlob(
                      `/payroll/runs/${runDetailQuery.data!.id}/payslips-zip`,
                      `naver-line-payslips-${runDetailQuery.data!.period_year}-${String(runDetailQuery.data!.period_month).padStart(2, '0')}.zip`,
                    )}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#162666] cursor-pointer"
                  >
                    <Archive className="h-3.5 w-3.5" /> Download All PDFs (.zip)
                  </button>
                )}
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                    <tr>
                      <th className="px-3 py-2">Emp</th>
                      <th className="px-3 py-2">Paid Days</th>
                      <th className="px-3 py-2">Gross</th>
                      <th className="px-3 py-2">Overtime</th>
                      <th className="px-3 py-2">Other Var.</th>
                      <th className="px-3 py-2">Deductions</th>
                      <th className="px-3 py-2">Net</th>
                      <th className="px-3 py-2 text-right">Payslip</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 tabular-nums">
                    {runDetailQuery.data.records?.map((rec) => (
                      <tr key={rec.id}>
                        <td className="px-3 py-2 font-medium text-[#0C1744]">{rec.employee_code_snap} - {rec.employee_name_snap}</td>
                        <td className="px-3 py-2">{rec.paid_days ?? '-'}</td>
                        <td className="px-3 py-2">{currency} {rec.gross_salary}</td>
                        <td className="px-3 py-2 font-medium text-[#0C1744]">
                          {currency} {rec.overtime_amount} ({rec.overtime_minutes ?? 0}m)
                        </td>
                        <td className="px-3 py-2">
                          {currency} {(Number(rec.bonus_amount) + Number(rec.incentive_amount) + Number(rec.other_earnings ?? 0)).toFixed(2)}
                        </td>
                        <td className="px-3 py-2 text-rose-700">{currency} {rec.total_deductions}</td>
                        <td className="px-3 py-2 font-bold">{currency} {rec.net_salary}</td>
                        <td className="px-3 py-2 text-right space-x-3">
                          <button
                            type="button"
                            onClick={() => setInspectRecord({
                              record: rec,
                              periodLabel: `${runDetailQuery.data!.period_year}-${String(runDetailQuery.data!.period_month).padStart(2, '0')}`,
                            })}
                            className="inline-flex items-center gap-1 text-[#0C1744] font-semibold hover:underline cursor-pointer"
                          >
                            <Eye className="h-3.5 w-3.5" /> Breakdown
                          </button>
                          <button type="button" onClick={() => void downloadBlob(`/payroll/records/${rec.id}/payslip`, `payslip-${rec.employee_code_snap}.pdf`)} className="inline-flex items-center gap-1 text-[#B94800] font-semibold hover:underline cursor-pointer">
                            <Download className="h-3.5 w-3.5" /> PDF
                          </button>
                        </td>
                      </tr>
                    ))}
                    {!runDetailQuery.data.records?.length && (
                      <tr>
                        <td colSpan={8} className="px-3 py-6 text-center text-slate-500">
                          No payslip records generated for this run. Ensure employees have a Salary Structure assigned (Effective From &lt;= cutoff date) and Date of Joining &lt;= cutoff date, then click Calculate.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </div>
      )}

      {tab === 'overtime' && canViewSummary && (
        <div className="space-y-4">
          {canOtManage && (
            <div className="space-y-3">
              <div className="rounded-xl border border-slate-200 bg-[#F4F6FA] p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                  <div className="font-semibold text-[#0C1744]">Sync Attendance Overtime</div>
                  <div className="text-slate-500">Pulls daily attendance overtime minutes into pending approval records (idempotent).</div>
                </div>
                <div className="flex items-center gap-2">
                  <input type="number" value={otSyncYear} onChange={(e) => setOtSyncYear(e.target.value)} className="w-20 rounded border border-slate-300 bg-white px-2.5 py-1.5" />
                  <input type="number" min="1" max="12" value={otSyncMonth} onChange={(e) => setOtSyncMonth(e.target.value)} className="w-16 rounded border border-slate-300 bg-white px-2.5 py-1.5" />
                  <button
                    type="button"
                    disabled={syncAttendanceOtMutation.isPending}
                    onClick={() => syncAttendanceOtMutation.mutate()}
                    className="inline-flex items-center gap-1.5 rounded bg-[#C2410C] px-3 py-1.5 font-semibold text-white hover:bg-[#9A3412] disabled:opacity-50 cursor-pointer"
                  >
                    <RefreshCw className="h-3.5 w-3.5" /> Sync from Attendance
                  </button>
                  {canOtApprove && (
                    <button
                      type="button"
                      disabled={approvePendingOtMutation.isPending}
                      onClick={() => approvePendingOtMutation.mutate()}
                      className="inline-flex items-center gap-1.5 rounded bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700 disabled:opacity-50 cursor-pointer"
                    >
                      <Check className="h-3.5 w-3.5" /> Approve All Pending
                    </button>
                  )}
                </div>
              </div>
              <div className="rounded-xl border border-slate-200 bg-white p-4 flex flex-wrap gap-2 text-xs">
                <select value={otEmpId} onChange={(e) => setOtEmpId(e.target.value)} className="rounded border border-slate-300 bg-white px-2.5 py-2">
                  <option value="">Employee...</option>
                  {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
                </select>
                <input type="date" value={otDate} onChange={(e) => setOtDate(e.target.value)} className="rounded border border-slate-300 px-2.5 py-2" />
                <input type="number" min="1" value={otMinutes} onChange={(e) => setOtMinutes(e.target.value)} placeholder="Minutes (e.g. 120)" className="w-36 rounded border border-slate-300 px-2.5 py-2" />
                <input type="number" step="0.05" min="1" max="5" value={otMultiplier} onChange={(e) => setOtMultiplier(e.target.value)} placeholder="Mult (default 1.25)" className="w-32 rounded border border-slate-300 px-2.5 py-2" />
                <input value={otNotes} onChange={(e) => setOtNotes(e.target.value)} placeholder="Notes" className="flex-1 min-w-36 rounded border border-slate-300 px-2.5 py-2" />
                <button type="button" disabled={!otEmpId || !otDate || !otMinutes} onClick={() => createOtMutation.mutate()} className="rounded bg-[#0C1744] px-3.5 py-2 font-semibold text-white disabled:opacity-50">Log Overtime</button>
              </div>
            </div>
          )}
          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="overflow-x-auto"><table className="w-full text-left text-xs">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Date</th>
                  <th className="px-4 py-3">Minutes</th>
                  <th className="px-4 py-3">Status</th>
                  {canOtApprove && <th className="px-4 py-3 text-right">Review</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {overtimeQuery.data?.data.map((o) => (
                  <tr key={o.id}>
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{o.employee?.full_name}</td>
                    <td className="px-4 py-3">{o.work_date.slice(0, 10)}</td>
                    <td className="px-4 py-3">{o.approved_minutes} mins</td>
                    <td className="px-4 py-3 capitalize">{o.status}</td>
                    {canOtApprove && (
                      <td className="px-4 py-3 text-right space-x-2">
                        {o.status === 'pending' && (
                          <>
                            <button type="button" onClick={() => reviewOtMutation.mutate({ id: o.id, decision: 'approved' })} className="rounded bg-emerald-600 px-2.5 py-1 text-white font-semibold">Approve</button>
                            <button type="button" onClick={() => reviewOtMutation.mutate({ id: o.id, decision: 'rejected' })} className="rounded border border-rose-300 px-2.5 py-1 text-rose-700 font-semibold">Reject</button>
                          </>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table></div>
          </div>
        </div>
      )}

      {tab === 'bonuses' && canViewSummary && (
        <div className="space-y-4">
          {canPrepare && (
            <div className="rounded-xl border border-slate-200 bg-white p-4 flex flex-wrap gap-2 text-xs">
              <select value={bonusEmpId} onChange={(e) => setBonusEmpId(e.target.value)} className="rounded border border-slate-300 bg-white px-2.5 py-2">
                <option value="">Employee...</option>
                {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
              </select>
              <input value={bonusTitle} onChange={(e) => setBonusTitle(e.target.value)} placeholder="Bonus Title" className="flex-1 min-w-36 rounded border border-slate-300 px-2.5 py-2" />
              <input type="number" min="1" value={bonusAmount} onChange={(e) => setBonusAmount(e.target.value)} placeholder={`Amount (${currency})`} className="w-32 rounded border border-slate-300 px-2.5 py-2" />
              <button type="button" disabled={!bonusEmpId || !bonusTitle.trim() || !bonusAmount} onClick={() => createBonusMutation.mutate()} className="rounded bg-[#0C1744] px-3.5 py-2 font-semibold text-white disabled:opacity-50">Add Bonus</button>
            </div>
          )}
          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="overflow-x-auto"><table className="w-full text-left text-xs">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Period</th>
                  <th className="px-4 py-3">Title</th>
                  <th className="px-4 py-3">Amount ({currency})</th>
                  <th className="px-4 py-3">Status</th>
                  {canApprove && <th className="px-4 py-3 text-right">Approve</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {bonusesQuery.data?.data.map((b) => (
                  <tr key={b.id}>
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{b.employee?.full_name}</td>
                    <td className="px-4 py-3">{b.period_year}-{String(b.period_month).padStart(2, '0')}</td>
                    <td className="px-4 py-3">{b.title}</td>
                    <td className="px-4 py-3 font-semibold">{b.amount}</td>
                    <td className="px-4 py-3 capitalize">{b.status}</td>
                    {canApprove && (
                      <td className="px-4 py-3 text-right space-x-2">
                        {b.status === 'pending' && (
                          <button type="button" onClick={() => reviewBonusMutation.mutate({ id: b.id, decision: 'approved' })} className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 text-white font-semibold">
                            <Check className="h-3 w-3" /> Approve
                          </button>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table></div>
          </div>
        </div>
      )}

      {tab === 'adjustments' && canViewSummary && (
        <div className="space-y-4">
          {canPrepare && (
            <div className="rounded-xl border border-slate-200 bg-white p-4 flex flex-wrap gap-2 text-xs">
              <select value={adjEmpId} onChange={(e) => setAdjEmpId(e.target.value)} className="rounded border border-slate-300 bg-white px-2.5 py-2">
                <option value="">Employee...</option>
                {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
              </select>
              <select value={adjType} onChange={(e) => setAdjType(e.target.value as 'earning' | 'deduction')} className="rounded border border-slate-300 bg-white px-2.5 py-2">
                <option value="earning">Other Earning (+)</option>
                <option value="deduction">Other Deduction (-)</option>
              </select>
              <input type="number" value={adjYear} onChange={(e) => setAdjYear(e.target.value)} className="w-20 rounded border border-slate-300 px-2.5 py-2" />
              <input type="number" min="1" max="12" value={adjMonth} onChange={(e) => setAdjMonth(e.target.value)} className="w-16 rounded border border-slate-300 px-2.5 py-2" />
              <input value={adjTitle} onChange={(e) => setAdjTitle(e.target.value)} placeholder="Reason / Title (e.g. Reimbursement or Fine)" className="flex-1 min-w-40 rounded border border-slate-300 px-2.5 py-2" />
              <input type="number" min="0.01" step="0.01" value={adjAmount} onChange={(e) => setAdjAmount(e.target.value)} placeholder={`Amount (${currency})`} className="w-32 rounded border border-slate-300 px-2.5 py-2" />
              <input value={adjNotes} onChange={(e) => setAdjNotes(e.target.value)} placeholder="Notes (optional)" className="w-40 rounded border border-slate-300 px-2.5 py-2" />
              <button type="button" disabled={!adjEmpId || !adjTitle.trim() || !adjAmount} onClick={() => createAdjustmentMutation.mutate()} className="rounded bg-[#0C1744] px-3.5 py-2 font-semibold text-white disabled:opacity-50 cursor-pointer">Add Adjustment</button>
            </div>
          )}
          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="overflow-x-auto"><table className="w-full text-left text-xs">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Period</th>
                  <th className="px-4 py-3">Type</th>
                  <th className="px-4 py-3">Title</th>
                  <th className="px-4 py-3">Amount ({currency})</th>
                  <th className="px-4 py-3">Status</th>
                  {canApprove && <th className="px-4 py-3 text-right">Review</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {adjustmentsQuery.data?.data.map((a) => (
                  <tr key={a.id}>
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{a.employee?.employee_code} - {a.employee?.full_name}</td>
                    <td className="px-4 py-3">{a.period_year}-{String(a.period_month).padStart(2, '0')}</td>
                    <td className="px-4 py-3">
                      <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${a.adjustment_type === 'earning' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
                        {a.adjustment_type === 'earning' ? 'Earning' : 'Deduction'}
                      </span>
                    </td>
                    <td className="px-4 py-3">{a.title}</td>
                    <td className="px-4 py-3 font-semibold">{a.amount}</td>
                    <td className="px-4 py-3 capitalize">{a.status}</td>
                    {canApprove && (
                      <td className="px-4 py-3 text-right space-x-2">
                        {a.status === 'pending' && (
                          <>
                            <button type="button" onClick={() => reviewAdjustmentMutation.mutate({ id: a.id, decision: 'approved' })} className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 text-white font-semibold cursor-pointer">
                              <Check className="h-3 w-3" /> Approve
                            </button>
                            <button type="button" onClick={() => reviewAdjustmentMutation.mutate({ id: a.id, decision: 'cancelled' })} className="rounded border border-rose-300 px-2.5 py-1 text-rose-700 font-semibold cursor-pointer">Cancel</button>
                          </>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table></div>
          </div>
        </div>
      )}

      {tab === 'policies' && canViewSummary && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          {canPrepare && (
            <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
              <div className="sm:col-span-2">
                <label htmlFor="payrollpage-field-1" className="block font-semibold text-slate-700 mb-1">Policy Name</label>
                <input id="payrollpage-field-1" value={polName} onChange={(e) => setPolName(e.target.value)} placeholder="e.g. UAE Standard 30-Day" className="w-full rounded border border-slate-300 bg-white px-3 py-2" />
              </div>
              <div>
                <label htmlFor="payrollpage-field-2" className="block font-semibold text-slate-700 mb-1">Daily Rate Basis</label>
                <select id="payrollpage-field-2" value={polDailyBasis} onChange={(e) => setPolDailyBasis(e.target.value as 'calendar_days' | 'fixed_days')} className="w-full rounded border border-slate-300 bg-white px-2.5 py-2">
                  <option value="fixed_days">Fixed Days Divisor</option>
                  <option value="calendar_days">Calendar Days in Month</option>
                </select>
              </div>
              <div>
                <label htmlFor="payrollpage-field-3" className="block font-semibold text-slate-700 mb-1">Fixed Divisor (Days)</label>
                <input id="payrollpage-field-3" type="number" min="1" max="31" value={polDivisor} onChange={(e) => setPolDivisor(e.target.value)} disabled={polDailyBasis === 'calendar_days'} className="w-full rounded border border-slate-300 bg-white px-3 py-2 disabled:bg-slate-100" />
              </div>
              <div>
                <label htmlFor="payrollpage-field-4" className="block font-semibold text-slate-700 mb-1">Overtime Calculation Base</label>
                <select id="payrollpage-field-4" value={polOtBase} onChange={(e) => setPolOtBase(e.target.value as 'basic_salary' | 'gross_salary')} className="w-full rounded border border-slate-300 bg-white px-2.5 py-2">
                  <option value="basic_salary">Basic Salary</option>
                  <option value="gross_salary">Gross Salary</option>
                </select>
              </div>
              <div>
                <label htmlFor="payrollpage-field-5" className="block font-semibold text-slate-700 mb-1">OT Monthly Hours</label>
                <input id="payrollpage-field-5" type="number" min="1" max="400" value={polOtHours} onChange={(e) => setPolOtHours(e.target.value)} className="w-full rounded border border-slate-300 bg-white px-3 py-2" />
              </div>
              <div>
                <label htmlFor="payrollpage-field-6" className="block font-semibold text-slate-700 mb-1">OT Rate Multiplier</label>
                <input id="payrollpage-field-6" type="number" min="1" max="5" step="0.05" value={polOtMult} onChange={(e) => setPolOtMult(e.target.value)} className="w-full rounded border border-slate-300 bg-white px-3 py-2" />
              </div>
              <div>
                <label htmlFor="payrollpage-field-7" className="block font-semibold text-slate-700 mb-1">Unpaid Leave Deduction</label>
                <select id="payrollpage-field-7" value={polUnpaidBasis} onChange={(e) => setPolUnpaidBasis(e.target.value as 'gross_daily' | 'basic_daily')} className="w-full rounded border border-slate-300 bg-white px-2.5 py-2">
                  <option value="gross_daily">Gross Daily Rate</option>
                  <option value="basic_daily">Basic Daily Rate</option>
                </select>
              </div>
              <div>
                <label htmlFor="payrollpage-field-8" className="block font-semibold text-slate-700 mb-1">Absence Deduction</label>
                <select id="payrollpage-field-8" value={polAbsentBasis} onChange={(e) => setPolAbsentBasis(e.target.value as 'gross_daily' | 'basic_daily' | 'none')} className="w-full rounded border border-slate-300 bg-white px-2.5 py-2">
                  <option value="none">None</option>
                  <option value="gross_daily">Gross Daily Rate</option>
                  <option value="basic_daily">Basic Daily Rate</option>
                </select>
              </div>
              <label className="flex items-center gap-2 pt-4 font-semibold text-slate-700">
                <input type="checkbox" checked={polProrate} onChange={(e) => setPolProrate(e.target.checked)} className="rounded border-slate-300" />
                Prorate Mid-Month Joiners/Exits
              </label>
              <div className="sm:col-span-2 flex justify-end items-end">
                <button type="button" disabled={!polName.trim()} onClick={() => createPolicyMutation.mutate()} className="rounded bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50 cursor-pointer">Save Policy</button>
              </div>
            </div>
          )}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            {policiesQuery.data?.map((p) => (
              <div key={p.id} className="rounded border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="font-bold text-[#0C1744]">{p.name}</div>
                <div className="text-slate-600 mt-1 tabular-nums">
                  Basis: {p.daily_rate_basis === 'calendar_days' ? 'Calendar Days' : `Fixed ${p.fixed_days_divisor}d`} | OT: {p.overtime_rate_multiplier}x ({p.overtime_base} / {p.overtime_monthly_hours}h)
                </div>
                <div className="text-slate-600 mt-0.5">
                  Unpaid: {p.unpaid_leave_deduction_basis} | Absent: {p.absent_deduction_basis} | Mid-Month Proration: {p.prorate_mid_month ? 'Enabled' : 'Disabled'}
                </div>
                <div className="text-amber-700 mt-1">{p.is_confirmed_by_client ? 'Client Confirmed' : 'Pending Client Confirmation'}</div>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'my_payslips' && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          {!myPayslipsQuery.data?.length ? (
            <div className="p-10 text-center text-sm text-slate-500">
              {!user?.employee
                ? 'This login account is not linked to an employee profile. Ask an Admin to link your user to an employee record in Users & Access.'
                : 'No approved or finalized payslips exist for your employee profile yet. Ensure your Salary Structure is assigned and a payroll run covering your joining date has been calculated and approved or finalized.'}
            </div>
          ) : (
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Period</th>
                  <th className="px-4 py-3">Gross</th>
                  <th className="px-4 py-3">Deductions</th>
                  <th className="px-4 py-3">Net Salary</th>
                  <th className="px-4 py-3 text-right">PDF</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {myPayslipsQuery.data.map((p) => (
                  <tr key={p.id}>
                    <td className="px-4 py-3 font-semibold text-[#0C1744]">{p.payroll_run?.period_year}-{String(p.payroll_run?.period_month).padStart(2, '0')}</td>
                    <td className="px-4 py-3">{currency} {p.gross_salary}</td>
                    <td className="px-4 py-3">{currency} {p.total_deductions}</td>
                    <td className="px-4 py-3 font-bold">{currency} {p.net_salary}</td>
                    <td className="px-4 py-3 text-right space-x-3">
                      <button
                        type="button"
                        onClick={() => setInspectRecord({
                          record: p,
                          periodLabel: `${p.payroll_run?.period_year ?? ''}-${String(p.payroll_run?.period_month ?? '').padStart(2, '0')}`,
                        })}
                        className="inline-flex items-center gap-1 rounded border border-slate-300 px-2.5 py-1 text-xs font-semibold text-[#0C1744] hover:bg-slate-50 cursor-pointer"
                      >
                        <Eye className="h-3.5 w-3.5" /> Breakdown
                      </button>
                      <button type="button" onClick={() => void downloadBlob(`/payroll/records/${p.id}/payslip`, `payslip-${p.employee_code_snap}.pdf`)} className="inline-flex items-center gap-1 rounded bg-[#0C1744] px-3 py-1 text-xs font-semibold text-white cursor-pointer">
                        <Download className="h-3.5 w-3.5" /> Download PDF
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
        </div>
      )}

      {showCreateRun && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Create Payroll Run</h3>
            <select value={runType} onChange={(e) => setRunType(e.target.value as 'regular' | 'adjustment')} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="regular">Regular Monthly Run</option>
              <option value="adjustment">Adjustment Run</option>
            </select>
            {runType === 'adjustment' && (
              <select value={parentRunId} onChange={(e) => setParentRunId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                <option value="">Parent run (optional)...</option>
                {runsQuery.data?.map((r) => <option key={r.id} value={r.id}>Run #{r.id} ({r.period_year}-{r.period_month})</option>)}
              </select>
            )}
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label htmlFor="payrollpage-field-9" className="block text-xs font-semibold text-slate-700 mb-1">Year</label>
                <input id="payrollpage-field-9" type="number" value={year} onChange={(e) => handleYearChange(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="payrollpage-field-10" className="block text-xs font-semibold text-slate-700 mb-1">Month (1-12)</label>
                <input id="payrollpage-field-10" type="number" min="1" max="12" value={month} onChange={(e) => handleMonthChange(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div>
              <label htmlFor="payrollpage-field-11" className="block text-xs font-semibold text-slate-700 mb-1">Payroll Cutoff Date</label>
              <input id="payrollpage-field-11" type="date" value={cutoffDate} onChange={(e) => setCutoffDate(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <select value={policyId} onChange={(e) => setPolicyId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Select payroll policy...</option>
              {policiesQuery.data?.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowCreateRun(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!policyId} onClick={() => createRunMutation.mutate()} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">Create</button>
            </div>
          </div>
        </div>
      )}

      {inspectRecord && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-2xl rounded-xl bg-white p-6 shadow-xl space-y-4 text-sm max-h-[90vh] overflow-y-auto">
            <div className="flex items-start justify-between border-b border-slate-200 pb-3">
              <div>
                <h3 className="text-base font-bold text-[#0C1744]">Payslip Breakdown ({inspectRecord.periodLabel})</h3>
                <p className="text-xs text-slate-500">
                  {inspectRecord.record.employee_code_snap} - {inspectRecord.record.employee_name_snap} ({inspectRecord.record.department_name_snap} / {inspectRecord.record.designation_name_snap})
                </p>
              </div>
              <button type="button" onClick={() => setInspectRecord(null)} className="text-slate-600 hover:text-slate-700 cursor-pointer">
                <X className="h-5 w-5" />
              </button>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs bg-[#F4F6FA] p-3 rounded-lg border border-slate-200 tabular-nums">
              <div><span className="text-slate-500 block">Paid Days</span><strong>{inspectRecord.record.paid_days ?? '-'}</strong></div>
              <div><span className="text-slate-500 block">Unpaid Leave</span><strong>{inspectRecord.record.unpaid_leave_days ?? '0.00'}d</strong></div>
              <div><span className="text-slate-500 block">Absent Days</span><strong>{inspectRecord.record.absent_days ?? '0.00'}d</strong></div>
              <div><span className="text-slate-500 block">Overtime</span><strong>{inspectRecord.record.overtime_minutes ?? 0} mins</strong></div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
              <div className="rounded-lg border border-slate-200 overflow-hidden">
                <div className="bg-[#0C1744] text-white px-3 py-2 font-semibold">Earnings</div>
                <div className="divide-y divide-slate-100 tabular-nums">
                  {inspectRecord.record.lines?.filter((l) => l.line_type === 'earning').map((l) => (
                    <div key={l.id} className="flex justify-between px-3 py-2">
                      <span className="text-slate-700">{l.label}</span>
                      <span className="font-semibold">{currency} {l.amount}</span>
                    </div>
                  ))}
                  {!inspectRecord.record.lines?.some((l) => l.line_type === 'earning') && (
                    <div className="px-3 py-3 text-slate-600">No itemized earning lines.</div>
                  )}
                  <div className="flex justify-between px-3 py-2 bg-slate-50 font-bold text-[#0C1744]">
                    <span>Total Earnings</span>
                    <span>{currency} {inspectRecord.record.total_earnings}</span>
                  </div>
                </div>
              </div>

              <div className="rounded-lg border border-slate-200 overflow-hidden">
                <div className="bg-slate-700 text-white px-3 py-2 font-semibold">Deductions</div>
                <div className="divide-y divide-slate-100 tabular-nums">
                  {inspectRecord.record.lines?.filter((l) => l.line_type === 'deduction').map((l) => (
                    <div key={l.id} className="flex justify-between px-3 py-2">
                      <span className="text-slate-700">{l.label}</span>
                      <span className="font-semibold text-rose-700">{currency} {l.amount}</span>
                    </div>
                  ))}
                  {!inspectRecord.record.lines?.some((l) => l.line_type === 'deduction') && (
                    <div className="px-3 py-3 text-slate-600">No deductions in this period.</div>
                  )}
                  <div className="flex justify-between px-3 py-2 bg-slate-50 font-bold text-rose-700">
                    <span>Total Deductions</span>
                    <span>{currency} {inspectRecord.record.total_deductions}</span>
                  </div>
                </div>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#FF6800]/40 bg-[#FFF4EC] px-4 py-3">
              <div className="text-sm font-bold text-[#0C1744] tabular-nums">
                Net Salary Payable: {currency} {inspectRecord.record.net_salary}
              </div>
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => void downloadBlob(`/payroll/records/${inspectRecord.record.id}/payslip`, `payslip-${inspectRecord.record.employee_code_snap}.pdf`)}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#162666] cursor-pointer"
                >
                  <Download className="h-3.5 w-3.5" /> Download PDF
                </button>
                <button type="button" onClick={() => setInspectRecord(null)} className="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Close</button>
              </div>
            </div>
          </div>
        </div>
      )}
      <ConfirmDialog
        open={confirmDeleteRunId !== null}
        onClose={() => setConfirmDeleteRunId(null)}
        onConfirm={() => {
          if (confirmDeleteRunId !== null) {
            deleteRunMutation.mutate(confirmDeleteRunId);
            setConfirmDeleteRunId(null);
          }
        }}
        title="Delete Draft Payroll Run"
        description={
          confirmDeleteRunId !== null
            ? `Permanently delete draft payroll run #${confirmDeleteRunId}? Finalized or approved payroll runs cannot be deleted.`
            : ''
        }
        confirmLabel="Delete Draft Run"
        loading={deleteRunMutation.isPending}
      />
    </div>
  );
}
