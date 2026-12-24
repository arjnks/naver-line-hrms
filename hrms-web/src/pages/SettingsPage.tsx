import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, Download, Edit3, HardDriveDownload, KeyRound, X } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import { middleTruncate } from '../lib/format';
import type { SystemSettingItem } from '../types/hrms';

interface BackupStatus {
  last_backup_at_utc: string | null;
  last_backup_by: string | null;
  last_backup_filename: string | null;
  last_backup_size_bytes: number | null;
  last_backup_tables_count: number | null;
  last_backup_documents_count: number | null;
  recommended_interval_days: number;
  days_since_last_backup: number | null;
  is_overdue: boolean;
}

function formatBytes(bytes: number | null): string {
  if (!bytes || bytes <= 0) return '-';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function SettingsPage() {
  const { user, hasPermission } = useAuth();
  const isAdmin = user?.role?.name === 'admin';
  const canManage = hasPermission('settings.manage');
  const queryClient = useQueryClient();

  const [editItem, setEditItem] = useState<SystemSettingItem | null>(null);
  const [editJsonStr, setEditJsonStr] = useState('');
  const [downloadingBackup, setDownloadingBackup] = useState(false);
  const [backupToken, setBackupToken] = useState<string | null>(null);
  const [copiedToken, setCopiedToken] = useState(false);
  const [backupMsg, setBackupMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const backupStatusQuery = useQuery({
    queryKey: ['backup-status'],
    queryFn: async () => (await api.get<{ data: BackupStatus }>('/backup/status')).data.data,
    enabled: isAdmin,
  });

  const issueBackupTokenMutation = useMutation({
    mutationFn: async () => (await api.post<{ data: { token: string } }>('/backup/token')).data.data,
    onSuccess: (res) => {
      setBackupToken(res.token);
      setCopiedToken(false);
      setErr(null);
      setBackupMsg('Weekly backup automation token generated. Paste it into ops/backup/backup-config.json on your PC.');
    },
    onError: (e) => setErr(extractErrorMessage(e, 'Failed to generate backup token.')),
  });

  const handleDownloadBackup = async () => {
    setDownloadingBackup(true);
    setErr(null);
    setBackupMsg(null);
    try {
      const response = await api.get<Blob>('/backup/download', {
        responseType: 'blob',
        headers: { Accept: '*/*' },
        timeout: 120000,
      });
      const disposition = String(response.headers['content-disposition'] ?? '');
      const match = disposition.match(/filename="?([^"]+)"?/i);
      const headerFilename = String(response.headers['x-backup-filename'] ?? '');
      const filename = match?.[1] || headerFilename || `naver-line-hrms-backup-${new Date().toISOString().slice(0, 10)}.zip`;
      const url = URL.createObjectURL(response.data);
      const link = document.createElement('a');
      link.href = url;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      await queryClient.invalidateQueries({ queryKey: ['backup-status'] });
      setBackupMsg(`Backup downloaded: ${filename}`);
    } catch (e) {
      setErr(extractErrorMessage(e, 'Failed to download backup archive.'));
    } finally {
      setDownloadingBackup(false);
    }
  };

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

      {backupMsg && (
        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-800 flex justify-between">
          <span>{backupMsg}</span>
          <button type="button" onClick={() => setBackupMsg(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      {isAdmin && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
              <div className="flex items-center gap-2">
                <HardDriveDownload className="h-4 w-4 text-[#FF6800]" />
                <h3 className="text-base font-bold text-[#0C1744]">Weekly Local Backup (Admin Only)</h3>
                <span
                  className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                    backupStatusQuery.data?.is_overdue
                      ? 'bg-amber-50 text-amber-800 border border-amber-200'
                      : 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                  }`}
                >
                  {backupStatusQuery.data?.last_backup_at_utc
                    ? backupStatusQuery.data.is_overdue
                      ? `Overdue (${backupStatusQuery.data.days_since_last_backup}d ago)`
                      : 'Up to Date'
                    : 'Never Backed Up'}
                </span>
              </div>
              <p className="text-xs text-slate-500 mt-1">
                Downloads a ZIP archive containing JSON snapshots of all database tables (excluding passwords, sessions, and API tokens) plus uploaded employee documents. Store copies locally or automate weekly pulls using <code className="font-mono">ops/backup/install-weekly-backup.ps1</code>.
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                disabled={downloadingBackup}
                onClick={() => void handleDownloadBackup()}
                className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1E2547] disabled:opacity-60 cursor-pointer"
              >
                <Download className="h-3.5 w-3.5" />
                {downloadingBackup ? 'Building ZIP...' : 'Download Backup (.ZIP)'}
              </button>
              <button
                type="button"
                disabled={issueBackupTokenMutation.isPending}
                onClick={() => issueBackupTokenMutation.mutate()}
                className="inline-flex items-center gap-1.5 rounded-lg border border-[#FF6800] bg-white px-3 py-2 text-xs font-semibold text-[#FF6800] hover:bg-orange-50 disabled:opacity-60 cursor-pointer"
              >
                <KeyRound className="h-3.5 w-3.5" />
                Generate Weekly Token
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
              <div className="text-slate-500">Last Downloaded</div>
              <div className="font-semibold text-[#0C1744] mt-0.5 tabular-nums">
                {backupStatusQuery.data?.last_backup_at_utc
                  ? new Date(backupStatusQuery.data.last_backup_at_utc).toLocaleString()
                  : 'No backup yet'}
              </div>
              <div className="text-slate-500 mt-0.5">
                {backupStatusQuery.data?.last_backup_by ? `By: ${backupStatusQuery.data.last_backup_by}` : 'Recommended: every 7 days'}
              </div>
            </div>
            <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
              <div className="text-slate-500">Last Archive Size</div>
              <div className="font-semibold text-[#0C1744] mt-0.5 tabular-nums">
                {formatBytes(backupStatusQuery.data?.last_backup_size_bytes ?? null)}
              </div>
              <div className="text-slate-500 mt-0.5 font-mono" title={backupStatusQuery.data?.last_backup_filename ?? undefined}>
                {middleTruncate(backupStatusQuery.data?.last_backup_filename, 30)}
              </div>
            </div>
            <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
              <div className="text-slate-500">Contents Included</div>
              <div className="font-semibold text-[#0C1744] mt-0.5 tabular-nums">
                {backupStatusQuery.data?.last_backup_tables_count ?? 0} tables / {backupStatusQuery.data?.last_backup_documents_count ?? 0} document(s)
              </div>
              <div className="text-slate-500 mt-0.5">Manifest + JSON + private documents</div>
            </div>
          </div>

          {backupToken && (
            <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs space-y-2">
              <div className="font-bold text-emerald-900">
                Weekly Backup Token (shown once; paste into <code className="font-mono">ops/backup/backup-config.json</code>):
              </div>
              <div className="flex items-center gap-2">
                <code className="flex-1 rounded border border-emerald-300 bg-white px-2.5 py-1.5 font-mono text-xs break-all text-slate-800">
                  {backupToken}
                </code>
                <button
                  type="button"
                  onClick={() => {
                    void navigator.clipboard.writeText(backupToken);
                    setCopiedToken(true);
                  }}
                  className="inline-flex items-center gap-1 rounded bg-emerald-700 px-2.5 py-1.5 font-semibold text-white cursor-pointer"
                >
                  <Copy className="h-3.5 w-3.5" />
                  {copiedToken ? 'Copied' : 'Copy'}
                </button>
              </div>
            </div>
          )}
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
            <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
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
