import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Award, CheckCircle2, Plus, Send, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { AppraisalCycleItem, PaginatedResponse, PerformanceAppraisalItem } from '../types/hrms';

export function PerformancePage() {
  const { user, hasPermission } = useAuth();
  const canManage = hasPermission('appraisals.manage');
  const canReview = hasPermission('appraisals.review');
  const queryClient = useQueryClient();

  const [cycleName, setCycleName] = useState('');
  const [periodStart, setPeriodStart] = useState('2026-01-01');
  const [periodEnd, setPeriodEnd] = useState('2026-12-31');

  const [selfTarget, setSelfTarget] = useState<PerformanceAppraisalItem | null>(null);
  const [selfRating, setSelfRating] = useState('4');
  const [selfGoals, setSelfGoals] = useState('');
  const [selfComments, setSelfComments] = useState('');

  const [reviewTarget, setReviewTarget] = useState<PerformanceAppraisalItem | null>(null);
  const [mgrRating, setMgrRating] = useState('4');
  const [mgrFeedback, setMgrFeedback] = useState('');

  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const cyclesQuery = useQuery({
    queryKey: ['appraisal-cycles'],
    queryFn: async () => (await api.get<{ data: AppraisalCycleItem[] }>('/appraisals/cycles')).data.data,
  });

  const appraisalsQuery = useQuery({
    queryKey: ['appraisals'],
    queryFn: async () => (await api.get<PaginatedResponse<PerformanceAppraisalItem>>('/appraisals')).data,
  });

  const createCycleMutation = useMutation({
    mutationFn: async () => {
      await api.post('/appraisals/cycles', {
        name: cycleName,
        period_start: periodStart,
        period_end: periodEnd,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['appraisal-cycles'] });
      setCycleName('');
      setErr(null);
      setMsg('Appraisal cycle created.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to create cycle.')),
  });

  const initializeMutation = useMutation({
    mutationFn: async (cycleId: number) => {
      const res = await api.post<{ data: { created: number } }>(`/appraisals/cycles/${cycleId}/initialize`);
      return res.data.data;
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['appraisal-cycles'] });
      await queryClient.invalidateQueries({ queryKey: ['appraisals'] });
      setErr(null);
      setMsg(`Initialized ${res.created} appraisal record(s) for active staff.`);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Initialization failed.')),
  });

  const selfSubmitMutation = useMutation({
    mutationFn: async () => {
      if (!selfTarget) return;
      await api.post(`/appraisals/${selfTarget.id}/self-submit`, {
        self_rating: Number(selfRating),
        goals_summary: selfGoals || null,
        self_comments: selfComments,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['appraisals'] });
      setSelfTarget(null);
      setSelfComments('');
      setErr(null);
      setMsg('Self-assessment submitted.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to submit self-assessment.')),
  });

  const reviewMutation = useMutation({
    mutationFn: async () => {
      if (!reviewTarget) return;
      await api.post(`/appraisals/${reviewTarget.id}/manager-review`, {
        manager_rating: Number(mgrRating),
        manager_feedback: mgrFeedback,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['appraisals'] });
      setReviewTarget(null);
      setMgrFeedback('');
      setErr(null);
      setMsg('Manager appraisal review completed.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to save review.')),
  });

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-xl font-bold text-[#0C1744]">Performance Appraisals</h2>
        <p className="text-sm text-slate-500">Appraisal cycles, employee self-reviews, and manager performance ratings.</p>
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

      {canManage && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <h3 className="text-sm font-bold text-[#0C1744]">Appraisal Cycles</h3>
          <div className="flex flex-wrap gap-2 text-xs">
            <input value={cycleName} onChange={(e) => setCycleName(e.target.value)} placeholder="Cycle Name (e.g. FY 2026 Annual Review)" className="flex-1 min-w-48 rounded border border-slate-300 px-3 py-2" />
            <input type="date" value={periodStart} onChange={(e) => setPeriodStart(e.target.value)} className="rounded border border-slate-300 px-3 py-2" />
            <input type="date" value={periodEnd} onChange={(e) => setPeriodEnd(e.target.value)} className="rounded border border-slate-300 px-3 py-2" />
            <button type="button" disabled={!cycleName.trim()} onClick={() => createCycleMutation.mutate()} className="inline-flex items-center gap-1 rounded bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50 cursor-pointer">
              <Plus className="h-3.5 w-3.5" /> Create Cycle
            </button>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            {cyclesQuery.data?.map((c) => (
              <div key={c.id} className="flex items-center justify-between rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                <div>
                  <div className="font-bold text-[#0C1744]">{c.name}</div>
                  <div className="text-slate-500 tabular-nums">{c.period_start.slice(0, 10)} to {c.period_end.slice(0, 10)} | {c.appraisals_count ?? 0} appraisals</div>
                </div>
                {c.status === 'active' && (
                  <button type="button" onClick={() => initializeMutation.mutate(c.id)} className="rounded bg-[#0C1744] px-3 py-1.5 font-semibold text-white cursor-pointer">
                    Assign Active Staff
                  </button>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div className="overflow-x-auto"><table className="w-full text-left text-xs">
          <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
            <tr>
              <th className="px-4 py-3">Employee</th>
              <th className="px-4 py-3">Cycle</th>
              <th className="px-4 py-3">Self Rating</th>
              <th className="px-4 py-3">Manager Rating</th>
              <th className="px-4 py-3">Score</th>
              <th className="px-4 py-3">Status</th>
              <th className="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100 tabular-nums">
            {appraisalsQuery.data?.data.map((a) => (
              <tr key={a.id}>
                <td className="px-4 py-3 font-medium text-[#0C1744]">
                  {a.employee?.employee_code} - {a.employee?.full_name}
                </td>
                <td className="px-4 py-3">{a.cycle?.name}</td>
                <td className="px-4 py-3">{a.self_rating ? `${a.self_rating}/5` : '-'}</td>
                <td className="px-4 py-3">{a.manager_rating ? `${a.manager_rating}/5` : '-'}</td>
                <td className="px-4 py-3 font-bold text-[#0C1744]">{a.overall_score ?? '-'}</td>
                <td className="px-4 py-3 capitalize">{a.status.replace('_', ' ')}</td>
                <td className="px-4 py-3 text-right space-x-2">
                  {a.status !== 'completed' && (user?.employee?.id === a.employee_id || canManage) && (
                    <button
                      type="button"
                      onClick={() => {
                        setSelfTarget(a);
                        setSelfGoals(a.goals_summary ?? '');
                      }}
                      className="inline-flex items-center gap-1 rounded border border-slate-300 px-2.5 py-1 font-semibold text-[#0C1744] cursor-pointer"
                    >
                      <Send className="h-3 w-3" /> Self-Review
                    </button>
                  )}
                  {canReview && a.status !== 'completed' && (
                    <button
                      type="button"
                      onClick={() => setReviewTarget(a)}
                      className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white cursor-pointer"
                    >
                      <CheckCircle2 className="h-3 w-3" /> Manager Review
                    </button>
                  )}
                  {a.status === 'completed' && (
                    <span className="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                      <Award className="h-3.5 w-3.5" /> Finalized
                    </span>
                  )}
                </td>
              </tr>
            ))}
            {!appraisalsQuery.data?.data.length && (
              <tr><td colSpan={7} className="p-8 text-center text-slate-500">No performance appraisals assigned yet.</td></tr>
            )}
          </tbody>
        </table></div>
      </div>

      {selfTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Self-Assessment ({selfTarget.employee?.full_name})</h3>
            <div>
              <label htmlFor="performancepage-field-1" className="block text-xs font-semibold text-slate-700 mb-1">Self Rating (1 to 5)</label>
              <select id="performancepage-field-1" value={selfRating} onChange={(e) => setSelfRating(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                <option value="5">5 - Exceptional</option>
                <option value="4">4 - Exceeds Expectations</option>
                <option value="3">3 - Meets Expectations</option>
                <option value="2">2 - Needs Improvement</option>
                <option value="1">1 - Unsatisfactory</option>
              </select>
            </div>
            <textarea rows={2} value={selfGoals} onChange={(e) => setSelfGoals(e.target.value)} placeholder="Goals summary" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <textarea rows={3} value={selfComments} onChange={(e) => setSelfComments(e.target.value)} placeholder="Key achievements and comments" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setSelfTarget(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!selfComments.trim()} onClick={() => selfSubmitMutation.mutate()} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">Submit</button>
            </div>
          </div>
        </div>
      )}

      {reviewTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Manager Review ({reviewTarget.employee?.full_name})</h3>
            {reviewTarget.self_comments && (
              <div className="rounded bg-[#F4F6FA] border border-slate-200 p-3 text-xs text-slate-600">
                <strong>Self Review ({reviewTarget.self_rating}/5):</strong> {reviewTarget.self_comments}
              </div>
            )}
            <div>
              <label htmlFor="performancepage-field-2" className="block text-xs font-semibold text-slate-700 mb-1">Manager Rating (1 to 5)</label>
              <select id="performancepage-field-2" value={mgrRating} onChange={(e) => setMgrRating(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                <option value="5">5 - Exceptional</option>
                <option value="4">4 - Exceeds Expectations</option>
                <option value="3">3 - Meets Expectations</option>
                <option value="2">2 - Needs Improvement</option>
                <option value="1">1 - Unsatisfactory</option>
              </select>
            </div>
            <textarea rows={3} value={mgrFeedback} onChange={(e) => setMgrFeedback(e.target.value)} placeholder="Manager feedback and next-period goals" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setReviewTarget(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!mgrFeedback.trim()} onClick={() => reviewMutation.mutate()} className="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white disabled:opacity-50">Complete Appraisal</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
