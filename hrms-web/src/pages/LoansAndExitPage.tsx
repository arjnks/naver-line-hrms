import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Calendar, Download, PackageCheck, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { EosPolicyItem, LoanItem, PaginatedResponse, ResignationItem } from '../types/hrms';

type Tab = 'loans' | 'exits' | 'eos_policies';

export function LoansAndExitPage() {
  const { currency, hasPermission } = useAuth();
  const canRecommendLoan = hasPermission('loans.recommend');
  const canApproveLoan = hasPermission('loans.approve');
  const canProcessLoan = hasPermission('loans.process');
  const canPrepExit = hasPermission('settlement.prepare');
  const canVerifyExit = hasPermission('settlement.verify');
  const canApproveExit = hasPermission('settlement.approve');
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<Tab>('loans');
  const [scheduleLoan, setScheduleLoan] = useState<LoanItem | null>(null);

  const [showLoanModal, setShowLoanModal] = useState(false);
  const [reqType, setReqType] = useState<'loan' | 'salary_advance'>('loan');
  const [reqAmount, setReqAmount] = useState('');
  const [reqMonths, setReqMonths] = useState('3');
  const [reqReason, setReqReason] = useState('');

  const [showResignModal, setShowResignModal] = useState(false);
  const [lwd, setLwd] = useState('');
  const [resignReason, setResignReason] = useState('');

  const [assetTargetId, setAssetTargetId] = useState<number | null>(null);
  const [assetName, setAssetName] = useState('');

  const [prepTargetId, setPrepTargetId] = useState<number | null>(null);
  const [eosPolicyId, setEosPolicyId] = useState('');
  const [pendingSalary, setPendingSalary] = useState('0');
  const [unpaidSalary, setUnpaidSalary] = useState('0');
  const [leaveBasis, setLeaveBasis] = useState<'basic_salary' | 'gross_salary'>('basic_salary');
  const [otherAdj, setOtherAdj] = useState('0');

  const [eosName, setEosName] = useState('');
  const [eosTier1Days, setEosTier1Days] = useState('21');
  const [eosTier2Days, setEosTier2Days] = useState('30');

  const [err, setErr] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);

  const loansQuery = useQuery({
    queryKey: ['loans'],
    queryFn: async () => (await api.get<PaginatedResponse<LoanItem>>('/loans')).data,
    enabled: tab === 'loans',
  });

  const resignationsQuery = useQuery({
    queryKey: ['resignations'],
    queryFn: async () => (await api.get<PaginatedResponse<ResignationItem>>('/resignations')).data,
    enabled: tab === 'exits',
  });

  const eosPoliciesQuery = useQuery({
    queryKey: ['eos-policies'],
    queryFn: async () => (await api.get<{ data: EosPolicyItem[] }>('/settlements/eos-policies')).data.data,
    enabled: (canPrepExit || canVerifyExit || canApproveExit),
  });

  const requestLoanMutation = useMutation({
    mutationFn: async () => {
      await api.post('/loans', {
        request_type: reqType,
        requested_amount: Number(reqAmount),
        repayment_months: reqType === 'salary_advance' ? 1 : Number(reqMonths),
        reason: reqReason,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['loans'] });
      setShowLoanModal(false);
      setReqAmount('');
      setReqReason('');
      setMsg('Loan/advance request submitted.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Request failed.')),
  });

  const loanTransitionMutation = useMutation({
    mutationFn: async ({ id, action }: { id: number; action: string }) => {
      await api.post(`/loans/${id}/transition`, { action });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['loans'] });
      setMsg('Loan status updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Action failed.')),
  });

  const resignMutation = useMutation({
    mutationFn: async () => {
      await api.post('/resignations', { last_working_day: lwd, reason: resignReason });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['resignations'] });
      setShowResignModal(false);
      setMsg('Resignation submitted.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to submit resignation.')),
  });

  const settlementActionMutation = useMutation({
    mutationFn: async ({ url, method = 'post', body }: { url: string; method?: 'post' | 'patch'; body?: Record<string, unknown> }) => {
      if (method === 'patch') {
        await api.patch(url, body);
      } else {
        await api.post(url, body);
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['resignations'] });
      setAssetTargetId(null);
      setAssetName('');
      setPrepTargetId(null);
      setMsg('Exit workflow updated.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Exit update failed.')),
  });

  const createEosMutation = useMutation({
    mutationFn: async () => {
      await api.post('/settlements/eos-policies', {
        name: eosName,
        min_service_years: 1,
        first_tier_years: 5,
        first_tier_days_per_year: Number(eosTier1Days),
        subsequent_days_per_year: Number(eosTier2Days),
        daily_divisor: 30,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['eos-policies'] });
      setEosName('');
      setMsg('EOS policy saved (pending client confirmation).');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to save EOS policy.')),
  });

  const downloadSettlementPdf = async (settlementId: number) => {
    try {
      const res = await api.get(`/final-settlements/${settlementId}/pdf`, { responseType: 'blob' });
      const url = URL.createObjectURL(res.data as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `final-settlement-${settlementId}.pdf`;
      a.click();
      URL.revokeObjectURL(url);
    } catch (e) {
      setErr(extractErrorMessage(e, 'PDF download failed.'));
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Loans, Advances &amp; Exit Settlement</h2>
          <p className="text-sm text-slate-500">Monthly instalment payroll deductions, asset clearance, and configurable EOS settlements.</p>
        </div>
        <div className="flex gap-2">
          <button type="button" onClick={() => setShowLoanModal(true)} className="inline-flex items-center gap-1.5 rounded-lg bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">
            <Plus className="h-3.5 w-3.5" /> Request Loan / Advance
          </button>
          <button type="button" onClick={() => setShowResignModal(true)} className="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-[#0C1744] cursor-pointer">
            Submit Resignation
          </button>
        </div>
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
        <button type="button" onClick={() => setTab('loans')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'loans' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Loans &amp; Advances</button>
        <button type="button" onClick={() => setTab('exits')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'exits' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Resignations &amp; Final Settlement</button>
        {(canVerifyExit || canApproveExit) && (
          <button type="button" onClick={() => setTab('eos_policies')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'eos_policies' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>EOS Policies</button>
        )}
      </div>

      {tab === 'loans' && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          {!loansQuery.data?.data.length ? (
            <div className="p-10 text-center text-sm text-slate-500">No loan or advance requests found.</div>
          ) : (
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee &amp; Type</th>
                  <th className="px-4 py-3">Amount ({currency})</th>
                  <th className="px-4 py-3">Outstanding</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Workflow &amp; Schedule</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {loansQuery.data.data.map((l) => (
                  <tr key={l.id}>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-[#0C1744]">{l.employee?.full_name}</div>
                      <div className="text-xs text-slate-500 uppercase">{l.request_type.replace('_', ' ')} ({l.repayment_months}m)</div>
                    </td>
                    <td className="px-4 py-3 text-xs">{l.approved_amount ?? l.requested_amount}</td>
                    <td className="px-4 py-3 font-semibold">{l.outstanding_balance}</td>
                    <td className="px-4 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize">{l.status}</span></td>
                    <td className="px-4 py-3 text-right space-x-1.5">
                      {l.schedules && l.schedules.length > 0 && (
                        <button type="button" onClick={() => setScheduleLoan(l)} className="inline-flex items-center gap-1 rounded border border-slate-300 px-2.5 py-1 text-xs font-medium cursor-pointer">
                          <Calendar className="h-3 w-3" /> Schedule
                        </button>
                      )}
                      {canRecommendLoan && l.status === 'pending' && (
                        <button type="button" onClick={() => loanTransitionMutation.mutate({ id: l.id, action: 'recommend' })} className="rounded bg-[#0C1744] px-2.5 py-1 text-xs font-semibold text-white">Recommend</button>
                      )}
                      {canApproveLoan && (l.status === 'pending' || l.status === 'recommended') && (
                        <button type="button" onClick={() => loanTransitionMutation.mutate({ id: l.id, action: 'approve' })} className="rounded bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white">Approve</button>
                      )}
                      {canProcessLoan && l.status === 'approved' && (
                        <button type="button" onClick={() => loanTransitionMutation.mutate({ id: l.id, action: 'disburse' })} className="rounded bg-[#C2410C] px-2.5 py-1 text-xs font-semibold text-white">Disburse &amp; Schedule</button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
        </div>
      )}

      {tab === 'exits' && (
        <div className="space-y-4">
          {!resignationsQuery.data?.data.length ? (
            <div className="rounded-xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">No resignation or exit records.</div>
          ) : (
            resignationsQuery.data.data.map((r) => (
              <div key={r.id} className="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h3 className="text-base font-bold text-[#0C1744]">{r.employee?.full_name} ({r.exit_type})</h3>
                    <p className="text-xs text-slate-500 tabular-nums">LWD: {r.last_working_day.slice(0, 10)} | Status: {r.status}</p>
                  </div>
                  <div className="flex flex-wrap gap-2">
                    {canPrepExit && r.status === 'submitted' && (
                      <button type="button" onClick={() => settlementActionMutation.mutate({ url: `/resignations/${r.id}/approve` })} className="rounded bg-[#0C1744] px-3 py-1.5 text-xs font-semibold text-white">Approve Resignation</button>
                    )}
                    {canPrepExit && r.status !== 'completed' && (
                      <button type="button" onClick={() => setAssetTargetId(r.id)} className="inline-flex items-center gap-1 rounded border border-slate-300 px-3 py-1.5 text-xs font-semibold text-[#0C1744]">
                        <PackageCheck className="h-3.5 w-3.5" /> + Asset
                      </button>
                    )}
                    {canPrepExit && (!r.final_settlement || r.final_settlement.status === 'draft') && (
                      <button type="button" onClick={() => setPrepTargetId(r.id)} className="rounded bg-[#C2410C] px-3 py-1.5 text-xs font-semibold text-white">
                        {r.final_settlement ? 'Recalculate Settlement' : 'Prepare Settlement'}
                      </button>
                    )}
                  </div>
                </div>

                {r.asset_clearances && r.asset_clearances.length > 0 && (
                  <div className="space-y-1.5 border-t border-slate-100 pt-2">
                    <p className="text-xs font-semibold text-slate-500">Company Asset Clearances</p>
                    <div className="flex flex-wrap gap-2">
                      {r.asset_clearances.map((a) => (
                        <div key={a.id} className="flex items-center gap-2 rounded border border-slate-200 bg-[#F4F6FA] px-2.5 py-1 text-xs">
                          <span>{a.asset_name} ({a.status})</span>
                          {(canPrepExit || canVerifyExit) && a.status === 'pending' && (
                            <button
                              type="button"
                              onClick={() => settlementActionMutation.mutate({ url: `/asset-clearances/${a.id}`, method: 'patch', body: { status: 'cleared' } })}
                              className="rounded bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white"
                            >
                              Mark Cleared
                            </button>
                          )}
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                {r.final_settlement && (
                  <div className="rounded-lg bg-[#F4F6FA] border border-slate-200 p-3 flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                    <div>
                      <strong>Settlement #{r.final_settlement.id}:</strong> Net {currency} {r.final_settlement.net_settlement_amount}
                      {' '}| Gratuity: {r.final_settlement.gratuity_amount} | Loan Clear: {r.final_settlement.loan_deduction_amount} ({r.final_settlement.status})
                    </div>
                    <div className="flex gap-2">
                      {canVerifyExit && r.final_settlement.status === 'draft' && (
                        <button type="button" onClick={() => settlementActionMutation.mutate({ url: `/final-settlements/${r.final_settlement?.id}/transition`, body: { action: 'verify' } })} className="rounded bg-[#0C1744] px-2.5 py-1 font-semibold text-white">Verify</button>
                      )}
                      {canApproveExit && (r.final_settlement.status === 'draft' || r.final_settlement.status === 'verified') && (
                        <button type="button" onClick={() => settlementActionMutation.mutate({ url: `/final-settlements/${r.final_settlement?.id}/transition`, body: { action: 'approve' } })} className="rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white">Approve Exit</button>
                      )}
                      <button type="button" onClick={() => void downloadSettlementPdf(r.final_settlement!.id)} className="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-2.5 py-1 font-semibold text-[#0C1744]">
                        <Download className="h-3.5 w-3.5" /> PDF
                      </button>
                    </div>
                  </div>
                )}
              </div>
            ))
          )}
        </div>
      )}

      {tab === 'eos_policies' && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <div className="flex flex-wrap gap-2 text-xs">
            <input value={eosName} onChange={(e) => setEosName(e.target.value)} placeholder="EOS Policy Name" className="rounded border border-slate-300 px-3 py-2 flex-1 min-w-44" />
            <input type="number" value={eosTier1Days} onChange={(e) => setEosTier1Days(e.target.value)} placeholder="Tier 1 Days/Yr" className="w-28 rounded border border-slate-300 px-3 py-2" />
            <input type="number" value={eosTier2Days} onChange={(e) => setEosTier2Days(e.target.value)} placeholder="Tier 2 Days/Yr" className="w-28 rounded border border-slate-300 px-3 py-2" />
            <button type="button" disabled={!eosName.trim()} onClick={() => createEosMutation.mutate()} className="rounded bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">Save EOS Policy</button>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            {eosPoliciesQuery.data?.map((p) => (
              <div key={p.id} className="rounded border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="font-bold text-[#0C1744]">{p.name}</div>
                <div className="text-slate-600 mt-1 tabular-nums">
                  Min: {p.min_service_years}y | First {p.first_tier_years}y: {p.first_tier_days_per_year}d/yr | After: {p.subsequent_days_per_year}d/yr
                </div>
                <div className="text-amber-700 mt-1">{p.is_confirmed_by_client ? 'Client Confirmed' : 'Pending Client Confirmation'}</div>
              </div>
            ))}
          </div>
        </div>
      )}

      {scheduleLoan && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-xs">
            <div className="flex justify-between items-center">
              <h3 className="text-base font-bold text-[#0C1744]">Repayment Schedule - Loan #{scheduleLoan.id}</h3>
              <button type="button" onClick={() => setScheduleLoan(null)}><X className="h-4 w-4" /></button>
            </div>
            <div className="max-h-72 overflow-y-auto divide-y divide-slate-100">
              {scheduleLoan.schedules?.map((s) => (
                <div key={s.id} className="py-2 flex justify-between tabular-nums">
                  <span>#{s.instalment_number} ({s.due_year}-{String(s.due_month).padStart(2, '0')})</span>
                  <span>{currency} {s.scheduled_amount} ({s.status})</span>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {assetTargetId !== null && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Add Company Asset Clearance</h3>
            <input value={assetName} onChange={(e) => setAssetName(e.target.value)} placeholder="Asset Name (e.g. Company Laptop / Vehicle Key)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setAssetTargetId(null)} className="rounded-lg border border-slate-300 px-3 py-2">Cancel</button>
              <button
                type="button"
                disabled={!assetName.trim()}
                onClick={() => settlementActionMutation.mutate({ url: `/resignations/${assetTargetId}/assets`, body: { asset_name: assetName } })}
                className="rounded-lg bg-[#0C1744] px-3 py-2 font-semibold text-white disabled:opacity-50"
              >
                Add Asset
              </button>
            </div>
          </div>
        </div>
      )}

      {prepTargetId !== null && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Prepare Final Settlement ({currency})</h3>
            <select value={eosPolicyId} onChange={(e) => setEosPolicyId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">No EOS Policy (Manual / Zero Gratuity)</option>
              {eosPoliciesQuery.data?.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label htmlFor="loansandexitpage-field-1" className="text-xs text-slate-600">Pending Salary</label>
                <input id="loansandexitpage-field-1" type="number" min="0" value={pendingSalary} onChange={(e) => setPendingSalary(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="loansandexitpage-field-2" className="text-xs text-slate-600">Unpaid Salary</label>
                <input id="loansandexitpage-field-2" type="number" min="0" value={unpaidSalary} onChange={(e) => setUnpaidSalary(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label htmlFor="loansandexitpage-field-3" className="text-xs text-slate-600">Leave Encash Basis</label>
                <select id="loansandexitpage-field-3" value={leaveBasis} onChange={(e) => setLeaveBasis(e.target.value as 'basic_salary' | 'gross_salary')} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  <option value="basic_salary">Basic Salary</option>
                  <option value="gross_salary">Gross Salary</option>
                </select>
              </div>
              <div>
                <label htmlFor="loansandexitpage-field-4" className="text-xs text-slate-600">Other Adjustments (+/-)</label>
                <input id="loansandexitpage-field-4" type="number" value={otherAdj} onChange={(e) => setOtherAdj(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setPrepTargetId(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button
                type="button"
                onClick={() =>
                  settlementActionMutation.mutate({
                    url: `/resignations/${prepTargetId}/settlement`,
                    body: {
                      eos_policy_id: eosPolicyId ? Number(eosPolicyId) : null,
                      pending_salary_amount: Number(pendingSalary || 0),
                      unpaid_salary_amount: Number(unpaidSalary || 0),
                      leave_encashment_basis: leaveBasis,
                      other_adjustments: Number(otherAdj || 0),
                    },
                  })
                }
                className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white"
              >
                Calculate Settlement
              </button>
            </div>
          </div>
        </div>
      )}

      {showLoanModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Request Loan / Salary Advance</h3>
            <select value={reqType} onChange={(e) => setReqType(e.target.value as 'loan' | 'salary_advance')} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="loan">Employee Loan</option>
              <option value="salary_advance">Salary Advance (1 month)</option>
            </select>
            <input type="number" min="1" value={reqAmount} onChange={(e) => setReqAmount(e.target.value)} placeholder={`Requested Amount (${currency})`} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            {reqType === 'loan' && (
              <input type="number" min="1" max="60" value={reqMonths} onChange={(e) => setReqMonths(e.target.value)} placeholder="Repayment Months" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            )}
            <textarea value={reqReason} onChange={(e) => setReqReason(e.target.value)} rows={2} placeholder="Reason..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowLoanModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!reqAmount || reqReason.length < 3} onClick={() => requestLoanMutation.mutate()} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">Submit</button>
            </div>
          </div>
        </div>
      )}

      {showResignModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Submit Resignation</h3>
            <div>
              <label htmlFor="loansandexitpage-field-5" className="block text-xs font-semibold text-slate-600">Proposed Last Working Day</label>
              <input id="loansandexitpage-field-5" type="date" value={lwd} onChange={(e) => setLwd(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <textarea value={resignReason} onChange={(e) => setResignReason(e.target.value)} rows={2} placeholder="Reason..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowResignModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!lwd || resignReason.length < 3} onClick={() => resignMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">Submit</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
