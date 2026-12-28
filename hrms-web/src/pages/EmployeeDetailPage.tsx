import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Award, Download, Edit3, FileText, History, Plus, RefreshCw, ShieldAlert, Trash2, Upload, Wallet, X } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Breadcrumbs, ConfirmDialog } from '../components/ui';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import { getRegionLabels } from '../lib/branch';
import { middleTruncate } from '../lib/format';
import type {
  DepartmentItem,
  DesignationItem,
  EmployeeDocumentRecord,
  EmployeeRecord,
  EmployeeSalaryStructureRecord,
  PaginatedResponse,
  SalaryComponentItem,
} from '../types/hrms';

type TabKey = 'profile' | 'history' | 'documents' | 'compensation';

export function EmployeeDetailPage() {
  const { id } = useParams<{ id: string }>();
  const employeeId = Number(id);
  const { user, currency, region, hasPermission } = useAuth();
  const labels = getRegionLabels(region);
  const queryClient = useQueryClient();

  const isAdmin = user?.role?.name === 'admin';
  const canManageEmp = hasPermission('employees.manage');
  const canManageDocs = hasPermission('documents.manage');
  const canViewDocs = hasPermission('documents.view_all') || (hasPermission('documents.view_own') && user?.employee?.id === employeeId);
  const canViewSalary = hasPermission('salary.view') || user?.employee?.id === employeeId;
  const canManageSalary = hasPermission('salary.manage');

  const [tab, setTab] = useState<TabKey>('profile');
  const [showStatusModal, setShowStatusModal] = useState(false);
  const [newStatus, setNewStatus] = useState<'active' | 'resigned' | 'terminated'>('resigned');
  const [lastWorkingDay, setLastWorkingDay] = useState('');
  const [statusNotes, setStatusNotes] = useState('');

  const [showUploadDoc, setShowUploadDoc] = useState(false);
  const [replaceDocTarget, setReplaceDocTarget] = useState<EmployeeDocumentRecord | null>(null);
  const [includeDocHistory, setIncludeDocHistory] = useState(false);
  const [docCategory, setDocCategory] = useState<string>('passport');
  const [docTitle, setDocTitle] = useState('');
  const [docExpiry, setDocExpiry] = useState('');
  const [docFile, setDocFile] = useState<File | null>(null);

  const [showSalaryModal, setShowSalaryModal] = useState(false);
  const [effectiveFrom, setEffectiveFrom] = useState('');
  const [revisionReason, setRevisionReason] = useState('');
  const [componentAmounts, setComponentAmounts] = useState<Record<number, string>>({});
  const [removedCompIds, setRemovedCompIds] = useState<number[]>([]);
  const [addCompId, setAddCompId] = useState('');
  const [newCompName, setNewCompName] = useState('');
  const [newCompType, setNewCompType] = useState<'earning' | 'deduction'>('earning');
  const [confirmDeleteComp, setConfirmDeleteComp] = useState<SalaryComponentItem | null>(null);

  const [showPromoteModal, setShowPromoteModal] = useState(false);
  const [promoteForm, setPromoteForm] = useState({
    department_id: '',
    designation_id: '',
    reporting_manager_id: '',
    effective_from: '',
    change_notes: '',
  });

  const [showEditModal, setShowEditModal] = useState(false);
  const [editForm, setEditForm] = useState({
    employee_code: '',
    full_name: '',
    department_id: '',
    designation_id: '',
    reporting_manager_id: '',
    employment_type: 'permanent',
    date_of_joining: '',
    biometric_pin: '',
    phone: '',
    email: '',
    residential_address: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    passport_number: '',
    passport_expiry: '',
    visa_type: '',
    visa_expiry: '',
    emirates_id_number: '',
    emirates_id_expiry: '',
    bank_name: '',
    iban: '',
    effective_from: '',
    change_notes: '',
  });
  const [actionError, setActionError] = useState<string | null>(null);

  const employeeQuery = useQuery({
    queryKey: ['employee', employeeId],
    queryFn: async () => {
      const res = await api.get<{ data: EmployeeRecord }>(`/employees/${employeeId}`);
      return res.data.data;
    },
    enabled: Number.isFinite(employeeId),
  });

  const documentsQuery = useQuery({
    queryKey: ['employee-documents', employeeId, includeDocHistory],
    queryFn: async () => {
      const res = await api.get<{ data: EmployeeDocumentRecord[] }>(`/employees/${employeeId}/documents`, {
        params: { include_history: includeDocHistory ? 1 : 0 },
      });
      return res.data.data;
    },
    enabled: canViewDocs && tab === 'documents',
  });

  const salaryQuery = useQuery({
    queryKey: ['employee-salary', employeeId],
    queryFn: async () => {
      const res = await api.get<{ data: EmployeeSalaryStructureRecord[] }>(`/employees/${employeeId}/salary-structures`);
      return res.data.data;
    },
    enabled: canViewSalary && tab === 'compensation',
  });

  const componentsQuery = useQuery({
    queryKey: ['salary-components'],
    queryFn: async () => {
      const res = await api.get<{ data: SalaryComponentItem[] }>('/salary-components');
      return res.data.data;
    },
    enabled: canManageSalary && showSalaryModal,
  });

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await api.get<{ data: DepartmentItem[] }>('/departments')).data.data,
    enabled: canManageEmp && (showEditModal || showPromoteModal),
  });

  const designationsQuery = useQuery({
    queryKey: ['designations'],
    queryFn: async () => (await api.get<{ data: DesignationItem[] }>('/designations')).data.data,
    enabled: canManageEmp && (showEditModal || showPromoteModal),
  });

  const employeesLookupQuery = useQuery({
    queryKey: ['employees-lookup-mgr'],
    queryFn: async () => (await api.get<PaginatedResponse<EmployeeRecord>>('/employees', { params: { per_page: 100 } })).data.data,
    enabled: canManageEmp && (showEditModal || showPromoteModal),
  });

  const editMutation = useMutation({
    mutationFn: async () => {
      await api.patch(`/employees/${employeeId}`, {
        employee_code: editForm.employee_code.trim(),
        full_name: editForm.full_name,
        department_id: Number(editForm.department_id),
        designation_id: Number(editForm.designation_id),
        reporting_manager_id: editForm.reporting_manager_id ? Number(editForm.reporting_manager_id) : null,
        employment_type: editForm.employment_type,
        ...(isAdmin && editForm.date_of_joining ? { date_of_joining: editForm.date_of_joining } : {}),
        biometric_pin: editForm.biometric_pin || null,
        phone: editForm.phone || null,
        email: editForm.email || null,
        residential_address: editForm.residential_address || null,
        emergency_contact_name: editForm.emergency_contact_name || null,
        emergency_contact_phone: editForm.emergency_contact_phone || null,
        passport_number: editForm.passport_number || null,
        passport_expiry: editForm.passport_expiry || null,
        visa_type: editForm.visa_type || null,
        visa_expiry: editForm.visa_expiry || null,
        emirates_id_number: editForm.emirates_id_number || null,
        emirates_id_expiry: editForm.emirates_id_expiry || null,
        bank_name: editForm.bank_name || null,
        iban: editForm.iban || null,
        effective_from: editForm.effective_from || null,
        change_notes: editForm.change_notes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employee', employeeId] });
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setShowEditModal(false);
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to update employee profile.')),
  });

  const promoteMutation = useMutation({
    mutationFn: async () => {
      await api.patch(`/employees/${employeeId}`, {
        department_id: Number(promoteForm.department_id),
        designation_id: Number(promoteForm.designation_id),
        reporting_manager_id: promoteForm.reporting_manager_id ? Number(promoteForm.reporting_manager_id) : null,
        effective_from: promoteForm.effective_from || null,
        change_notes: promoteForm.change_notes || 'Promotion / role update',
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employee', employeeId] });
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setShowPromoteModal(false);
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to save promotion / designation update.')),
  });

  const statusMutation = useMutation({
    mutationFn: async () => {
      await api.patch(`/employees/${employeeId}/status`, {
        employment_status: newStatus,
        last_working_day: lastWorkingDay || null,
        notes: statusNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employee', employeeId] });
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setShowStatusModal(false);
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to update status.')),
  });

  const uploadDocMutation = useMutation({
    mutationFn: async () => {
      if (!docFile) return;
      const fd = new FormData();
      fd.append('category', docCategory);
      fd.append('title', docTitle);
      if (docExpiry) fd.append('expiry_date', docExpiry);
      fd.append('file', docFile);

      if (replaceDocTarget) {
        await api.post(`/employees/${employeeId}/documents/${replaceDocTarget.id}/replace`, fd, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
      } else {
        await api.post(`/employees/${employeeId}/documents`, fd, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employee-documents', employeeId] });
      setShowUploadDoc(false);
      setReplaceDocTarget(null);
      setDocTitle('');
      setDocExpiry('');
      setDocFile(null);
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Document upload failed.')),
  });

  const salaryMutation = useMutation({
    mutationFn: async () => {
      const visibleComps = (componentsQuery.data ?? []).filter((c) => !removedCompIds.includes(c.id));
      const items = visibleComps
        .filter((c) => componentAmounts[c.id] !== undefined && componentAmounts[c.id] !== '' && Number(componentAmounts[c.id]) >= 0)
        .map((c) => ({
          salary_component_id: c.id,
          amount: Number(componentAmounts[c.id]),
        }));

      await api.post(`/employees/${employeeId}/salary-structures`, {
        effective_from: effectiveFrom,
        revision_reason: revisionReason || null,
        items,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employee-salary', employeeId] });
      setShowSalaryModal(false);
      setEffectiveFrom('');
      setRevisionReason('');
      setComponentAmounts({});
      setRemovedCompIds([]);
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to save salary structure.')),
  });

  const createComponentMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post<{ data: SalaryComponentItem }>('/salary-components', {
        name: newCompName,
        component_type: newCompType,
      });
      return res.data.data;
    },
    onSuccess: async (comp) => {
      await queryClient.invalidateQueries({ queryKey: ['salary-components'] });
      setRemovedCompIds((prev) => prev.filter((id) => id !== comp.id));
      setNewCompName('');
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to create salary component.')),
  });

  const deleteComponentMutation = useMutation({
    mutationFn: async (componentId: number) => {
      await api.delete(`/salary-components/${componentId}`);
      return componentId;
    },
    onSuccess: async (componentId) => {
      await queryClient.invalidateQueries({ queryKey: ['salary-components'] });
      setComponentAmounts((prev) => {
        const copy = { ...prev };
        delete copy[componentId];
        return copy;
      });
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to delete salary component.')),
  });

  const downloadDocument = async (doc: EmployeeDocumentRecord) => {
    try {
      const res = await api.get(`/employees/${employeeId}/documents/${doc.id}/download`, {
        responseType: 'blob',
      });
      const url = URL.createObjectURL(res.data as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = doc.original_filename;
      a.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      setActionError(extractErrorMessage(err, 'Failed to download document.'));
    }
  };

  if (employeeQuery.isLoading) {
    return <div className="rounded-xl border border-slate-200 bg-white p-8 text-sm text-slate-500">Loading employee profile...</div>;
  }

  if (employeeQuery.error || !employeeQuery.data) {
    return (
      <div className="rounded-xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-700">
        {extractErrorMessage(employeeQuery.error, 'Employee record not accessible.')}
      </div>
    );
  }

  const emp = employeeQuery.data;

  return (
    <div className="space-y-5">
      <Breadcrumbs
        items={[
          { label: 'Employees', to: '/employees' },
          { label: `${emp.employee_code} · ${emp.full_name}` },
        ]}
      />
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div className="flex items-center gap-3">
          <Link to="/employees" aria-label="Back to employees" className="rounded-lg border border-slate-200 bg-white p-2 text-slate-600 hover:bg-slate-50">
            <ArrowLeft className="h-4 w-4" />
          </Link>
          <div>
            <div className="flex items-center gap-2.5">
              <h2 className="text-xl font-bold text-[#0C1744]">{emp.full_name}</h2>
              <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-[#0C1744]">
                {emp.employee_code}
              </span>
              <span
                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                  emp.employment_status === 'active'
                    ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                    : 'bg-rose-50 text-rose-700 border border-rose-200'
                }`}
              >
                {emp.employment_status}
              </span>
            </div>
            <p className="text-sm text-slate-500">
              {emp.designation?.title} - {emp.department?.name}
            </p>
          </div>
        </div>

        {canManageEmp && (
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => {
                setPromoteForm({
                  department_id: String(emp.department_id),
                  designation_id: String(emp.designation_id),
                  reporting_manager_id: emp.reporting_manager_id ? String(emp.reporting_manager_id) : '',
                  effective_from: new Date().toISOString().slice(0, 10),
                  change_notes: 'Promotion',
                });
                setShowPromoteModal(true);
              }}
              className="inline-flex items-center gap-1.5 rounded-lg bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
            >
              <Award className="h-3.5 w-3.5" /> Promote / Transfer
            </button>
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setEditForm({
                  employee_code: emp.employee_code,
                  full_name: emp.full_name,
                  department_id: String(emp.department_id),
                  designation_id: String(emp.designation_id),
                  reporting_manager_id: emp.reporting_manager_id ? String(emp.reporting_manager_id) : '',
                  employment_type: emp.employment_type,
                  date_of_joining: emp.date_of_joining?.slice(0, 10) ?? '',
                  biometric_pin: emp.biometric_pin ?? '',
                  phone: emp.phone ?? '',
                  email: emp.email ?? '',
                  residential_address: emp.residential_address ?? '',
                  emergency_contact_name: emp.emergency_contact_name ?? '',
                  emergency_contact_phone: emp.emergency_contact_phone ?? '',
                  passport_number: emp.passport_number ?? '',
                  passport_expiry: emp.passport_expiry?.slice(0, 10) ?? '',
                  visa_type: emp.visa_type ?? '',
                  visa_expiry: emp.visa_expiry?.slice(0, 10) ?? '',
                  emirates_id_number: emp.emirates_id_number ?? '',
                  emirates_id_expiry: emp.emirates_id_expiry?.slice(0, 10) ?? '',
                  bank_name: emp.bank_name ?? '',
                  iban: emp.iban ?? '',
                  effective_from: '',
                  change_notes: '',
                });
                setShowEditModal(true);
              }}
              className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1E2547] cursor-pointer"
            >
              <Edit3 className="h-3.5 w-3.5" /> Edit Profile
            </button>
            <button
              type="button"
              onClick={() => {
                setNewStatus(emp.employment_status);
                setShowStatusModal(true);
              }}
              className="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-[#0C1744] hover:bg-slate-50 cursor-pointer"
            >
              Update Status
            </button>
          </div>
        )}
      </div>

      {actionError && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center justify-between">
          <span>{actionError}</span>
          <button type="button" onClick={() => setActionError(null)}>
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200">
        <button
          type="button"
          onClick={() => setTab('profile')}
          className={`px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
            tab === 'profile' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600 hover:text-[#0C1744]'
          }`}
        >
          Profile &amp; IDs
        </button>
        <button
          type="button"
          onClick={() => setTab('history')}
          className={`inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
            tab === 'history' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600 hover:text-[#0C1744]'
          }`}
        >
          <History className="h-4 w-4" />
          Employment History
        </button>
        {canViewDocs && (
          <button
            type="button"
            onClick={() => setTab('documents')}
            className={`inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
              tab === 'documents' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600 hover:text-[#0C1744]'
            }`}
          >
            <FileText className="h-4 w-4" />
            Document Vault
          </button>
        )}
        {canViewSalary && (
          <button
            type="button"
            onClick={() => setTab('compensation')}
            className={`inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
              tab === 'compensation' ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600 hover:text-[#0C1744]'
            }`}
          >
            <Wallet className="h-4 w-4" />
            Compensation
          </button>
        )}
      </div>

      {/* Tab Content */}
      {tab === 'profile' && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-2.5 text-sm">
            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-600">Employment &amp; Contact</h3>
            <div className="flex justify-between"><span className="text-slate-500">Joining Date</span><span className="font-medium tabular-nums">{emp.date_of_joining?.slice(0, 10)}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Employment Type</span><span className="font-medium capitalize">{emp.employment_type}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Reporting Manager</span><span className="font-medium">{emp.reporting_manager?.full_name ?? '-'}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Phone</span><span className="font-medium tabular-nums">{emp.phone ?? '-'}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Email</span><span className="font-medium">{emp.email ?? '-'}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Address</span><span className="font-medium text-right max-w-xs">{emp.residential_address ?? '-'}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Emergency Contact</span><span className="font-medium text-right tabular-nums">{emp.emergency_contact_name || emp.emergency_contact_phone ? `${emp.emergency_contact_name ?? '-'}${emp.emergency_contact_phone ? ` (${emp.emergency_contact_phone})` : ''}` : '-'}</span></div>
            <div className="flex justify-between pt-2 border-t border-slate-100">
              <span className="text-slate-500">Portal Login</span>
              {emp.user ? (
                <span className="font-mono text-xs font-semibold text-emerald-700">
                  {emp.user.username} ({emp.user.is_active ? 'Active' : 'Inactive'})
                </span>
              ) : (
                <Link to="/users" className="text-xs font-semibold text-[#B94800] hover:underline">
                  No login assigned - Create in Users &amp; Access
                </Link>
              )}
            </div>
          </div>

          <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-2.5 text-sm">
            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-600">UAE IDs &amp; Banking</h3>
            <div className="flex justify-between"><span className="text-slate-500">Passport No / Expiry</span><span className="font-medium tabular-nums">{emp.passport_number ?? '-'} ({emp.passport_expiry?.slice(0, 10) ?? '-'})</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Visa Type / Expiry</span><span className="font-medium tabular-nums">{emp.visa_type ?? '-'} ({emp.visa_expiry?.slice(0, 10) ?? '-'})</span></div>
            <div className="flex justify-between"><span className="text-slate-500">{labels.idDocLabel} / Expiry</span><span className="font-medium tabular-nums">{emp.emirates_id_number ?? '-'} ({emp.emirates_id_expiry?.slice(0, 10) ?? '-'})</span></div>
            <div className="flex justify-between"><span className="text-slate-500">Bank Name</span><span className="font-medium">{emp.bank_name ?? '-'}</span></div>
            <div className="flex justify-between"><span className="text-slate-500">{labels.bankCodeLabel}</span><span className="font-mono text-xs">{emp.iban ?? '-'}</span></div>
          </div>
        </div>
      )}

      {tab === 'history' && (
        <div className="rounded-xl border border-slate-200 bg-white p-5">
          {!emp.employment_history?.length ? (
            <p className="text-sm text-slate-500">No employment history entries recorded.</p>
          ) : (
            <div className="space-y-4">
              {emp.employment_history.map((item) => (
                <div key={item.id} className="border-l-2 border-[#0C1744] pl-4 py-1 text-sm">
                  <div className="flex items-center justify-between">
                    <span className="font-semibold text-[#0C1744] capitalize">{item.change_type.replace(',', ', ')}</span>
                    <span className="text-xs text-slate-500 tabular-nums">
                      {item.effective_from.slice(0, 10)} {item.effective_to ? `-> ${item.effective_to.slice(0, 10)}` : '(Current)'}
                    </span>
                  </div>
                  <p className="text-xs text-slate-600 mt-0.5">
                    {item.department?.name} / {item.designation?.title} | Status: {item.employment_status}
                  </p>
                  {item.notes && <p className="text-xs text-slate-500 mt-1">{item.notes}</p>}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {tab === 'documents' && canViewDocs && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer">
              <input
                type="checkbox"
                checked={includeDocHistory}
                onChange={(e) => setIncludeDocHistory(e.target.checked)}
              />
              Show superseded document versions
            </label>
            {canManageDocs && (
              <button
                type="button"
                onClick={() => {
                  setReplaceDocTarget(null);
                  setDocCategory('passport');
                  setDocTitle('');
                  setDocExpiry('');
                  setDocFile(null);
                  setShowUploadDoc(true);
                }}
                className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
              >
                <Upload className="h-3.5 w-3.5" />
                Upload Document
              </button>
            )}
          </div>

          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            {documentsQuery.isLoading ? (
              <div className="p-6 text-sm text-slate-500">Loading documents...</div>
            ) : !documentsQuery.data?.length ? (
              <div className="p-8 text-center text-sm text-slate-500">No documents uploaded yet.</div>
            ) : (
              <div className="overflow-x-auto"><table className="w-full text-left text-sm">
                <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                  <tr>
                    <th className="px-4 py-3">Category</th>
                    <th className="px-4 py-3">Title &amp; File</th>
                    <th className="px-4 py-3">Version</th>
                    <th className="px-4 py-3">Expiry</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {documentsQuery.data.map((doc) => (
                    <tr key={doc.id} className={doc.is_current ? '' : 'bg-slate-50/70 text-slate-600'}>
                      <td className="px-4 py-3 capitalize text-xs font-semibold">{doc.category.replace('_', ' ')}</td>
                      <td className="px-4 py-3">
                        <div className="font-medium text-slate-800">{doc.title}</div>
                        <div className="text-xs text-slate-500 font-mono" title={doc.original_filename}>
                          {middleTruncate(doc.original_filename, 38)}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-xs tabular-nums">
                        v{doc.version} {!doc.is_current && '(Superseded)'}
                      </td>
                      <td className="px-4 py-3 text-xs tabular-nums">{doc.expiry_date?.slice(0, 10) ?? '-'}</td>
                      <td className="px-4 py-3 text-right space-x-2">
                        <button
                          type="button"
                          onClick={() => void downloadDocument(doc)}
                          className="inline-flex items-center gap-1 rounded border border-slate-200 px-2.5 py-1 text-xs font-medium text-[#0C1744] hover:bg-slate-100 cursor-pointer"
                        >
                          <Download className="h-3.5 w-3.5" />
                          Download
                        </button>
                        {canManageDocs && doc.is_current && (
                          <button
                            type="button"
                            onClick={() => {
                              setReplaceDocTarget(doc);
                              setDocCategory(doc.category);
                              setDocTitle(doc.title);
                              setDocExpiry(doc.expiry_date?.slice(0, 10) ?? '');
                              setDocFile(null);
                              setShowUploadDoc(true);
                            }}
                            className="inline-flex items-center gap-1 rounded border border-slate-200 px-2.5 py-1 text-xs font-medium text-[#B94800] hover:bg-[#FFF4EC] cursor-pointer"
                          >
                            <RefreshCw className="h-3.5 w-3.5" />
                            Replace
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table></div>
            )}
          </div>
        </div>
      )}

      {tab === 'compensation' && canViewSalary && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <p className="text-xs text-slate-500">
              Effective-dated {currency} salary structures. Revisions preserve historical snapshots.
            </p>
            {canManageSalary && (
              <button
                type="button"
                onClick={() => {
                  const current = salaryQuery.data?.find((s) => s.status === 'active');
                  const initialAmounts: Record<number, string> = {};
                  if (current) {
                    current.items.forEach((it) => {
                      initialAmounts[it.salary_component_id] = it.amount;
                    });
                  }
                  setComponentAmounts(initialAmounts);
                  setRemovedCompIds([]);
                  setEffectiveFrom('');
                  setRevisionReason('');
                  setShowSalaryModal(true);
                }}
                className="rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1E2547] cursor-pointer"
              >
                Assign / Revise Salary
              </button>
            )}
          </div>

          {salaryQuery.isLoading ? (
            <div className="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">Loading compensation...</div>
          ) : !salaryQuery.data?.length ? (
            <div className="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
              No salary structure assigned yet.
            </div>
          ) : (
            <div className="space-y-4">
              {salaryQuery.data.map((struct) => (
                <div key={struct.id} className="rounded-xl border border-slate-200 bg-white p-5">
                  <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                    <div>
                      <span className="text-sm font-bold text-[#0C1744] tabular-nums">
                        Gross: {currency} {struct.gross_salary}
                      </span>
                      <span className="ml-3 text-xs text-slate-500 tabular-nums">
                        Effective: {struct.effective_from.slice(0, 10)} {struct.effective_to ? `to ${struct.effective_to.slice(0, 10)}` : '(Current)'}
                      </span>
                    </div>
                    <span
                      className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                        struct.status === 'active'
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : 'bg-slate-100 text-slate-600'
                      }`}
                    >
                      {struct.status}
                    </span>
                  </div>
                  <div className="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                    {struct.items.map((item) => (
                      <div key={item.id} className="flex justify-between rounded bg-[#F4F6FA] px-3 py-2">
                        <span className="text-slate-600">{item.component.name}</span>
                        <span className="font-semibold text-[#0C1744] tabular-nums">{currency} {item.amount}</span>
                      </div>
                    ))}
                  </div>
                  {struct.revision_reason && (
                    <p className="mt-2.5 text-xs text-slate-500">Reason: {struct.revision_reason}</p>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Status Modal */}
      {showStatusModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center gap-2 text-amber-800 mb-3">
              <ShieldAlert className="h-5 w-5" />
              <h3 className="text-base font-bold text-[#0C1744]">Change Employment Status</h3>
            </div>
            <div className="space-y-3 text-sm">
              <div>
                <label htmlFor="employeedetailpage-field-1" className="block text-xs font-semibold text-slate-700">New Status</label>
                <select id="employeedetailpage-field-1"
                  value={newStatus}
                  onChange={(e) => setNewStatus(e.target.value as 'active' | 'resigned' | 'terminated')}
                  className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                >
                  <option value="active">Active</option>
                  <option value="resigned">Resigned</option>
                  <option value="terminated">Terminated</option>
                </select>
              </div>
              {newStatus !== 'active' && (
                <div>
                  <label htmlFor="employeedetailpage-field-2" className="block text-xs font-semibold text-slate-700">Last Working Day</label>
                  <input id="employeedetailpage-field-2" type="date" value={lastWorkingDay} onChange={(e) => setLastWorkingDay(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
                </div>
              )}
              <div>
                <label htmlFor="employeedetailpage-field-3" className="block text-xs font-semibold text-slate-700">Notes</label>
                <textarea id="employeedetailpage-field-3" value={statusNotes} onChange={(e) => setStatusNotes(e.target.value)} rows={2} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setShowStatusModal(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">
                Cancel
              </button>
              <button type="button" disabled={statusMutation.isPending} onClick={() => statusMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white">
                Save Status
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Document Upload/Replace Modal */}
      {showUploadDoc && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <h3 className="text-base font-bold text-[#0C1744] mb-4">
              {replaceDocTarget ? `Replace Document (v${replaceDocTarget.version + 1})` : 'Upload Document'}
            </h3>
            <div className="space-y-3 text-sm">
              <div>
                <label htmlFor="employeedetailpage-field-4" className="block text-xs font-semibold text-slate-700">Category</label>
                <select id="employeedetailpage-field-4" value={docCategory} onChange={(e) => setDocCategory(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  <option value="passport">Passport</option>
                  <option value="emirates_id">{labels.idDocLabel}</option>
                  <option value="visa">Visa</option>
                  <option value="contract">Employment Contract</option>
                  <option value="certificate">Certificate</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-5" className="block text-xs font-semibold text-slate-700">Title *</label>
                <input id="employeedetailpage-field-5" value={docTitle} onChange={(e) => setDocTitle(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-6" className="block text-xs font-semibold text-slate-700">Expiry Date (Optional)</label>
                <input id="employeedetailpage-field-6" type="date" value={docExpiry} onChange={(e) => setDocExpiry(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-7" className="block text-xs font-semibold text-slate-700">File (PDF/JPG/PNG/DOCX, max 10MB)</label>
                <input id="employeedetailpage-field-7" type="file" onChange={(e) => setDocFile(e.target.files?.[0] ?? null)} className="mt-1 block w-full text-xs" />
              </div>
            </div>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setShowUploadDoc(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">
                Cancel
              </button>
              <button
                type="button"
                disabled={!docFile || !docTitle.trim() || uploadDocMutation.isPending}
                onClick={() => uploadDocMutation.mutate()}
                className="rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
              >
                {uploadDocMutation.isPending ? 'Uploading...' : 'Upload'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Salary Modal */}
      {showSalaryModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <h3 className="text-base font-bold text-[#0C1744] mb-4">Assign / Revise Salary Structure ({currency})</h3>
            <div className="space-y-3 text-sm">
              <div>
                <label htmlFor="employeedetailpage-field-8" className="block text-xs font-semibold text-slate-700">Effective From *</label>
                <input id="employeedetailpage-field-8" type="date" value={effectiveFrom} onChange={(e) => setEffectiveFrom(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div className="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                {componentsQuery.data
                  ?.filter((comp) => !removedCompIds.includes(comp.id))
                  .map((comp) => (
                    <div key={comp.id} className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-2.5">
                      <div className="flex items-center justify-between gap-2 mb-1">
                        <label className="text-xs font-semibold text-slate-700">
                          {comp.name} {comp.is_basic ? '*' : ''}{' '}
                          <span className={`ml-1 rounded px-1.5 py-0.5 text-xs uppercase ${comp.component_type === 'deduction' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'}`}>
                            {comp.component_type}
                          </span>
                        </label>
                        {!comp.is_basic && (
                          <div className="flex items-center gap-1.5">
                            <button
                              type="button"
                              title="Remove from this employee's breakup"
                              onClick={() => {
                                setRemovedCompIds((prev) => [...prev, comp.id]);
                                setComponentAmounts((prev) => {
                                  const copy = { ...prev };
                                  delete copy[comp.id];
                                  return copy;
                                });
                              }}
                              className="rounded border border-slate-300 bg-white px-1.5 py-0.5 text-xs text-slate-600 hover:bg-slate-100 cursor-pointer"
                            >
                              Omit
                            </button>
                            <button
                              type="button"
                              title="Delete component globally"
                              onClick={() => setConfirmDeleteComp(comp)}
                              className="rounded border border-rose-200 bg-white p-1 text-rose-600 hover:bg-rose-50 cursor-pointer"
                            >
                              <Trash2 className="h-3 w-3" />
                            </button>
                          </div>
                        )}
                      </div>
                      <input
                        type="number"
                        min="0"
                        step="0.01"
                        value={componentAmounts[comp.id] ?? ''}
                        onChange={(e) =>
                          setComponentAmounts((prev) => ({ ...prev, [comp.id]: e.target.value }))
                        }
                        placeholder={`0.00 ${currency}`}
                        className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 tabular-nums text-sm"
                      />
                    </div>
                  ))}
              </div>

              {removedCompIds.length > 0 && (
                <div className="flex gap-2">
                  <select value={addCompId} onChange={(e) => setAddCompId(e.target.value)} className="flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <option value="">Restore omitted component...</option>
                    {componentsQuery.data
                      ?.filter((c) => removedCompIds.includes(c.id))
                      .map((c) => (
                        <option key={c.id} value={c.id}>{c.name} ({c.component_type})</option>
                      ))}
                  </select>
                  <button
                    type="button"
                    disabled={!addCompId}
                    onClick={() => {
                      setRemovedCompIds((prev) => prev.filter((id) => id !== Number(addCompId)));
                      setAddCompId('');
                    }}
                    className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-[#0C1744] disabled:opacity-50"
                  >
                    Include
                  </button>
                </div>
              )}

              <div className="rounded-lg border border-dashed border-slate-300 p-2.5 space-y-2">
                <div className="text-xs font-semibold uppercase tracking-wider text-slate-500">Add New Salary Component</div>
                <div className="flex gap-2 text-xs">
                  <input
                    value={newCompName}
                    onChange={(e) => setNewCompName(e.target.value)}
                    placeholder="e.g. Medical Allowance"
                    className="flex-1 rounded border border-slate-300 px-2.5 py-1.5"
                  />
                  <select value={newCompType} onChange={(e) => setNewCompType(e.target.value as 'earning' | 'deduction')} className="rounded border border-slate-300 bg-white px-2 py-1.5">
                    <option value="earning">Earning</option>
                    <option value="deduction">Deduction</option>
                  </select>
                  <button
                    type="button"
                    disabled={!newCompName.trim() || createComponentMutation.isPending}
                    onClick={() => createComponentMutation.mutate()}
                    className="inline-flex items-center gap-1 rounded bg-[#C2410C] px-2.5 py-1.5 font-semibold text-white disabled:opacity-50 cursor-pointer"
                  >
                    <Plus className="h-3 w-3" /> Add
                  </button>
                </div>
              </div>

              <div>
                <label htmlFor="employeedetailpage-field-9" className="block text-xs font-semibold text-slate-700">Revision Reason</label>
                <input id="employeedetailpage-field-9" value={revisionReason} onChange={(e) => setRevisionReason(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setShowSalaryModal(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">
                Cancel
              </button>
              <button
                type="button"
                disabled={!effectiveFrom || salaryMutation.isPending}
                onClick={() => salaryMutation.mutate()}
                className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
              >
                {salaryMutation.isPending ? 'Saving...' : 'Save Structure'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Edit Employee Modal */}
      {showEditModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-base font-bold text-[#0C1744]">Edit Employee Profile</h3>
              <button type="button" onClick={() => setShowEditModal(false)} className="text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            {actionError && (
              <div className="mb-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                {actionError}
              </div>
            )}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
              <div>
                <label htmlFor="employeedetailpage-field-emp-code" className="block text-xs font-semibold text-slate-700">Employee ID / Number *</label>
                <input
                  id="employeedetailpage-field-emp-code"
                  value={editForm.employee_code}
                  onChange={(e) => setEditForm((p) => ({ ...p, employee_code: e.target.value }))}
                  placeholder="e.g. NL-001"
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono"
                />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-10" className="block text-xs font-semibold text-slate-700">Full Name *</label>
                <input id="employeedetailpage-field-10" value={editForm.full_name} onChange={(e) => setEditForm((p) => ({ ...p, full_name: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-11" className="block text-xs font-semibold text-slate-700">Department</label>
                <select id="employeedetailpage-field-11"
                  value={editForm.department_id}
                  onChange={(e) => {
                    const nextDeptId = e.target.value;
                    const firstDesig = designationsQuery.data?.find((d) => String(d.department_id) === nextDeptId);
                    setEditForm((p) => ({
                      ...p,
                      department_id: nextDeptId,
                      designation_id: firstDesig ? String(firstDesig.id) : p.designation_id,
                    }));
                  }}
                  className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
                >
                  {departmentsQuery.data?.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-12" className="block text-xs font-semibold text-slate-700">Designation</label>
                <select id="employeedetailpage-field-12" value={editForm.designation_id} onChange={(e) => setEditForm((p) => ({ ...p, designation_id: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  {designationsQuery.data
                    ?.filter((des) => !editForm.department_id || des.department_id === Number(editForm.department_id))
                    .map((des) => <option key={des.id} value={des.id}>{des.title}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-13" className="block text-xs font-semibold text-slate-700">Reporting Manager</label>
                <select id="employeedetailpage-field-13" value={editForm.reporting_manager_id} onChange={(e) => setEditForm((p) => ({ ...p, reporting_manager_id: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  <option value="">None</option>
                  {employeesLookupQuery.data?.filter((m) => m.id !== employeeId).map((m) => (
                    <option key={m.id} value={m.id}>{m.employee_code} - {m.full_name}</option>
                  ))}
                </select>
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-14" className="block text-xs font-semibold text-slate-700">BioTime PIN</label>
                <input id="employeedetailpage-field-14" value={editForm.biometric_pin} onChange={(e) => setEditForm((p) => ({ ...p, biometric_pin: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              {isAdmin && (
                <div>
                  <label htmlFor="employeedetailpage-field-15" className="block text-xs font-semibold text-slate-700">Date of Joining (Admin Only)</label>
                  <input id="employeedetailpage-field-15"
                    type="date"
                    value={editForm.date_of_joining}
                    onChange={(e) => setEditForm((p) => ({ ...p, date_of_joining: e.target.value }))}
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"
                  />
                </div>
              )}
              <div>
                <label htmlFor="employeedetailpage-field-16" className="block text-xs font-semibold text-slate-700">Phone</label>
                <input id="employeedetailpage-field-16" value={editForm.phone} onChange={(e) => setEditForm((p) => ({ ...p, phone: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-17" className="block text-xs font-semibold text-slate-700">Email</label>
                <input id="employeedetailpage-field-17" type="email" value={editForm.email} onChange={(e) => setEditForm((p) => ({ ...p, email: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div className="sm:col-span-2">
                <label htmlFor="employeedetailpage-field-address" className="block text-xs font-semibold text-slate-700">Residential Address</label>
                <textarea
                  id="employeedetailpage-field-address"
                  rows={2}
                  value={editForm.residential_address}
                  onChange={(e) => setEditForm((p) => ({ ...p, residential_address: e.target.value }))}
                  placeholder={labels.addressPlaceholder}
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"
                />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-ec-name" className="block text-xs font-semibold text-slate-700">Emergency Contact Name</label>
                <input
                  id="employeedetailpage-field-ec-name"
                  value={editForm.emergency_contact_name}
                  onChange={(e) => setEditForm((p) => ({ ...p, emergency_contact_name: e.target.value }))}
                  placeholder="Full name"
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"
                />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-ec-phone" className="block text-xs font-semibold text-slate-700">Emergency Contact Number</label>
                <input
                  id="employeedetailpage-field-ec-phone"
                  value={editForm.emergency_contact_phone}
                  onChange={(e) => setEditForm((p) => ({ ...p, emergency_contact_phone: e.target.value }))}
                  placeholder="e.g. +971 50 123 4567"
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"
                />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-18" className="block text-xs font-semibold text-slate-700">Passport Number</label>
                <input id="employeedetailpage-field-18" value={editForm.passport_number} onChange={(e) => setEditForm((p) => ({ ...p, passport_number: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-19" className="block text-xs font-semibold text-slate-700">Passport Expiry</label>
                <input id="employeedetailpage-field-19" type="date" value={editForm.passport_expiry} onChange={(e) => setEditForm((p) => ({ ...p, passport_expiry: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-20" className="block text-xs font-semibold text-slate-700">{labels.visaTypeLabel}</label>
                <input id="employeedetailpage-field-20" value={editForm.visa_type} onChange={(e) => setEditForm((p) => ({ ...p, visa_type: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-21" className="block text-xs font-semibold text-slate-700">{labels.visaExpiryLabel}</label>
                <input id="employeedetailpage-field-21" type="date" value={editForm.visa_expiry} onChange={(e) => setEditForm((p) => ({ ...p, visa_expiry: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-22" className="block text-xs font-semibold text-slate-700">{labels.idDocLabel}</label>
                <input id="employeedetailpage-field-22" value={editForm.emirates_id_number} onChange={(e) => setEditForm((p) => ({ ...p, emirates_id_number: e.target.value }))} placeholder={labels.idDocPlaceholder} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-23" className="block text-xs font-semibold text-slate-700">{labels.idDocExpiryLabel}</label>
                <input id="employeedetailpage-field-23" type="date" value={editForm.emirates_id_expiry} onChange={(e) => setEditForm((p) => ({ ...p, emirates_id_expiry: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-24" className="block text-xs font-semibold text-slate-700">Bank Name</label>
                <input id="employeedetailpage-field-24" value={editForm.bank_name} onChange={(e) => setEditForm((p) => ({ ...p, bank_name: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-25" className="block text-xs font-semibold text-slate-700">{labels.bankCodeLabel}</label>
                <input id="employeedetailpage-field-25" value={editForm.iban} onChange={(e) => setEditForm((p) => ({ ...p, iban: e.target.value }))} placeholder={labels.bankCodePlaceholder} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-26" className="block text-xs font-semibold text-slate-700">Effective Date (if changing role)</label>
                <input id="employeedetailpage-field-26" type="date" value={editForm.effective_from} onChange={(e) => setEditForm((p) => ({ ...p, effective_from: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeedetailpage-field-27" className="block text-xs font-semibold text-slate-700">Change Notes (Logged in History)</label>
                <input id="employeedetailpage-field-27" value={editForm.change_notes} onChange={(e) => setEditForm((p) => ({ ...p, change_notes: e.target.value }))} placeholder="e.g. Promoted / Transferred" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setShowEditModal(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</button>
              <button type="button" disabled={!editForm.employee_code.trim() || !editForm.full_name.trim() || editMutation.isPending} onClick={() => editMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
                {editMutation.isPending ? 'Saving...' : 'Save Changes'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Promote / Transfer Modal */}
      {showPromoteModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <div className="flex items-center justify-between">
              <h3 className="text-base font-bold text-[#0C1744]">Promote / Change Designation</h3>
              <button type="button" onClick={() => setShowPromoteModal(false)} className="text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <div>
              <label htmlFor="employeedetailpage-field-28" className="block text-xs font-semibold text-slate-700">Department</label>
              <select id="employeedetailpage-field-28"
                value={promoteForm.department_id}
                onChange={(e) => {
                  const nextDeptId = e.target.value;
                  const firstDesig = designationsQuery.data?.find((d) => String(d.department_id) === nextDeptId);
                  setPromoteForm((p) => ({
                    ...p,
                    department_id: nextDeptId,
                    designation_id: firstDesig ? String(firstDesig.id) : p.designation_id,
                  }));
                }}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2"
              >
                {departmentsQuery.data?.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </select>
            </div>
            <div>
              <label htmlFor="employeedetailpage-field-29" className="block text-xs font-semibold text-slate-700">New Designation *</label>
              <select id="employeedetailpage-field-29" value={promoteForm.designation_id} onChange={(e) => setPromoteForm((p) => ({ ...p, designation_id: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                {designationsQuery.data
                  ?.filter((des) => !promoteForm.department_id || des.department_id === Number(promoteForm.department_id))
                  .map((des) => <option key={des.id} value={des.id}>{des.title}</option>)}
              </select>
            </div>
            <div>
              <label htmlFor="employeedetailpage-field-30" className="block text-xs font-semibold text-slate-700">Reporting Manager</label>
              <select id="employeedetailpage-field-30" value={promoteForm.reporting_manager_id} onChange={(e) => setPromoteForm((p) => ({ ...p, reporting_manager_id: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                <option value="">None</option>
                {employeesLookupQuery.data?.filter((m) => m.id !== employeeId).map((m) => (
                  <option key={m.id} value={m.id}>{m.employee_code} - {m.full_name}</option>
                ))}
              </select>
            </div>
            <div>
              <label htmlFor="employeedetailpage-field-31" className="block text-xs font-semibold text-slate-700">Effective Date *</label>
              <input id="employeedetailpage-field-31" type="date" value={promoteForm.effective_from} onChange={(e) => setPromoteForm((p) => ({ ...p, effective_from: e.target.value }))} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label htmlFor="employeedetailpage-field-32" className="block text-xs font-semibold text-slate-700">Promotion / Change Notes</label>
              <input id="employeedetailpage-field-32" value={promoteForm.change_notes} onChange={(e) => setPromoteForm((p) => ({ ...p, change_notes: e.target.value }))} placeholder="e.g. Promoted to Senior Executive" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <div className="mt-4 flex justify-end gap-2">
              <button type="button" onClick={() => setShowPromoteModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button
                type="button"
                disabled={!promoteForm.designation_id || !promoteForm.effective_from || promoteMutation.isPending}
                onClick={() => promoteMutation.mutate()}
                className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50"
              >
                {promoteMutation.isPending ? 'Saving...' : 'Save Promotion'}
              </button>
            </div>
          </div>
        </div>
      )}
      <ConfirmDialog
        open={Boolean(confirmDeleteComp)}
        onClose={() => setConfirmDeleteComp(null)}
        onConfirm={() => {
          if (confirmDeleteComp) {
            deleteComponentMutation.mutate(confirmDeleteComp.id);
            setConfirmDeleteComp(null);
          }
        }}
        title="Delete Salary Component"
        description={
          confirmDeleteComp
            ? `Delete "${confirmDeleteComp.name}" globally? Existing historical salary structures are preserved (deactivated safely if previously referenced).`
            : ''
        }
        confirmLabel="Delete Component"
        loading={deleteComponentMutation.isPending}
      />
    </div>
  );
}
