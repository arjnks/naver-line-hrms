import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit3, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { SystemSettingItem } from '../types/hrms';

export function SettingsPage() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission('settings.manage');
  const queryClient = useQueryClient();

  const [editItem, setEditItem] = useState<SystemSettingItem | null>(null);
  const [editJsonStr, setEditJsonStr] = useState('');
  const [err, setErr] = useState<string | null>(null);

  const settingsQuery = useQuery({
    queryKey: ['settings'],
    queryFn: async () => (await api.get<{ data: SystemSettingItem[] }>('/settings')).data.data,
  });

  const updateMutation = useMutation({
    mutationFn: async () => {
      if (!editItem) return;
      const parsed = JSON.parse(editJsonStr) as Record<string, unknown>;
      await api.put('/settings', {
        group_key: editItem.group_key,
        setting_key: editItem.setting_key,
        value_json: parsed,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['settings'] });
      setEditItem(null);
      setErr(null);
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Invalid JSON or save error.')),
  });

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-xl font-bold text-[#0C1744]">System Policies &amp; Settings</h2>
        <p className="text-sm text-slate-500">
          Configurable operational defaults. Unconfirmed rules remain tagged pending client sign-off.
        </p>
      </div>

      {err && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 flex justify-between">
          <span>{err}</span>
          <button type="button" onClick={() => setErr(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      {settingsQuery.isLoading ? (
        <div className="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Loading configuration...</div>
      ) : settingsQuery.error ? (
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-700">
          {extractErrorMessage(settingsQuery.error, 'Unable to load settings.')}
        </div>
      ) : (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          <table className="w-full text-left text-sm">
            <thead className="bg-[#F8F8F8] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
              <tr>
                <th className="px-4 py-3">Group</th>
                <th className="px-4 py-3">Setting Key</th>
                <th className="px-4 py-3">Value</th>
                <th className="px-4 py-3">Governance Status</th>
                {canManage && <th className="px-4 py-3 text-right">Edit</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {settingsQuery.data?.map((item) => {
                const pending = item.value_json.status === 'pending_client_approval';
                return (
                  <tr key={item.id}>
                    <td className="px-4 py-3 font-mono text-xs text-slate-600">{item.group_key}</td>
                    <td className="px-4 py-3 font-medium text-[#0C1744]">{item.setting_key}</td>
                    <td className="px-4 py-3 font-mono text-xs text-slate-700">
                      {String(item.value_json.value ?? JSON.stringify(item.value_json))}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${
                          pending
                            ? 'bg-amber-50 text-amber-800 border border-amber-200'
                            : 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                        }`}
                      >
                        {pending ? 'Pending Client Approval' : 'Baseline Active'}
                      </span>
                    </td>
                    {canManage && (
                      <td className="px-4 py-3 text-right">
                        <button
                          type="button"
                          onClick={() => {
                            setEditItem(item);
                            setEditJsonStr(JSON.stringify(item.value_json, null, 2));
                          }}
                          className="inline-flex items-center gap-1 rounded border border-slate-200 px-2.5 py-1 text-xs font-medium text-[#0C1744] hover:bg-slate-100 cursor-pointer"
                        >
                          <Edit3 className="h-3 w-3" /> Edit
                        </button>
                      </td>
                    )}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {editItem && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">
              Edit Setting: {editItem.group_key}.{editItem.setting_key}
            </h3>
            <textarea
              value={editJsonStr}
              onChange={(e) => setEditJsonStr(e.target.value)}
              rows={5}
              className="w-full rounded-lg border border-slate-300 p-3 font-mono text-xs"
            />
            <div className="flex justify-end gap-2">
              <button type="button" onClick={() => setEditItem(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={updateMutation.isPending} onClick={() => updateMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 font-semibold text-white">
                Save Setting
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
