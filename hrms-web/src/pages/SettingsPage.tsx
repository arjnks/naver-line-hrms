import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, Download, Edit3, HardDriveDownload, KeyRound } from 'lucide-react';
import { useState } from 'react';
import { BackupSummarizerCard } from '../components/BackupSummarizerCard';
import {
  Badge,
  Button,
  Card,
  CardHeader,
  EmptyState,
  Field,
  Input,
  Modal,
  PageHeader,
  Select,
  TableContainer,
  TableSkeleton,
  Textarea,
  useToast,
} from '../components/ui';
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
  const toast = useToast();

  const [editItem, setEditItem] = useState<SystemSettingItem | null>(null);
  const [advancedJson, setAdvancedJson] = useState(false);
  const [editValueStr, setEditValueStr] = useState('');
  const [editValueType, setEditValueType] = useState<'string' | 'number' | 'boolean'>('string');
  const [editStatus, setEditStatus] = useState('active');
  const [editJsonStr, setEditJsonStr] = useState('');
  const [downloadingBackup, setDownloadingBackup] = useState(false);
  const [backupToken, setBackupToken] = useState<string | null>(null);
  const [copiedToken, setCopiedToken] = useState(false);

  const settingsQuery = useQuery({
    queryKey: ['settings'],
    queryFn: async () => (await api.get<{ data: SystemSettingItem[] }>('/settings')).data.data,
  });

  const backupStatusQuery = useQuery({
    queryKey: ['backup-status'],
    queryFn: async () => (await api.get<{ data: BackupStatus }>('/backup/status')).data.data,
    enabled: isAdmin,
  });

  const openEditor = (item: SystemSettingItem) => {
    setEditItem(item);
    setEditJsonStr(JSON.stringify(item.value_json, null, 2));
    const hasScalarValue = 'value' in item.value_json && (
      typeof item.value_json.value === 'string' ||
      typeof item.value_json.value === 'number' ||
      typeof item.value_json.value === 'boolean'
    );
    if (hasScalarValue) {
      setAdvancedJson(false);
      const rawVal = item.value_json.value;
      setEditValueType(typeof rawVal === 'boolean' ? 'boolean' : typeof rawVal === 'number' ? 'number' : 'string');
      setEditValueStr(String(rawVal));
      setEditStatus(typeof item.value_json.status === 'string' ? item.value_json.status : 'active');
    } else {
      setAdvancedJson(true);
    }
  };

  const updateMutation = useMutation({
    mutationFn: async () => {
      if (!editItem) return;
      let payload: Record<string, unknown>;
      if (advancedJson) {
        payload = JSON.parse(editJsonStr) as Record<string, unknown>;
      } else {
        const coercedValue =
          editValueType === 'boolean'
            ? editValueStr === 'true'
            : editValueType === 'number'
              ? Number(editValueStr)
              : editValueStr;
        payload = {
          ...editItem.value_json,
          value: coercedValue,
          ...(typeof editItem.value_json.status === 'string' ? { status: editStatus } : {}),
        };
      }
      await api.put('/settings', {
        group_key: editItem.group_key,
        setting_key: editItem.setting_key,
        value_json: payload,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['settings'] });
      setEditItem(null);
      toast.success('Setting saved successfully.');
    },
    onError: (e) => toast.error(extractErrorMessage(e, 'Invalid value or save error.')),
  });

  const issueBackupTokenMutation = useMutation({
    mutationFn: async () => (await api.post<{ data: { token: string } }>('/backup/token')).data.data,
    onSuccess: (res) => {
      setBackupToken(res.token);
      setCopiedToken(false);
      toast.success('Weekly backup automation token generated. Paste it into ops/backup/backup-config.json.');
    },
    onError: (e) => toast.error(extractErrorMessage(e, 'Failed to generate backup token.')),
  });

  const handleDownloadBackup = async () => {
    setDownloadingBackup(true);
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
      toast.success(`Backup downloaded: ${filename}`);
    } catch (e) {
      toast.error(extractErrorMessage(e, 'Failed to download backup archive.'));
    } finally {
      setDownloadingBackup(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="System Policies & Settings"
        description="Configurable operational defaults and Admin-only weekly local backup archives."
      />

      {isAdmin && (
        <Card className="space-y-4">
          <CardHeader
            title={
              <span className="inline-flex items-center gap-2">
                <HardDriveDownload className="h-4 w-4 text-[var(--color-brand-orange)]" aria-hidden="true" />
                Weekly Local Backup (Admin Only)
                <Badge variant={backupStatusQuery.data?.is_overdue ? 'warning' : 'success'} dot>
                  {backupStatusQuery.data?.last_backup_at_utc
                    ? backupStatusQuery.data.is_overdue
                      ? `Overdue (${backupStatusQuery.data.days_since_last_backup}d ago)`
                      : 'Up to Date'
                    : 'Never Backed Up'}
                </Badge>
              </span>
            }
            description={
              <>
                Exports a ZIP archive containing JSON table snapshots (excluding passwords, sessions, and API tokens) plus uploaded employee documents. Automate weekly pulls via{' '}
                <code className="font-mono">ops/backup/install-weekly-backup.ps1</code>.
              </>
            }
            actions={
              <>
                <Button
                  variant="primary"
                  size="sm"
                  loading={downloadingBackup}
                  leftIcon={<Download className="h-3.5 w-3.5" />}
                  onClick={() => void handleDownloadBackup()}
                >
                  {downloadingBackup ? 'Building ZIP...' : 'Download Backup (.ZIP)'}
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  loading={issueBackupTokenMutation.isPending}
                  leftIcon={<KeyRound className="h-3.5 w-3.5" />}
                  onClick={() => issueBackupTokenMutation.mutate()}
                >
                  Generate Weekly Token
                </Button>
              </>
            }
          />

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 border-t border-[var(--color-border-default)] pt-4 text-xs">
            <div>
              <div className="text-[var(--color-text-secondary)]">Last Downloaded</div>
              <div className="font-semibold text-[var(--color-text-primary)] mt-0.5 tabular-nums">
                {backupStatusQuery.data?.last_backup_at_utc
                  ? new Date(backupStatusQuery.data.last_backup_at_utc).toLocaleString()
                  : 'No backup yet'}
              </div>
              <div className="text-[var(--color-text-secondary)] mt-0.5">
                {backupStatusQuery.data?.last_backup_by ? `By: ${backupStatusQuery.data.last_backup_by}` : 'Recommended: every 7 days'}
              </div>
            </div>
            <div>
              <div className="text-[var(--color-text-secondary)]">Last Archive Size</div>
              <div className="font-semibold text-[var(--color-text-primary)] mt-0.5 tabular-nums">
                {formatBytes(backupStatusQuery.data?.last_backup_size_bytes ?? null)}
              </div>
              <div className="text-[var(--color-text-secondary)] mt-0.5 font-mono" title={backupStatusQuery.data?.last_backup_filename ?? undefined}>
                {middleTruncate(backupStatusQuery.data?.last_backup_filename, 30)}
              </div>
            </div>
            <div>
              <div className="text-[var(--color-text-secondary)]">Contents Included</div>
              <div className="font-semibold text-[var(--color-text-primary)] mt-0.5 tabular-nums">
                {backupStatusQuery.data?.last_backup_tables_count ?? 0} tables / {backupStatusQuery.data?.last_backup_documents_count ?? 0} document(s)
              </div>
              <div className="text-[var(--color-text-secondary)] mt-0.5">Manifest + JSON + private documents</div>
            </div>
          </div>

          {backupToken && (
            <div className="rounded-[var(--radius-control)] border border-[var(--color-status-success-border)] bg-[var(--color-status-success-bg)] p-3 text-xs space-y-2">
              <div className="font-semibold text-[var(--color-status-success)]">
                Weekly Backup Token (shown once; paste into <code className="font-mono">ops/backup/backup-config.json</code>):
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <code className="flex-1 min-w-0 rounded border border-[var(--color-status-success-border)] bg-white px-2.5 py-1.5 font-mono text-xs break-all text-slate-900">
                  {backupToken}
                </code>
                <Button
                  variant="primary"
                  size="sm"
                  leftIcon={<Copy className="h-3.5 w-3.5" />}
                  onClick={() => {
                    void navigator.clipboard.writeText(backupToken);
                    setCopiedToken(true);
                  }}
                >
                  {copiedToken ? 'Copied' : 'Copy'}
                </Button>
              </div>
            </div>
          )}
        </Card>
      )}

      {isAdmin && <BackupSummarizerCard />}

      <TableContainer label="System settings">
        {settingsQuery.isLoading ? (
          <TableSkeleton rows={6} columns={canManage ? 5 : 4} />
        ) : settingsQuery.error ? (
          <div className="p-6 text-sm text-[var(--color-status-danger)]" role="alert">
            {extractErrorMessage(settingsQuery.error, 'Unable to load settings.')}
          </div>
        ) : !settingsQuery.data?.length ? (
          <EmptyState title="No settings found" description="System policies will appear once seeded." />
        ) : (
          <div className="overflow-x-auto"><table className="w-full min-w-[680px] text-left text-sm">
            <thead className="bg-[var(--color-background)] border-b border-[var(--color-border-default)] text-xs font-semibold uppercase tracking-wider text-[var(--color-text-secondary)]">
              <tr>
                <th className="px-4 py-3">Group</th>
                <th className="px-4 py-3">Setting Key</th>
                <th className="px-4 py-3">Value</th>
                <th className="px-4 py-3">Governance Status</th>
                {canManage && <th className="px-4 py-3 text-right">Action</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--color-border-default)]">
              {settingsQuery.data.map((item) => {
                const pending = item.value_json.status === 'pending_client_approval';
                return (
                  <tr key={item.id} className="hover:bg-[var(--color-surface-subtle)]/50">
                    <td className="px-4 py-3 font-mono text-xs text-[var(--color-text-secondary)]">{item.group_key}</td>
                    <td className="px-4 py-3 font-medium text-[var(--color-text-primary)]">{item.setting_key}</td>
                    <td className="px-4 py-3 font-mono text-xs text-[var(--color-text-strong)] max-w-sm">
                      {String(item.value_json.value ?? JSON.stringify(item.value_json))}
                    </td>
                    <td className="px-4 py-3">
                      <Badge variant={pending ? 'warning' : 'success'} dot>
                        {pending ? 'Pending Client Approval' : 'Baseline Active'}
                      </Badge>
                    </td>
                    {canManage && (
                      <td className="px-4 py-3 text-right">
                        <Button
                          variant="outline"
                          size="sm"
                          leftIcon={<Edit3 className="h-3 w-3" />}
                          onClick={() => openEditor(item)}
                        >
                          Edit
                        </Button>
                      </td>
                    )}
                  </tr>
                );
              })}
            </tbody>
          </table></div>
        )}
      </TableContainer>

      <Modal
        open={Boolean(editItem)}
        onClose={() => setEditItem(null)}
        title={editItem ? `Edit Setting: ${editItem.group_key}.${editItem.setting_key}` : 'Edit Setting'}
        description="Update policy values cleanly or toggle Advanced Raw JSON for nested structures."
        footer={
          <>
            <Button variant="outline" size="sm" onClick={() => setEditItem(null)}>
              Cancel
            </Button>
            <Button variant="primary" size="sm" loading={updateMutation.isPending} onClick={() => updateMutation.mutate()}>
              Save Setting
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          {!advancedJson ? (
            <>
              <Field label="Value">
                {({ id, describedBy }) =>
                  editValueType === 'boolean' ? (
                    <Select
                      id={id}
                      aria-describedby={describedBy}
                      value={editValueStr}
                      onChange={(e) => setEditValueStr(e.target.value)}
                    >
                      <option value="true">Enabled (true)</option>
                      <option value="false">Disabled (false)</option>
                    </Select>
                  ) : (
                    <Input
                      id={id}
                      aria-describedby={describedBy}
                      type={editValueType === 'number' ? 'number' : 'text'}
                      value={editValueStr}
                      onChange={(e) => setEditValueStr(e.target.value)}
                    />
                  )
                }
              </Field>
              {editItem && typeof editItem.value_json.status === 'string' && (
                <Field label="Governance Status">
                  {({ id }) => (
                    <Select id={id} value={editStatus} onChange={(e) => setEditStatus(e.target.value)}>
                      <option value="active">Baseline Active</option>
                      <option value="pending_client_approval">Pending Client Approval</option>
                    </Select>
                  )}
                </Field>
              )}
            </>
          ) : (
            <Field label="JSON Configuration">
              {({ id }) => (
                <Textarea
                  id={id}
                  value={editJsonStr}
                  onChange={(e) => setEditJsonStr(e.target.value)}
                  rows={8}
                  className="font-mono text-xs"
                />
              )}
            </Field>
          )}
          <button
            type="button"
            onClick={() => setAdvancedJson((v) => !v)}
            className="text-xs font-semibold text-[var(--color-brand-orange-text)] hover:underline cursor-pointer"
          >
            {advancedJson ? 'Switch to simple form' : 'Advanced: edit raw JSON'}
          </button>
        </div>
      </Modal>
    </div>
  );
}
