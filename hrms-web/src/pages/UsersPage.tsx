import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, EyeOff, KeyRound, Link2, Plus, Search, ShieldAlert, UserCheck, UserX, X } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { EmployeeRecord, PaginatedResponse, RoleInfo, UserRecord } from '../types/hrms';

const createUserSchema = z.object({
  employee_id: z.string().optional(),
  username: z.string().trim().min(3, 'Min 3 characters').regex(/^[a-zA-Z0-9._-]+$/, 'Only letters, numbers, ., _, -'),
  name: z.string().trim().min(2, 'Full name is required'),
  email: z.string().trim().email('Valid email required'),
  password: z.string().min(8, 'Min 8 characters with uppercase, lowercase, and number'),
  role_id: z.string().min(1, 'Select a role'),
});

type CreateUserForm = z.infer<typeof createUserSchema>;

export function UsersPage() {
  const { user: currentUser, hasPermission } = useAuth();
  const canManage = hasPermission('users.manage');
  const queryClient = useQueryClient();

  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('');
  const [page, setPage] = useState(1);
  const [showCreate, setShowCreate] = useState(false);
  const [confirmToggleUser, setConfirmToggleUser] = useState<UserRecord | null>(null);
  const [resetTarget, setResetTarget] = useState<UserRecord | null>(null);
  const [linkTarget, setLinkTarget] = useState<UserRecord | null>(null);
  const [selectedLinkEmpId, setSelectedLinkEmpId] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [showCreatePwd, setShowCreatePwd] = useState(false);
  const [showResetPwd, setShowResetPwd] = useState(false);
  const [actionError, setActionError] = useState<string | null>(null);

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    queryFn: async () => {
      const res = await api.get<{ data: RoleInfo[] }>('/roles');
      return res.data.data;
    },
  });

  const unlinkedEmployeesQuery = useQuery({
    queryKey: ['unlinked-employees'],
    queryFn: async () => {
      const res = await api.get<PaginatedResponse<EmployeeRecord>>('/employees', {
        params: { unlinked_only: 1, per_page: 100 },
      });
      return res.data.data;
    },
    enabled: canManage && (showCreate || linkTarget !== null),
  });

  const usersQuery = useQuery({
    queryKey: ['users', search, roleFilter, page],
    queryFn: async () => {
      const res = await api.get<PaginatedResponse<UserRecord>>('/users', {
        params: {
          search: search || undefined,
          role_id: roleFilter || undefined,
          page,
        },
      });
      return res.data;
    },
  });

  const {
    register,
    handleSubmit,
    setValue,
    reset,
    formState: { errors, isSubmitting },
  } = useForm<CreateUserForm>({
    resolver: zodResolver(createUserSchema),
  });

  const handleEmployeeSelect = (empIdStr: string) => {
    setValue('employee_id', empIdStr);
    if (!empIdStr) return;

    const emp = unlinkedEmployeesQuery.data?.find((e) => e.id === Number(empIdStr));
    if (!emp) return;

    setValue('name', emp.full_name, { shouldValidate: true });
    setValue('username', emp.employee_code.toLowerCase().replace(/[^a-z0-9._-]/g, '.'), { shouldValidate: true });
    if (emp.email) {
      setValue('email', emp.email, { shouldValidate: true });
    }
    const employeeRole = rolesQuery.data?.find((r) => r.name === 'employee');
    if (employeeRole) {
      setValue('role_id', String(employeeRole.id), { shouldValidate: true });
    }
  };

  const createMutation = useMutation({
    mutationFn: async (values: CreateUserForm) => {
      await api.post('/users', {
        username: values.username,
        name: values.name,
        email: values.email,
        password: values.password,
        role_id: Number(values.role_id),
        employee_id: values.employee_id ? Number(values.employee_id) : null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['users'] });
      await queryClient.invalidateQueries({ queryKey: ['unlinked-employees'] });
      setShowCreate(false);
      reset();
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to create user.')),
  });

  const toggleActiveMutation = useMutation({
    mutationFn: async (target: UserRecord) => {
      await api.patch(`/users/${target.id}`, { is_active: !target.is_active });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['users'] });
      setConfirmToggleUser(null);
      setActionError(null);
    },
    onError: (err) => {
      setActionError(extractErrorMessage(err, 'Failed to update user status.'));
      setConfirmToggleUser(null);
    },
  });

  const roleChangeMutation = useMutation({
    mutationFn: async ({ userId, roleId }: { userId: number; roleId: number }) => {
      await api.patch(`/users/${userId}`, { role_id: roleId });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['users'] });
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to update role.')),
  });

  const linkEmployeeMutation = useMutation({
    mutationFn: async () => {
      if (!linkTarget) return;
      await api.patch(`/users/${linkTarget.id}`, {
        employee_id: selectedLinkEmpId ? Number(selectedLinkEmpId) : null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['users'] });
      await queryClient.invalidateQueries({ queryKey: ['unlinked-employees'] });
      setLinkTarget(null);
      setSelectedLinkEmpId('');
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to link employee.')),
  });

  const resetPwdMutation = useMutation({
    mutationFn: async () => {
      if (!resetTarget) return;
      await api.post(`/users/${resetTarget.id}/reset-password`, { password: newPassword });
    },
    onSuccess: () => {
      setResetTarget(null);
      setNewPassword('');
      setActionError(null);
    },
    onError: (err) => setActionError(extractErrorMessage(err, 'Failed to reset password.')),
  });

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Users &amp; Role Access</h2>
          <p className="text-sm text-slate-500">
            Create login credentials for employees and administrative staff. All actions are logged immutably.
          </p>
        </div>

        {canManage && (
          <button
            type="button"
            onClick={() => {
              setActionError(null);
              reset();
              setShowCreate(true);
            }}
            className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] transition-colors cursor-pointer"
          >
            <Plus className="h-4 w-4" />
            Add User / Employee Login
          </button>
        )}
      </div>

      {actionError && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center justify-between">
          <span>{actionError}</span>
          <button type="button" onClick={() => setActionError(null)} className="text-rose-700 hover:text-rose-700">
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      {/* Filters */}
      <div className="flex flex-col sm:flex-row gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <div className="relative flex-1">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
          <input
            type="text"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            placeholder="Search by username, name, or email..."
            className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-[#0C1744]"
          />
        </div>
        <select
          value={roleFilter}
          onChange={(e) => {
            setRoleFilter(e.target.value);
            setPage(1);
          }}
          className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#0C1744]"
        >
          <option value="">All Roles</option>
          {rolesQuery.data?.map((r) => (
            <option key={r.id} value={r.id}>
              {r.label}
            </option>
          ))}
        </select>
      </div>

      {/* Table */}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {usersQuery.isLoading ? (
          <div className="p-8 text-center text-sm text-slate-500">Loading user accounts...</div>
        ) : usersQuery.error ? (
          <div className="p-8 text-center text-sm text-rose-600">
            {extractErrorMessage(usersQuery.error, 'Unable to load users.')}
          </div>
        ) : !usersQuery.data?.data.length ? (
          <div className="p-10 text-center text-sm text-slate-500">No user accounts matched your filter.</div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                  <th className="px-4 py-3">Username</th>
                  <th className="px-4 py-3">Name &amp; Email</th>
                  <th className="px-4 py-3">Linked Employee</th>
                  <th className="px-4 py-3">Role</th>
                  <th className="px-4 py-3">Status</th>
                  {canManage && <th className="px-4 py-3 text-right">Actions</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {usersQuery.data.data.map((u) => (
                  <tr key={u.id} className="hover:bg-slate-50/80">
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{u.username}</td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-800">{u.name}</div>
                      <div className="text-xs text-slate-500">{u.email}</div>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      {u.employee ? (
                        <span className="inline-flex items-center rounded bg-slate-100 px-2 py-0.5 font-medium text-[#0C1744]">
                          {u.employee.employee_code} - {u.employee.full_name}
                        </span>
                      ) : (
                        <span className="text-slate-600">System / Unlinked</span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      {canManage && u.id !== currentUser?.id ? (
                        <select
                          aria-label={`Role for ${u.username}`}
                          value={u.role_id}
                          disabled={roleChangeMutation.isPending}
                          onChange={(e) => roleChangeMutation.mutate({ userId: u.id, roleId: Number(e.target.value) })}
                          className="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700"
                        >
                          {rolesQuery.data?.map((r) => (
                            <option key={r.id} value={r.id}>
                              {r.label}
                            </option>
                          ))}
                        </select>
                      ) : (
                        <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-[#0C1744]">
                          {u.role?.label}
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                          u.is_active
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : 'bg-rose-50 text-rose-700 border border-rose-200'
                        }`}
                      >
                        {u.is_active ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    {canManage && (
                      <td className="px-4 py-3 text-right space-x-1.5">
                        <button
                          type="button"
                          onClick={() => {
                            setActionError(null);
                            setSelectedLinkEmpId(u.employee_id ? String(u.employee_id) : '');
                            setLinkTarget(u);
                          }}
                          className="inline-flex items-center gap-1 rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                          <Link2 className="h-3.5 w-3.5" />
                          Link
                        </button>
                        <button
                          type="button"
                          onClick={() => {
                            setActionError(null);
                            setResetTarget(u);
                          }}
                          className="inline-flex items-center gap-1 rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                          <KeyRound className="h-3.5 w-3.5" />
                          Reset
                        </button>
                        {u.id !== currentUser?.id && (
                          <button
                            type="button"
                            onClick={() => setConfirmToggleUser(u)}
                            className={`inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs font-medium cursor-pointer ${
                              u.is_active
                                ? 'border-rose-200 text-rose-700 hover:bg-rose-50'
                                : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50'
                            }`}
                          >
                            {u.is_active ? (
                              <>
                                <UserX className="h-3.5 w-3.5" /> Deactivate
                              </>
                            ) : (
                              <>
                                <UserCheck className="h-3.5 w-3.5" /> Activate
                              </>
                            )}
                          </button>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {usersQuery.data && usersQuery.data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-slate-200 bg-[#F4F6FA] px-4 py-3 text-xs text-slate-600">
            <span>
              Page {usersQuery.data.current_page} of {usersQuery.data.last_page} ({usersQuery.data.total} total)
            </span>
            <div className="space-x-2">
              <button type="button" disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="rounded border border-slate-300 bg-white px-2.5 py-1 disabled:opacity-50">
                Previous
              </button>
              <button type="button" disabled={page >= usersQuery.data.last_page} onClick={() => setPage((p) => p + 1)} className="rounded border border-slate-300 bg-white px-2.5 py-1 disabled:opacity-50">
                Next
              </button>
            </div>
          </div>
        )}
      </div>

      {/* Create User Modal */}
      {showCreate && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-base font-bold text-[#0C1744]">Create User / Employee Login</h3>
              <button type="button" onClick={() => setShowCreate(false)} className="text-slate-600 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSubmit((v) => createMutation.mutate(v))} className="space-y-3">
              <div>
                <label htmlFor="userspage-field-1" className="block text-xs font-semibold text-slate-700">
                  Link to Employee Profile (Optional)
                </label>
                <select id="userspage-field-1"
                  {...register('employee_id')}
                  onChange={(e) => handleEmployeeSelect(e.target.value)}
                  className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                >
                  <option value="">Standalone User (No Employee Profile)</option>
                  {unlinkedEmployeesQuery.data?.map((emp) => (
                    <option key={emp.id} value={emp.id}>
                      {emp.employee_code} - {emp.full_name} ({emp.department?.name})
                    </option>
                  ))}
                </select>
                <p className="mt-1 text-xs text-slate-500">
                  Selecting an employee pre-fills name, username, email, and Employee role.
                </p>
              </div>
              <div>
                <label htmlFor="userspage-field-2" className="block text-xs font-semibold text-slate-700">Username *</label>
                <input id="userspage-field-2"
                  {...register('username')}
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  placeholder="e.g. nl-0101 or ali.customs"
                />
                {errors.username && <p className="mt-1 text-xs text-rose-600">{errors.username.message}</p>}
              </div>
              <div>
                <label htmlFor="userspage-field-3" className="block text-xs font-semibold text-slate-700">Full Name *</label>
                <input id="userspage-field-3" {...register('name')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                {errors.name && <p className="mt-1 text-xs text-rose-600">{errors.name.message}</p>}
              </div>
              <div>
                <label htmlFor="userspage-field-4" className="block text-xs font-semibold text-slate-700">Email *</label>
                <input id="userspage-field-4" type="email" {...register('email')} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                {errors.email && <p className="mt-1 text-xs text-rose-600">{errors.email.message}</p>}
              </div>
              <div>
                <label htmlFor="userspage-field-5" className="block text-xs font-semibold text-slate-700">Role *</label>
                <select id="userspage-field-5" {...register('role_id')} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                  <option value="">Select role...</option>
                  {rolesQuery.data?.map((r) => (
                    <option key={r.id} value={r.id}>
                      {r.label}
                    </option>
                  ))}
                </select>
                {errors.role_id && <p className="mt-1 text-xs text-rose-600">{errors.role_id.message}</p>}
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Password *</label>
                <div className="relative mt-1">
                  <input type={showCreatePwd ? 'text' : 'password'} {...register('password')} className="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 text-sm" />
                  <button
                    type="button"
                    onClick={() => setShowCreatePwd((v) => !v)}
                    aria-label={showCreatePwd ? 'Hide password' : 'Show password'}
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-700 cursor-pointer"
                  >
                    {showCreatePwd ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                  </button>
                </div>
                {errors.password && <p className="mt-1 text-xs text-rose-600">{errors.password.message}</p>}
              </div>
              <div className="flex justify-end gap-2 pt-3">
                <button type="button" onClick={() => setShowCreate(false)} className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">
                  Cancel
                </button>
                <button type="submit" disabled={isSubmitting || createMutation.isPending} className="rounded-lg bg-[#0C1744] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1E2547] disabled:opacity-60">
                  {createMutation.isPending ? 'Creating...' : 'Create Login'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Link Employee Modal */}
      {linkTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl space-y-3">
            <h3 className="text-base font-bold text-[#0C1744]">Link Employee: {linkTarget.username}</h3>
            <select
              value={selectedLinkEmpId}
              onChange={(e) => setSelectedLinkEmpId(e.target.value)}
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            >
              <option value="">Unlinked (System Account)</option>
              {linkTarget.employee && (
                <option value={linkTarget.employee.id}>
                  {linkTarget.employee.employee_code} - {linkTarget.employee.full_name} (Current)
                </option>
              )}
              {unlinkedEmployeesQuery.data?.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.employee_code} - {emp.full_name}
                </option>
              ))}
            </select>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setLinkTarget(null)} className="rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                Cancel
              </button>
              <button type="button" disabled={linkEmployeeMutation.isPending} onClick={() => linkEmployeeMutation.mutate()} className="rounded-lg bg-[#0C1744] px-3.5 py-2 text-sm font-semibold text-white">
                Save Link
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Confirm Deactivate/Activate Dialog */}
      {confirmToggleUser && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <div className="flex items-center gap-3 text-amber-800 mb-3">
              <ShieldAlert className="h-5 w-5" />
              <h3 className="text-base font-bold text-[#0C1744]">
                Confirm {confirmToggleUser.is_active ? 'Deactivation' : 'Activation'}
              </h3>
            </div>
            <p className="text-sm text-slate-600">
              {confirmToggleUser.is_active
                ? `Deactivating "${confirmToggleUser.username}" immediately blocks login and revokes API tokens.`
                : `Re-activating "${confirmToggleUser.username}" restores portal login access.`}
            </p>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setConfirmToggleUser(null)} className="rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-medium text-slate-700">
                Cancel
              </button>
              <button type="button" disabled={toggleActiveMutation.isPending} onClick={() => toggleActiveMutation.mutate(confirmToggleUser)} className="rounded-lg bg-[#0C1744] px-3.5 py-2 text-sm font-semibold text-white hover:bg-[#1E2547]">
                Confirm
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Reset Password Dialog */}
      {resetTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <h3 className="text-base font-bold text-[#0C1744]">Reset Password: {resetTarget.username}</h3>
            <p className="mt-1 text-xs text-slate-500">Min 8 characters with uppercase, lowercase, and a number.</p>
            <div className="relative mt-3">
              <input
                type={showResetPwd ? 'text' : 'password'}
                value={newPassword}
                onChange={(e) => setNewPassword(e.target.value)}
                placeholder="New password"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 pr-10 text-sm"
              />
              <button
                type="button"
                onClick={() => setShowResetPwd((v) => !v)}
                aria-label={showResetPwd ? 'Hide password' : 'Show password'}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-700 cursor-pointer"
              >
                {showResetPwd ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
              </button>
            </div>
            <div className="mt-4 flex justify-end gap-2">
              <button
                type="button"
                onClick={() => {
                  setResetTarget(null);
                  setNewPassword('');
                }}
                className="rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-medium text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={resetPwdMutation.isPending || newPassword.length < 8}
                onClick={() => resetPwdMutation.mutate()}
                className="rounded-lg bg-[#C2410C] px-3.5 py-2 text-sm font-semibold text-white disabled:opacity-50"
              >
                Reset Password
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
