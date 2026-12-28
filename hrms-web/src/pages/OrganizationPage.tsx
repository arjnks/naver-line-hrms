import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, Edit3, Plus, Tag, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { DepartmentItem } from '../types/hrms';

export function OrganizationPage() {
  const { branch, hasPermission } = useAuth();
  const canManage = hasPermission('departments.manage');
  const queryClient = useQueryClient();

  const [showDeptModal, setShowDeptModal] = useState(false);
  const [editingDept, setEditingDept] = useState<DepartmentItem | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [legacyCategory, setLegacyCategory] = useState('');

  const [desDept, setDesDept] = useState<DepartmentItem | null>(null);
  const [desTitle, setDesTitle] = useState('');
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await api.get<{ data: DepartmentItem[] }>('/departments')).data.data,
  });

  const saveDeptMutation = useMutation({
    mutationFn: async () => {
      if (editingDept) {
        await api.patch(`/departments/${editingDept.id}`, {
          code,
          name,
          legacy_category: legacyCategory || null,
        });
      } else {
        await api.post('/departments', {
          code,
          name,
          legacy_category: legacyCategory || null,
        });
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['departments'] });
      setShowDeptModal(false);
      setEditingDept(null);
      setCode('');
      setName('');
      setLegacyCategory('');
      setErrorMsg(null);
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to save department.')),
  });

  const addDesMutation = useMutation({
    mutationFn: async () => {
      if (!desDept) return;
      await api.post('/designations', {
        department_id: desDept.id,
        title: desTitle,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['departments'] });
      await queryClient.invalidateQueries({ queryKey: ['designations'] });
      setDesDept(null);
      setDesTitle('');
      setErrorMsg(null);
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to add designation.')),
  });

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Freight Departments &amp; Designations</h2>
          <p className="text-sm text-slate-500">
            Configurable organizational structure consolidated for NAVER LINE {branch.shortLabel} operations.
          </p>
        </div>

        {canManage && (
          <button
            type="button"
            onClick={() => {
              setEditingDept(null);
              setCode('');
              setName('');
              setLegacyCategory('');
              setErrorMsg(null);
              setShowDeptModal(true);
            }}
            className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
          >
            <Plus className="h-4 w-4" /> Add Department
          </button>
        )}
      </div>

      {errorMsg && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 flex justify-between">
          <span>{errorMsg}</span>
          <button type="button" onClick={() => setErrorMsg(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      {departmentsQuery.isLoading ? (
        <div className="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Loading organization structure...</div>
      ) : departmentsQuery.error ? (
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-700">
          {extractErrorMessage(departmentsQuery.error, 'Failed to load departments.')}
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
          {departmentsQuery.data?.map((dept) => (
            <div key={dept.id} className="rounded-xl border border-slate-200 bg-white p-5 flex flex-col justify-between">
              <div>
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2.5">
                    <div className="rounded-lg bg-[#FFF4EC] p-2 text-[#B94800]">
                      <Building2 className="h-4 w-4" />
                    </div>
                    <div>
                      <h3 className="text-base font-bold text-[#0C1744]">{dept.name}</h3>
                      <p className="text-xs text-slate-500 tabular-nums">
                        Code: <span className="font-mono">{dept.code}</span>
                        {dept.legacy_category ? ` | Mapped from: ${dept.legacy_category}` : ''}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 tabular-nums">
                      {dept.employees_count ?? 0} staff
                    </span>
                    {canManage && (
                      <button
                        type="button"
                        onClick={() => {
                          setEditingDept(dept);
                          setCode(dept.code);
                          setName(dept.name);
                          setLegacyCategory(dept.legacy_category ?? '');
                          setShowDeptModal(true);
                        }}
                        className="rounded p-1 text-slate-500 hover:bg-slate-100 cursor-pointer"
                        aria-label={`Edit ${dept.name}`}
                      >
                        <Edit3 className="h-3.5 w-3.5" />
                      </button>
                    )}
                  </div>
                </div>

                <div className="mt-4 flex flex-wrap gap-1.5">
                  {dept.designations?.map((des) => (
                    <span key={des.id} className="rounded-md border border-slate-200 bg-[#F4F6FA] px-2.5 py-1 text-xs text-slate-700">
                      {des.title}
                    </span>
                  ))}
                  {canManage && (
                    <button
                      type="button"
                      onClick={() => {
                        setDesDept(dept);
                        setDesTitle('');
                      }}
                      className="inline-flex items-center gap-1 rounded-md border border-dashed border-slate-300 px-2.5 py-1 text-xs font-medium text-[#B94800] hover:bg-[#FFF4EC] cursor-pointer"
                    >
                      <Tag className="h-3 w-3" /> + Designation
                    </button>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {showDeptModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">{editingDept ? 'Edit Department' : 'Add Department'}</h3>
            <input value={code} onChange={(e) => setCode(e.target.value)} placeholder="Code (e.g. AIRFR)" className="w-full rounded-lg border border-slate-300 px-3 py-2 uppercase" />
            <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Department Name" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <input value={legacyCategory} onChange={(e) => setLegacyCategory(e.target.value)} placeholder="Legacy Mapping Note (Optional)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowDeptModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!code.trim() || !name.trim() || saveDeptMutation.isPending} onClick={() => saveDeptMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">
                Save
              </button>
            </div>
          </div>
        </div>
      )}

      {desDept && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Add Designation to {desDept.name}</h3>
            <input value={desTitle} onChange={(e) => setDesTitle(e.target.value)} placeholder="Designation Title" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setDesDept(null)} className="rounded-lg border border-slate-300 px-3 py-2">Cancel</button>
              <button type="button" disabled={!desTitle.trim() || addDesMutation.isPending} onClick={() => addDesMutation.mutate()} className="rounded-lg bg-[#C2410C] px-3 py-2 font-semibold text-white disabled:opacity-50">
                Add
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
