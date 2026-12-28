import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Calculator, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type {
  EmployeeRecord,
  PaginatedResponse,
  SalesIncentiveRecordItem,
  SalesIncentiveRuleItem,
  SalesTargetItem,
} from '../types/hrms';

export function IncentivesPage() {
  const { currency, hasPermission } = useAuth();
  const canRecommend = hasPermission('incentives.recommend');
  const canVerify = hasPermission('incentives.verify');
  const canApprove = hasPermission('incentives.approve');
  const canEnterTargets = canRecommend || canVerify;
  const queryClient = useQueryClient();

  const [ruleName, setRuleName] = useState('');
  const [basis, setBasis] = useState('collected_revenue');
  const [minTarget, setMinTarget] = useState('50000');
  const [pct, setPct] = useState('2.0');

  const [targetEmpId, setTargetEmpId] = useState('');
  const [targetYear, setTargetYear] = useState('2026');
  const [targetMonth, setTargetMonth] = useState('12');
  const [targetGoal, setTargetGoal] = useState('');
  const [invoicedAmt, setInvoicedAmt] = useState('');
  const [collectedAmt, setCollectedAmt] = useState('');
  const [calcRuleMap, setCalcRuleMap] = useState<Record<number, string>>({});

  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const employeesQuery = useQuery({
    queryKey: ['employees-lookup'],
    queryFn: async () => (await api.get<PaginatedResponse<EmployeeRecord>>('/employees', { params: { per_page: 100 } })).data.data,
    enabled: canEnterTargets,
  });

  const rulesQuery = useQuery({
    queryKey: ['incentive-rules'],
    queryFn: async () => (await api.get<{ data: SalesIncentiveRuleItem[] }>('/incentives/rules')).data.data,
  });

  const targetsQuery = useQuery({
    queryKey: ['incentive-targets'],
    queryFn: async () => (await api.get<PaginatedResponse<SalesTargetItem>>('/incentives/targets')).data,
  });

  const recordsQuery = useQuery({
    queryKey: ['incentive-records'],
    queryFn: async () => (await api.get<PaginatedResponse<SalesIncentiveRecordItem>>('/incentives/records')).data,
  });

  const createRuleMutation = useMutation({
    mutationFn: async () => {
      await api.post('/incentives/rules', {
        name: ruleName,
        calculation_basis: basis,
        config_json: { min_target: Number(minTarget), commission_percent: Number(pct) },
        effective_from: '2026-01-01',
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['incentive-rules'] });
      setRuleName('');
      setErr(null);
      setMsg('Incentive rule saved.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to create rule.')),
  });

  const saveTargetMutation = useMutation({
    mutationFn: async () => {
      await api.post('/incentives/targets', {
        employee_id: Number(targetEmpId),
        period_year: Number(targetYear),
        period_month: Number(targetMonth),
        target_amount: Number(targetGoal),
        invoiced_amount: Number(invoicedAmt || 0),
        collected_amount: Number(collectedAmt || 0),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['incentive-targets'] });
      setTargetGoal('');
      setInvoicedAmt('');
      setCollectedAmt('');
      setErr(null);
      setMsg('Sales target & collection saved.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to save target.')),
  });

  const calcMutation = useMutation({
    mutationFn: async ({ targetId, ruleId }: { targetId: number; ruleId: number }) => {
      await api.post('/incentives/calculate', { sales_target_id: targetId, rule_id: ruleId });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['incentive-records'] });
      setMsg('Incentive calculated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Calculation failed.')),
  });

  const transitionMutation = useMutation({
    mutationFn: async ({ id, action }: { id: number; action: string }) => {
      await api.post(`/incentives/records/${id}/transition`, { action });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['incentive-records'] });
      setMsg('Incentive status updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to update incentive status.')),
  });

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-xl font-bold text-[#0C1744]">Freight Sales Incentives</h2>
        <p className="text-sm text-slate-500">Configurable commission rules, revenue targets, and Sales Mgr -&gt; Accountant -&gt; GM approval workflow.</p>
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

      {(canVerify || canApprove) && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
          <h3 className="text-sm font-bold text-[#0C1744]">Configure Incentive Rule</h3>
          <div className="flex flex-wrap gap-2 text-xs">
            <input value={ruleName} onChange={(e) => setRuleName(e.target.value)} placeholder="Rule Name" className="rounded border border-slate-300 px-3 py-2 flex-1 min-w-44" />
            <select value={basis} onChange={(e) => setBasis(e.target.value)} className="rounded border border-slate-300 bg-white px-3 py-2">
              <option value="collected_revenue">Collected Revenue</option>
              <option value="invoiced_revenue">Invoiced Revenue</option>
              <option value="milestone">Milestone Bonus</option>
            </select>
            <input type="number" value={minTarget} onChange={(e) => setMinTarget(e.target.value)} placeholder={`Min Target ${currency}`} className="w-32 rounded border border-slate-300 px-3 py-2" />
            <input type="number" step="0.1" value={pct} onChange={(e) => setPct(e.target.value)} placeholder="Rate %" className="w-24 rounded border border-slate-300 px-3 py-2" />
            <button type="button" disabled={!ruleName.trim()} onClick={() => createRuleMutation.mutate()} className="rounded bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">Add Rule</button>
          </div>
          <div className="flex flex-wrap gap-2 text-xs">
            {rulesQuery.data?.map((r) => (
              <span key={r.id} className="rounded border border-slate-200 bg-[#F4F6FA] px-2.5 py-1">
                <strong>{r.name}</strong> ({r.calculation_basis})
              </span>
            ))}
          </div>
        </div>
      )}

      {canEnterTargets && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <h3 className="text-sm font-bold text-[#0C1744]">Monthly Sales Targets &amp; Collections ({currency})</h3>
          <div className="grid grid-cols-1 sm:grid-cols-6 gap-2 text-xs">
            <select value={targetEmpId} onChange={(e) => setTargetEmpId(e.target.value)} className="sm:col-span-2 rounded border border-slate-300 bg-white px-2.5 py-2">
              <option value="">Sales Employee...</option>
              {employeesQuery.data?.map((e) => <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>)}
            </select>
            <div className="flex gap-1">
              <input type="number" value={targetYear} onChange={(e) => setTargetYear(e.target.value)} className="w-20 rounded border border-slate-300 px-2 py-2" />
              <input type="number" min="1" max="12" value={targetMonth} onChange={(e) => setTargetMonth(e.target.value)} className="w-16 rounded border border-slate-300 px-2 py-2" />
            </div>
            <input type="number" value={targetGoal} onChange={(e) => setTargetGoal(e.target.value)} placeholder={`Target ${currency}`} className="rounded border border-slate-300 px-2.5 py-2" />
            <input type="number" value={invoicedAmt} onChange={(e) => setInvoicedAmt(e.target.value)} placeholder={`Invoiced ${currency}`} className="rounded border border-slate-300 px-2.5 py-2" />
            <div className="flex gap-1">
              <input type="number" value={collectedAmt} onChange={(e) => setCollectedAmt(e.target.value)} placeholder="Collected" className="w-full rounded border border-slate-300 px-2.5 py-2" />
              <button type="button" disabled={!targetEmpId || !targetGoal} onClick={() => saveTargetMutation.mutate()} className="rounded bg-[#C2410C] px-3 py-2 font-semibold text-white disabled:opacity-50">Save</button>
            </div>
          </div>

          {targetsQuery.data?.data.length ? (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                  <tr>
                    <th className="px-3 py-2">Employee</th>
                    <th className="px-3 py-2">Period</th>
                    <th className="px-3 py-2">Target / Invoiced / Collected</th>
                    <th className="px-3 py-2 text-right">Calculate</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {targetsQuery.data.data.map((t) => (
                    <tr key={t.id}>
                      <td className="px-3 py-2 font-medium text-[#0C1744]">{t.employee?.full_name}</td>
                      <td className="px-3 py-2">{t.period_year}-{String(t.period_month).padStart(2, '0')}</td>
                      <td className="px-3 py-2">{t.target_amount} / {t.invoiced_amount} / <strong>{t.collected_amount}</strong></td>
                      <td className="px-3 py-2 text-right flex justify-end gap-1.5">
                        <select
                          value={calcRuleMap[t.id] ?? ''}
                          onChange={(e) => setCalcRuleMap((p) => ({ ...p, [t.id]: e.target.value }))}
                          className="rounded border border-slate-300 bg-white px-2 py-1"
                        >
                          <option value="">Rule...</option>
                          {rulesQuery.data?.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                        </select>
                        <button
                          type="button"
                          disabled={!calcRuleMap[t.id] || calcMutation.isPending}
                          onClick={() => calcMutation.mutate({ targetId: t.id, ruleId: Number(calcRuleMap[t.id]) })}
                          className="inline-flex items-center gap-1 rounded bg-[#0C1744] px-2.5 py-1 text-white font-semibold disabled:opacity-50"
                        >
                          <Calculator className="h-3 w-3" /> Calc
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : null}
        </div>
      )}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {!recordsQuery.data?.data.length ? (
          <div className="p-10 text-center text-sm text-slate-500">No sales incentive records calculated yet.</div>
        ) : (
          <div className="overflow-x-auto"><table className="w-full text-left text-sm">
            <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Sales Staff</th>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Eligible ({currency})</th>
                <th className="px-4 py-3">Incentive ({currency})</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Workflow</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 tabular-nums">
              {recordsQuery.data.data.map((r) => (
                <tr key={r.id}>
                  <td className="px-4 py-3 font-medium text-[#0C1744]">{r.employee?.full_name}</td>
                  <td className="px-4 py-3 text-xs">{r.period_year}-{String(r.period_month).padStart(2, '0')}</td>
                  <td className="px-4 py-3 text-xs">{r.eligible_amount}</td>
                  <td className="px-4 py-3 font-semibold">{r.approved_incentive ?? r.calculated_incentive}</td>
                  <td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize">{r.status}</span></td>
                  <td className="px-4 py-3 text-right space-x-2">
                    {canRecommend && r.status === 'draft' && (
                      <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'recommend' })} className="rounded bg-[#0C1744] px-2.5 py-1 text-xs font-semibold text-white">Recommend</button>
                    )}
                    {canVerify && r.status === 'recommended' && (
                      <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'verify' })} className="rounded bg-[#C2410C] px-2.5 py-1 text-xs font-semibold text-white">Verify</button>
                    )}
                    {canApprove && r.status === 'verified' && (
                      <button type="button" onClick={() => transitionMutation.mutate({ id: r.id, action: 'approve' })} className="rounded bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white">Approve</button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table></div>
        )}
      </div>
    </div>
  );
}
