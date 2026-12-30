import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Briefcase, Plus, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type {
  DepartmentItem,
  DesignationItem,
  JobCandidateItem,
  JobOpeningItem,
  PaginatedResponse,
} from '../types/hrms';

const STAGES: Array<JobCandidateItem['stage']> = ['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'];

export function RecruitmentPage() {
  const { currency, hasPermission } = useAuth();
  const canManage = hasPermission('recruitment.manage');
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<'openings' | 'candidates'>('openings');
  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const [showOpeningModal, setShowOpeningModal] = useState(false);
  const [opCode, setOpCode] = useState('');
  const [opTitle, setOpTitle] = useState('');
  const [opDeptId, setOpDeptId] = useState('');
  const [opDesigId, setOpDesigId] = useState('');
  const [opHeadcount, setOpHeadcount] = useState('1');
  const [opDesc, setOpDesc] = useState('');

  const [showCandModal, setShowCandModal] = useState(false);
  const [candOpeningId, setCandOpeningId] = useState('');
  const [candName, setCandName] = useState('');
  const [candEmail, setCandEmail] = useState('');
  const [candPhone, setCandPhone] = useState('');
  const [candSalary, setCandSalary] = useState('');
  const [candNotes, setCandNotes] = useState('');

  const [hireTarget, setHireTarget] = useState<JobCandidateItem | null>(null);
  const [hireEmpCode, setHireEmpCode] = useState('');
  const [hireJoinDate, setHireJoinDate] = useState('');

  const openingsQuery = useQuery({
    queryKey: ['recruitment-openings'],
    queryFn: async () => (await api.get<{ data: JobOpeningItem[] }>('/recruitment/openings')).data.data,
  });

  const candidatesQuery = useQuery({
    queryKey: ['recruitment-candidates'],
    queryFn: async () => (await api.get<PaginatedResponse<JobCandidateItem>>('/recruitment/candidates')).data,
  });

  const deptsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await api.get<{ data: DepartmentItem[] }>('/departments')).data.data,
  });

  const desigsQuery = useQuery({
    queryKey: ['designations'],
    queryFn: async () => (await api.get<{ data: DesignationItem[] }>('/designations')).data.data,
  });

  const createOpeningMutation = useMutation({
    mutationFn: async () => {
      await api.post('/recruitment/openings', {
        code: opCode,
        title: opTitle,
        department_id: Number(opDeptId),
        designation_id: opDesigId ? Number(opDesigId) : null,
        headcount: Number(opHeadcount),
        description: opDesc || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['recruitment-openings'] });
      setShowOpeningModal(false);
      setOpCode('');
      setOpTitle('');
      setOpDesc('');
      setErr(null);
      setMsg('Job opening created.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to create opening.')),
  });

  const updateOpeningStatus = useMutation({
    mutationFn: async ({ id, status }: { id: number; status: 'open' | 'on_hold' | 'closed' }) => {
      await api.patch(`/recruitment/openings/${id}`, { status });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['recruitment-openings'] });
    },
  });

  const createCandidateMutation = useMutation({
    mutationFn: async () => {
      await api.post('/recruitment/candidates', {
        job_opening_id: Number(candOpeningId),
        full_name: candName,
        email: candEmail || null,
        phone: candPhone || null,
        expected_salary_aed: candSalary ? Number(candSalary) : null,
        interview_notes: candNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['recruitment-candidates'] });
      await queryClient.invalidateQueries({ queryKey: ['recruitment-openings'] });
      setShowCandModal(false);
      setCandName('');
      setCandEmail('');
      setCandPhone('');
      setCandSalary('');
      setCandNotes('');
      setErr(null);
      setMsg('Candidate added to pipeline.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to add candidate.')),
  });

  const stageMutation = useMutation({
    mutationFn: async ({ id, stage }: { id: number; stage: JobCandidateItem['stage'] }) => {
      await api.patch(`/recruitment/candidates/${id}`, { stage });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['recruitment-candidates'] });
      setErr(null);
      setMsg('Candidate stage updated.');
    },
  });

  const hireMutation = useMutation({
    mutationFn: async () => {
      if (!hireTarget) return;
      await api.post(`/recruitment/candidates/${hireTarget.id}/hire`, {
        employee_code: hireEmpCode,
        date_of_joining: hireJoinDate,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['recruitment-candidates'] });
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setHireTarget(null);
      setHireEmpCode('');
      setHireJoinDate('');
      setErr(null);
      setMsg('Candidate hired and onboarded to Employees.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to onboard candidate.')),
  });

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Recruitment &amp; Applicant Tracking</h2>
          <p className="text-sm text-slate-500">Manage job requisitions, interview stages, and convert hires into employee records.</p>
        </div>
        {canManage && (
          <div className="flex gap-2">
            <button type="button" onClick={() => { setErr(null); setShowOpeningModal(true); }} className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">
              <Plus className="h-4 w-4" /> New Opening
            </button>
            <button type="button" onClick={() => { setErr(null); setShowCandModal(true); }} className="inline-flex items-center gap-1.5 rounded-lg bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">
              <UserPlus className="h-4 w-4" /> Add Candidate
            </button>
          </div>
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
        <button type="button" onClick={() => setTab('openings')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'openings' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Job Openings</button>
        <button type="button" onClick={() => setTab('candidates')} className={`px-4 py-2.5 text-sm font-semibold border-b-2 cursor-pointer ${tab === 'candidates' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600'}`}>Candidate Pipeline</button>
      </div>

      {tab === 'openings' && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {openingsQuery.data?.map((op) => (
            <div key={op.id} className="rounded-xl border border-slate-200 bg-white p-5 space-y-2 text-xs">
              <div className="flex items-start justify-between">
                <div>
                  <span className="font-mono text-xs font-semibold text-[#B94800]">{op.code}</span>
                  <h3 className="text-sm font-bold text-[#0C1744] flex items-center gap-1.5">
                    <Briefcase className="h-4 w-4 text-[#0C1744]" /> {op.title}
                  </h3>
                  <div className="text-slate-500 mt-0.5">{op.department?.name} {op.designation ? `- ${op.designation.title}` : ''}</div>
                </div>
                {canManage ? (
                  <select
                    value={op.status}
                    onChange={(e) => updateOpeningStatus.mutate({ id: op.id, status: e.target.value as 'open' | 'on_hold' | 'closed' })}
                    className="rounded border border-slate-300 bg-white px-2 py-1 text-xs capitalize"
                  >
                    <option value="open">Open</option>
                    <option value="on_hold">On Hold</option>
                    <option value="closed">Closed</option>
                  </select>
                ) : (
                  <span className="rounded-full bg-slate-100 px-2.5 py-0.5 capitalize font-semibold">{op.status.replace('_', ' ')}</span>
                )}
              </div>
              {op.description && <p className="text-slate-600">{op.description}</p>}
              <div className="pt-2 border-t border-slate-100 flex justify-between text-slate-500 tabular-nums">
                <span>Headcount: {op.headcount} ({op.employment_type})</span>
                <span>Candidates: {op.candidates_count ?? 0}</span>
              </div>
            </div>
          ))}
          {!openingsQuery.data?.length && (
            <div className="col-span-full rounded-xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">No job openings created yet.</div>
          )}
        </div>
      )}

      {tab === 'candidates' && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          <div className="overflow-x-auto"><table className="w-full text-left text-xs">
            <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Candidate</th>
                <th className="px-4 py-3">Opening</th>
                <th className="px-4 py-3">Expected {currency}</th>
                <th className="px-4 py-3">Stage</th>
                {canManage && <th className="px-4 py-3 text-right">Onboarding</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {candidatesQuery.data?.data.map((c) => (
                <tr key={c.id}>
                  <td className="px-4 py-3">
                    <div className="font-semibold text-[#0C1744]">{c.full_name}</div>
                    <div className="text-slate-500">{c.email ?? '-'} | {c.phone ?? '-'}</div>
                  </td>
                  <td className="px-4 py-3">{c.opening?.code} - {c.opening?.title}</td>
                  <td className="px-4 py-3 tabular-nums">{c.expected_salary_aed ? `${currency} ${c.expected_salary_aed}` : '-'}</td>
                  <td className="px-4 py-3">
                    {canManage && !c.hired_employee_id ? (
                      <select
                        value={c.stage}
                        onChange={(e) => stageMutation.mutate({ id: c.id, stage: e.target.value as JobCandidateItem['stage'] })}
                        className="rounded border border-slate-300 bg-white px-2 py-1 capitalize"
                      >
                        {STAGES.map((st) => <option key={st} value={st}>{st}</option>)}
                      </select>
                    ) : (
                      <span className="capitalize font-semibold">{c.stage}</span>
                    )}
                  </td>
                  {canManage && (
                    <td className="px-4 py-3 text-right">
                      {c.hired_employee ? (
                        <span className="text-emerald-700 font-semibold">Employee {c.hired_employee.employee_code}</span>
                      ) : (
                        <button
                          type="button"
                          onClick={() => setHireTarget(c)}
                          className="rounded bg-[#0C1744] px-2.5 py-1 text-white font-semibold cursor-pointer"
                        >
                          Convert to Employee
                        </button>
                      )}
                    </td>
                  )}
                </tr>
              ))}
              {!candidatesQuery.data?.data.length && (
                <tr><td colSpan={canManage ? 5 : 4} className="p-8 text-center text-slate-500">No candidates in pipeline yet.</td></tr>
              )}
            </tbody>
          </table></div>
        </div>
      )}

      {showOpeningModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Create Job Opening</h3>
            <input value={opCode} onChange={(e) => setOpCode(e.target.value)} placeholder="Requisition Code (e.g. REQ-OPS-01)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <input value={opTitle} onChange={(e) => setOpTitle(e.target.value)} placeholder="Job Title" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <select value={opDeptId} onChange={(e) => setOpDeptId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Department...</option>
              {deptsQuery.data?.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
            </select>
            <select value={opDesigId} onChange={(e) => setOpDesigId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Designation...</option>
              {desigsQuery.data?.filter((d) => !opDeptId || String(d.department_id) === opDeptId).map((d) => <option key={d.id} value={d.id}>{d.title}</option>)}
            </select>
            <input type="number" min="1" value={opHeadcount} onChange={(e) => setOpHeadcount(e.target.value)} placeholder="Headcount" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <textarea rows={2} value={opDesc} onChange={(e) => setOpDesc(e.target.value)} placeholder="Description / Requirements" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowOpeningModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!opCode.trim() || !opTitle.trim() || !opDeptId || createOpeningMutation.isPending} onClick={() => { if (!createOpeningMutation.isPending) createOpeningMutation.mutate(); }} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">{createOpeningMutation.isPending ? 'Creating...' : 'Create'}</button>
            </div>
          </div>
        </div>
      )}

      {showCandModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Add Candidate</h3>
            {err && (
              <div className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">{err}</div>
            )}
            <select value={candOpeningId} onChange={(e) => setCandOpeningId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Select job opening...</option>
              {openingsQuery.data?.filter((o) => o.status === 'open').map((o) => <option key={o.id} value={o.id}>{o.code} - {o.title}</option>)}
            </select>
            <input value={candName} onChange={(e) => setCandName(e.target.value)} placeholder="Full Name" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <input value={candEmail} onChange={(e) => setCandEmail(e.target.value)} placeholder="Email" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <input value={candPhone} onChange={(e) => setCandPhone(e.target.value)} placeholder="Phone" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <input type="number" value={candSalary} onChange={(e) => setCandSalary(e.target.value)} placeholder={`Expected Salary (${currency})`} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <textarea rows={2} value={candNotes} onChange={(e) => setCandNotes(e.target.value)} placeholder="Notes" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowCandModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!candOpeningId || !candName.trim() || createCandidateMutation.isPending} onClick={() => { if (!createCandidateMutation.isPending) createCandidateMutation.mutate(); }} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">{createCandidateMutation.isPending ? 'Saving...' : 'Save'}</button>
            </div>
          </div>
        </div>
      )}

      {hireTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Onboard {hireTarget.full_name}</h3>
            <input value={hireEmpCode} onChange={(e) => setHireEmpCode(e.target.value)} placeholder="New Employee Code (e.g. NL-150)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div>
              <label htmlFor="recruitmentpage-field-1" className="block text-xs font-semibold text-slate-700 mb-1">Date of Joining</label>
              <input id="recruitmentpage-field-1" type="date" value={hireJoinDate} onChange={(e) => setHireJoinDate(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setHireTarget(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!hireEmpCode.trim() || !hireJoinDate || hireMutation.isPending} onClick={() => { if (!hireMutation.isPending) hireMutation.mutate(); }} className="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white disabled:opacity-50">{hireMutation.isPending ? 'Onboarding...' : 'Hire & Create Employee'}</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
