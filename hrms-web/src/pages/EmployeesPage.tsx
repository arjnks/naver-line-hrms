import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, FileSpreadsheet, Plus, Search, Upload, X } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router-dom';
import { z } from 'zod';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import { getRegionLabels } from '../lib/branch';
import type { DepartmentItem, DesignationItem, EmployeeRecord, PaginatedResponse } from '../types/hrms';

const createEmployeeSchema = z.object({
  employee_code: z.string().trim().min(1, 'Employee ID is required'),
  biometric_pin: z.string().trim().optional(),
  full_name: z.string().trim().min(2, 'Full name is required'),
  department_id: z.string().min(1, 'Department is required'),
  designation_id: z.string().min(1, 'Designation is required'),
  reporting_manager_id: z.string().optional(),
  employment_type: z.string().trim().min(1),
  date_of_joining: z.string().min(1, 'Date of joining is required'),
  passport_number: z.string().optional(),
  passport_expiry: z.string().optional(),
  visa_type: z.string().optional(),
  visa_expiry: z.string().optional(),
  emirates_id_number: z.string().optional(),
  emirates_id_expiry: z.string().optional(),
  phone: z.string().optional(),
  email: z.string().email('Valid email required').or(z.literal('')).optional(),
  residential_address: z.string().optional(),
  emergency_contact_name: z.string().optional(),
  emergency_contact_phone: z.string().optional(),
  bank_name: z.string().optional(),
  iban: z.string().optional(),
});

type CreateEmployeeForm = z.infer<typeof createEmployeeSchema>;

export function EmployeesPage() {
  const { region, hasPermission } = useAuth();
  const labels = getRegionLabels(region);
  const canManage = hasPermission('employees.manage');
  const queryClient = useQueryClient();

  const [search, setSearch] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const [showCreate, setShowCreate] = useState(false);
  const [showImport, setShowImport] = useState(false);
  const [csvFile, setCsvFile] = useState<File | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [importSuccess, setImportSuccess] = useState<string | null>(null);

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => {
      const res = await api.get<{ data: DepartmentItem[] }>('/departments');
      return res.data.data;
    },
  });

  const designationsQuery = useQuery({
    queryKey: ['designations'],
    queryFn: async () => {
      const res = await api.get<{ data: DesignationItem[] }>('/designations');
      return res.data.data;
    },
  });

  const employeesQuery = useQuery({
    queryKey: ['employees', search, departmentId, status, page],
    queryFn: async () => {
      const res = await api.get<PaginatedResponse<EmployeeRecord>>('/employees', {
        params: {
          search: search || undefined,
          department_id: departmentId || undefined,
          status: status || undefined,
          page,
        },
      });
      return res.data;
    },
  });

  const {
    register,
    handleSubmit,
    watch,
    reset,
    formState: { errors, isSubmitting },
  } = useForm<CreateEmployeeForm>({
    resolver: zodResolver(createEmployeeSchema),
    defaultValues: { employment_type: 'permanent' },
  });

  const selectedDeptId = watch('department_id');
  const filteredDesignations = (designationsQuery.data ?? []).filter(
    (d) => !selectedDeptId || d.department_id === Number(selectedDeptId),
  );

  const createMutation = useMutation({
    mutationFn: async (values: CreateEmployeeForm) => {
      const payload = {
        ...values,
        department_id: Number(values.department_id),
        designation_id: Number(values.designation_id),
        reporting_manager_id: values.reporting_manager_id ? Number(values.reporting_manager_id) : null,
        biometric_pin: values.biometric_pin || null,
        passport_expiry: values.passport_expiry || null,
        visa_expiry: values.visa_expiry || null,
        emirates_id_expiry: values.emirates_id_expiry || null,
        email: values.email || null,
        emergency_contact_name: values.emergency_contact_name || null,
        emergency_contact_phone: values.emergency_contact_phone || null,
      };
      await api.post('/employees', payload);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setShowCreate(false);
      reset({ employment_type: 'permanent' });
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to create employee.')),
  });

  const importMutation = useMutation({
    mutationFn: async () => {
      if (!csvFile) return;
      const fd = new FormData();
      fd.append('file', csvFile);
      const res = await api.post<{ data: { imported_count: number } }>('/employees/import-csv', fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      return res.data.data;
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['employees'] });
      setShowImport(false);
      setCsvFile(null);
      setActionError(null);
      setImportSuccess(`Imported ${res?.imported_count ?? 0} employee records.`);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'CSV import failed.')),
  });

  const downloadSampleCsv = () => {
    const csv =
      'employee_code,full_name,department_code,designation_title,date_of_joining,employment_type,phone,email,passport_number,passport_expiry,visa_expiry,emirates_id_number,emirates_id_expiry,bank_name,iban\n' +
      'NL-001,Ahmed Hassan,TRANS,Driver,2026-01-10,permanent,+971500000001,ahmed@naverline.ae,P123456,2029-01-01,2028-01-01,784-1990-1111111-1,2028-01-01,Emirates NBD,AE070331234567890123456\n';
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'naver-line-employees-template.csv';
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Employee Directory</h2>
          <p className="text-sm text-slate-500">
            Centralized employee records. Compensation data is isolated to authorized finance roles.
          </p>
        </div>

        {canManage && (
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setShowImport(true);
              }}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              <Upload className="h-4 w-4" />
              Import CSV
            </button>
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setShowCreate(true);
              }}
              className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
            >
              <Plus className="h-4 w-4" />
              Add Employee
            </button>
          </div>
        )}
      </div>

      {importSuccess && (
        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between">
          <span>{importSuccess}</span>
          <button type="button" onClick={() => setImportSuccess(null)}>
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      {actionError && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center justify-between">
          <span>{actionError}</span>
          <button type="button" onClick={() => setActionError(null)}>
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      {/* Filters */}
      <div className="grid grid-cols-1 sm:grid-cols-4 gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <div className="relative sm:col-span-2">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
          <input
            type="text"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            placeholder="Search by Employee ID, BioTime PIN, name, phone, email..."
            className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm"
          />
        </div>
        <select
          value={departmentId}
          onChange={(e) => {
            setDepartmentId(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        >
          <option value="">All Departments</option>
          {departmentsQuery.data?.map((d) => (
            <option key={d.id} value={d.id}>
              {d.name}
            </option>
          ))}
        </select>
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
        >
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="resigned">Resigned</option>
          <option value="terminated">Terminated</option>
        </select>
      </div>

      {/* Table */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {employeesQuery.isLoading ? (
          <div className="p-8 text-center text-sm text-slate-500">Loading employees...</div>
        ) : employeesQuery.error ? (
          <div className="p-8 text-center text-sm text-rose-600">
            {extractErrorMessage(employeesQuery.error, 'Unable to load employees.')}
          </div>
        ) : !employeesQuery.data?.data.length ? (
          <div className="p-10 text-center text-sm text-slate-500">
            No employees found matching your filter.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                  <th className="px-4 py-3">Emp ID</th>
                  <th className="px-4 py-3">Full Name</th>
                  <th className="px-4 py-3">Department &amp; Role</th>
                  <th className="px-4 py-3">Joined</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Profile</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {employeesQuery.data.data.map((emp) => (
                  <tr key={emp.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-mono text-xs font-semibold text-[#0C1744] tabular-nums">
                      <div>{emp.employee_code}</div>
                      {emp.biometric_pin && (
                        <div className="text-xs font-normal text-slate-500">PIN: {emp.biometric_pin}</div>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-slate-800">{emp.full_name}</div>
                      <div className="text-xs text-slate-500">{emp.email ?? emp.phone ?? '-'}</div>
                    </td>
                    <td className="px-4 py-3">
                      <div className="text-slate-800">{emp.department?.name}</div>
                      <div className="text-xs text-slate-500">{emp.designation?.title}</div>
                    </td>
                    <td className="px-4 py-3 text-xs text-slate-600 tabular-nums">
                      {emp.date_of_joining?.slice(0, 10)}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                          emp.employment_status === 'active'
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : 'bg-rose-50 text-rose-700 border border-rose-200'
                        }`}
                      >
                        {emp.employment_status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Link
                        to={`/employees/${emp.id}`}
                        className="inline-flex items-center gap-1 rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-[#0C1744] hover:bg-slate-100"
                      >
                        <Eye className="h-3.5 w-3.5" />
                        View
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {employeesQuery.data && employeesQuery.data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-slate-200 bg-[#F4F6FA] px-4 py-3 text-xs text-slate-600">
            <span>
              Page {employeesQuery.data.current_page} of {employeesQuery.data.last_page} ({employeesQuery.data.total} total)
            </span>
            <div className="space-x-2">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
                className="rounded border border-slate-300 bg-white px-2.5 py-1 disabled:opacity-50"
              >
                Previous
              </button>
              <button
                type="button"
                disabled={page >= employeesQuery.data.last_page}
                onClick={() => setPage((p) => p + 1)}
                className="rounded border border-slate-300 bg-white px-2.5 py-1 disabled:opacity-50"
              >
                Next
              </button>
            </div>
          </div>
        )}
      </div>

      {/* Create Employee Modal */}
      {showCreate && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-base font-bold text-[#0C1744]">Add Employee Profile</h3>
              <button type="button" onClick={() => setShowCreate(false)} className="text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>

            <form onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
              <div>
                <label htmlFor="employeespage-field-1" className="block text-xs font-semibold text-slate-700">Employee ID *</label>
                <input id="employeespage-field-1" {...register('employee_code')} placeholder="NL-0101" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
                {errors.employee_code && <p className="mt-1 text-xs text-rose-600">{errors.employee_code.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-2" className="block text-xs font-semibold text-slate-700">BioTime PIN</label>
                <input id="employeespage-field-2" {...register('biometric_pin')} placeholder="Optional" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div className="sm:col-span-2">
                <label htmlFor="employeespage-field-3" className="block text-xs font-semibold text-slate-700">Full Name *</label>
                <input id="employeespage-field-3" {...register('full_name')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
                {errors.full_name && <p className="mt-1 text-xs text-rose-600">{errors.full_name.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-4" className="block text-xs font-semibold text-slate-700">Department *</label>
                <select id="employeespage-field-4" {...register('department_id')} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  <option value="">Select department...</option>
                  {departmentsQuery.data?.map((d) => (
                    <option key={d.id} value={d.id}>{d.name}</option>
                  ))}
                </select>
                {errors.department_id && <p className="mt-1 text-xs text-rose-600">{errors.department_id.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-5" className="block text-xs font-semibold text-slate-700">Designation *</label>
                <select id="employeespage-field-5" {...register('designation_id')} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                  <option value="">Select designation...</option>
                  {filteredDesignations.map((des) => (
                    <option key={des.id} value={des.id}>{des.title}</option>
                  ))}
                </select>
                {errors.designation_id && <p className="mt-1 text-xs text-rose-600">{errors.designation_id.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-6" className="block text-xs font-semibold text-slate-700">Date of Joining *</label>
                <input id="employeespage-field-6" type="date" {...register('date_of_joining')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
                {errors.date_of_joining && <p className="mt-1 text-xs text-rose-600">{errors.date_of_joining.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-7" className="block text-xs font-semibold text-slate-700">Employment Type</label>
                <input id="employeespage-field-7" {...register('employment_type')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-8" className="block text-xs font-semibold text-slate-700">Passport Number</label>
                <input id="employeespage-field-8" {...register('passport_number')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-9" className="block text-xs font-semibold text-slate-700">Passport Expiry</label>
                <input id="employeespage-field-9" type="date" {...register('passport_expiry')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-10" className="block text-xs font-semibold text-slate-700">{labels.visaTypeLabel}</label>
                <input id="employeespage-field-10" {...register('visa_type')} placeholder="e.g. Employment" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-11" className="block text-xs font-semibold text-slate-700">{labels.visaExpiryLabel}</label>
                <input id="employeespage-field-11" type="date" {...register('visa_expiry')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-12" className="block text-xs font-semibold text-slate-700">{labels.idDocNumberLabel}</label>
                <input id="employeespage-field-12" {...register('emirates_id_number')} placeholder={labels.idDocPlaceholder} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-13" className="block text-xs font-semibold text-slate-700">{labels.idDocExpiryLabel}</label>
                <input id="employeespage-field-13" type="date" {...register('emirates_id_expiry')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-14" className="block text-xs font-semibold text-slate-700">Phone</label>
                <input id="employeespage-field-14" {...register('phone')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-15" className="block text-xs font-semibold text-slate-700">Email</label>
                <input id="employeespage-field-15" type="email" {...register('email')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
                {errors.email && <p className="mt-1 text-xs text-rose-600">{errors.email.message}</p>}
              </div>
              <div>
                <label htmlFor="employeespage-field-16" className="block text-xs font-semibold text-slate-700">Bank Name</label>
                <input id="employeespage-field-16" {...register('bank_name')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-17" className="block text-xs font-semibold text-slate-700">{labels.bankCodeLabel}</label>
                <input id="employeespage-field-17" {...register('iban')} placeholder={labels.bankCodePlaceholder} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-ec-name" className="block text-xs font-semibold text-slate-700">Emergency Contact Name</label>
                <input id="employeespage-field-ec-name" {...register('emergency_contact_name')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="employeespage-field-ec-phone" className="block text-xs font-semibold text-slate-700">Emergency Contact Number</label>
                <input id="employeespage-field-ec-phone" {...register('emergency_contact_phone')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div className="sm:col-span-2">
                <label htmlFor="employeespage-field-18" className="block text-xs font-semibold text-slate-700">Residential Address</label>
                <textarea id="employeespage-field-18" {...register('residential_address')} rows={2} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>

              <div className="sm:col-span-2 flex justify-end gap-2 pt-3">
                <button type="button" onClick={() => setShowCreate(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">
                  Cancel
                </button>
                <button type="submit" disabled={isSubmitting || createMutation.isPending} className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white">
                  {createMutation.isPending ? 'Saving...' : 'Create Employee'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* CSV Import Modal */}
      {showImport && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between mb-3">
              <h3 className="text-base font-bold text-[#0C1744]">Import Employees (CSV)</h3>
              <button type="button" onClick={() => setShowImport(false)} className="text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <p className="text-xs text-slate-500 mb-4">
              Imports run atomically: if any row fails validation, the entire batch rolls back cleanly.
            </p>
            <button
              type="button"
              onClick={downloadSampleCsv}
              className="mb-4 inline-flex items-center gap-1.5 text-xs font-semibold text-[#B94800] hover:underline cursor-pointer"
            >
              <FileSpreadsheet className="h-4 w-4" />
              Download CSV Template
            </button>
            <input
              type="file"
              accept=".csv,text/csv"
              onChange={(e) => setCsvFile(e.target.files?.[0] ?? null)}
              className="block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:font-semibold file:text-[#0C1744]"
            />
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setShowImport(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm">
                Cancel
              </button>
              <button
                type="button"
                disabled={!csvFile || importMutation.isPending}
                onClick={() => importMutation.mutate()}
                className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
              >
                {importMutation.isPending ? 'Importing...' : 'Upload & Import'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
