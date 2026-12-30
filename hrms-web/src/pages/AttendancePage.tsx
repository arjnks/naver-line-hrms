import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Calendar, Check, Clock, Copy, Download, FileSpreadsheet, KeyRound, Lock, Plus, RefreshCw, Search, Upload, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type {
  AttendanceCorrectionItem,
  AttendanceDailyItem,
  AttendanceStatusItem,
  BiometricDeviceItem,
  BiometricSyncLogItem,
  BioTimeRelayStatus,
  DepartmentItem,
  EmployeeRecord,
  HolidayItem,
  MonthlyAttendanceSummaryRow,
  PaginatedResponse,
  ShiftScheduleItem,
} from '../types/hrms';

type AttTab = 'daily' | 'corrections' | 'summary' | 'policies';

function formatMinutes(mins: number): string {
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return `${h}h ${String(m).padStart(2, '0')}m`;
}

export function AttendancePage() {
  const { branch, timezone, hasPermission } = useAuth();
  const canManage = hasPermission('attendance.manage');
  const canApprove = hasPermission('attendance.correct_approve');
  const canViewSync = hasPermission('biotime.view');
  const canViewShifts = hasPermission('attendance.view_all', 'attendance.view_team', 'attendance.manage');
  const queryClient = useQueryClient();

  const [tab, setTab] = useState<AttTab>('daily');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [dailySearch, setDailySearch] = useState('');
  const [page, setPage] = useState(1);
  const [isExportingDaily, setIsExportingDaily] = useState(false);

  const now = new Date();
  const [summaryYear, setSummaryYear] = useState(now.getFullYear());
  const [summaryMonth, setSummaryMonth] = useState(now.getMonth() + 1);

  const [showManualModal, setShowManualModal] = useState(false);
  const [manualEmpId, setManualEmpId] = useState('');
  const [manualDate, setManualDate] = useState('');
  const [manualIn, setManualIn] = useState('');
  const [manualOut, setManualOut] = useState('');
  const [manualStatus, setManualStatus] = useState('');
  const [manualNotes, setManualNotes] = useState('');

  const [corrTarget, setCorrTarget] = useState<AttendanceDailyItem | null>(null);
  const [corrIn, setCorrIn] = useState('');
  const [corrOut, setCorrOut] = useState('');
  const [corrStatus, setCorrStatus] = useState('');
  const [corrReason, setCorrReason] = useState('');

  const [reviewTarget, setReviewTarget] = useState<AttendanceCorrectionItem | null>(null);
  const [reviewNotes, setReviewNotes] = useState('');

  const [showShiftModal, setShowShiftModal] = useState(false);
  const [shiftName, setShiftName] = useState('');
  const [shiftDeptId, setShiftDeptId] = useState('');
  const [shiftStart, setShiftStart] = useState('09:00');
  const [shiftEnd, setShiftEnd] = useState('18:00');
  const [shiftOvernight, setShiftOvernight] = useState(false);
  const [shiftGraceLate, setShiftGraceLate] = useState('15');
  const [shiftWeeklyOff, setShiftWeeklyOff] = useState<string[]>(['sunday']);

  const [holidayDate, setHolidayDate] = useState('');
  const [holidayName, setHolidayName] = useState('');

  const [punchCsvFile, setPunchCsvFile] = useState<File | null>(null);
  const [relayToken, setRelayToken] = useState<string | null>(null);
  const [copiedRelayToken, setCopiedRelayToken] = useState(false);
  const trackedPendingIdRef = useRef<string | null>(null);
  const [actionMsg, setActionMsg] = useState<string | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await api.get<{ data: DepartmentItem[] }>('/departments')).data.data,
    enabled: canViewShifts,
  });

  const statusesQuery = useQuery({
    queryKey: ['attendance-statuses'],
    queryFn: async () => (await api.get<{ data: AttendanceStatusItem[] }>('/attendance/statuses')).data.data,
  });

  const employeesQuery = useQuery({
    queryKey: ['employees-lookup'],
    queryFn: async () => (await api.get<PaginatedResponse<EmployeeRecord>>('/employees', { params: { per_page: 100 } })).data.data,
    enabled: canManage,
  });

  const dailyQuery = useQuery({
    queryKey: ['attendance-daily', dateFrom, dateTo, statusFilter, departmentId, dailySearch, page],
    queryFn: async () =>
      (
        await api.get<PaginatedResponse<AttendanceDailyItem>>('/attendance/daily', {
          params: {
            date_from: dateFrom || undefined,
            date_to: dateTo || undefined,
            status: statusFilter || undefined,
            department_id: departmentId || undefined,
            search: dailySearch.trim() || undefined,
            page,
          },
        })
      ).data,
    enabled: tab === 'daily',
  });

  const correctionsQuery = useQuery({
    queryKey: ['attendance-corrections'],
    queryFn: async () => (await api.get<PaginatedResponse<AttendanceCorrectionItem>>('/attendance/corrections')).data,
    enabled: tab === 'corrections',
  });

  const summaryQuery = useQuery({
    queryKey: ['attendance-summary', summaryYear, summaryMonth, departmentId],
    queryFn: async () =>
      (
        await api.get<{ year: number; month: number; data: MonthlyAttendanceSummaryRow[] }>(
          '/attendance/monthly-summary',
          { params: { year: summaryYear, month: summaryMonth, department_id: departmentId || undefined } },
        )
      ).data,
    enabled: tab === 'summary',
  });

  const shiftsQuery = useQuery({
    queryKey: ['attendance-shifts'],
    queryFn: async () => (await api.get<{ data: ShiftScheduleItem[] }>('/attendance/shifts')).data.data,
    enabled: tab === 'policies' && canViewShifts,
  });

  const holidaysQuery = useQuery({
    queryKey: ['attendance-holidays'],
    queryFn: async () => (await api.get<{ data: HolidayItem[] }>('/attendance/holidays')).data.data,
    enabled: tab === 'policies',
  });

  const syncLogsQuery = useQuery({
    queryKey: ['attendance-sync-logs'],
    queryFn: async () =>
      (
        await api.get<{
          biotime_live_agent_status: string;
          relay: BioTimeRelayStatus;
          devices: BiometricDeviceItem[];
          unmapped_pins: Array<{ biometric_pin: string; punch_count: number; latest_punch_utc: string }>;
          logs: BiometricSyncLogItem[];
        }>('/attendance/sync-logs')
      ).data,
    enabled: canViewSync || canManage,
    refetchInterval: (query) => (query.state.data?.relay?.pending_request?.status === 'pending' ? 3000 : false),
  });

  useEffect(() => {
    const req = syncLogsQuery.data?.relay?.pending_request;
    if (!req) return;
    if (req.status === 'pending') {
      trackedPendingIdRef.current = req.id;
    } else if (req.status === 'completed' && trackedPendingIdRef.current === req.id) {
      trackedPendingIdRef.current = null;
      void queryClient.invalidateQueries({ queryKey: ['attendance-daily'] });
      void queryClient.invalidateQueries({ queryKey: ['attendance-summary'] });
      const s = req.summary;
      setActionMsg(
        `BioTime sync completed: ${s?.inserted ?? 0} inserted, ${s?.duplicates ?? 0} duplicates, ${s?.days_processed ?? 0} attendance day(s) updated.${
          s?.unmapped_pins?.length ? ` Unmapped BioTime PINs: ${s.unmapped_pins.join(', ')}` : ''
        }`,
      );
    }
  }, [syncLogsQuery.data?.relay?.pending_request, queryClient]);

  const requestSyncMutation = useMutation({
    mutationFn: async (sinceDate?: string) => {
      return (
        await api.post<{ data: BioTimeRelayStatus }>('/attendance/biotime-sync-request', sinceDate ? { since_date: sinceDate } : {})
      ).data.data;
    },
    onSuccess: async (relay) => {
      if (relay.pending_request?.id) {
        trackedPendingIdRef.current = relay.pending_request.id;
      }
      await queryClient.invalidateQueries({ queryKey: ['attendance-sync-logs'] });
      setErrorMsg(null);
      setActionMsg(
        relay.agent_online
          ? `BioTime refresh queued. ${branch.shortLabel} office relay picks up requests within 30 seconds.`
          : `BioTime refresh queued, but the ${branch.shortLabel} office relay agent appears offline. It will run automatically when the ${branch.shortLabel} PC is online.`,
      );
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to queue BioTime refresh.')),
  });

  const issueRelayTokenMutation = useMutation({
    mutationFn: async () => (await api.post<{ data: { token: string } }>('/attendance/biotime-relay/token')).data.data,
    onSuccess: (res) => {
      setRelayToken(res.token);
      setCopiedRelayToken(false);
      setErrorMsg(null);
      setActionMsg(`New BioTime relay token issued. Copy it into config.json on the ${branch.shortLabel} PC.`);
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to issue relay token.')),
  });

  const reprocessUnmappedMutation = useMutation({
    mutationFn: async () =>
      (await api.post<{ data: { days_processed: number; remaining_unmapped: number } }>('/attendance/reprocess-unmapped'))
        .data.data,
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-sync-logs'] });
      await queryClient.invalidateQueries({ queryKey: ['attendance-daily'] });
      await queryClient.invalidateQueries({ queryKey: ['attendance-summary'] });
      setErrorMsg(null);
      setActionMsg(
        `Processed ${res.days_processed} attendance day(s) from mapped BioTime PINs. Remaining unmapped PINs: ${res.remaining_unmapped}.`,
      );
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to reprocess unmapped punches.')),
  });

  const manualMutation = useMutation({
    mutationFn: async () => {
      await api.post('/attendance/daily', {
        employee_id: Number(manualEmpId),
        attendance_date: manualDate,
        check_in_dubai: manualIn || null,
        check_out_dubai: manualOut || null,
        status: manualStatus || null,
        notes: manualNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-daily'] });
      setShowManualModal(false);
      setErrorMsg(null);
      setActionMsg('Attendance recorded.');
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to save attendance.')),
  });

  const submitCorrectionMutation = useMutation({
    mutationFn: async () => {
      if (!corrTarget) return;
      await api.post('/attendance/corrections', {
        attendance_daily_record_id: corrTarget.id,
        check_in_dubai: corrIn || null,
        check_out_dubai: corrOut || null,
        status: corrStatus || null,
        reason: corrReason,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-corrections'] });
      setCorrTarget(null);
      setCorrReason('');
      setErrorMsg(null);
      setActionMsg('Correction request submitted for approval.');
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to submit correction.')),
  });

  const reviewCorrectionMutation = useMutation({
    mutationFn: async (decision: 'approved' | 'rejected') => {
      if (!reviewTarget) return;
      await api.post(`/attendance/corrections/${reviewTarget.id}/review`, {
        decision,
        review_notes: reviewNotes || null,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-corrections'] });
      await queryClient.invalidateQueries({ queryKey: ['attendance-daily'] });
      setReviewTarget(null);
      setReviewNotes('');
      setErrorMsg(null);
      setActionMsg('Correction decision recorded.');
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to review correction.')),
  });

  const createShiftMutation = useMutation({
    mutationFn: async () => {
      await api.post('/attendance/shifts', {
        name: shiftName,
        department_id: shiftDeptId ? Number(shiftDeptId) : null,
        start_time: shiftStart,
        end_time: shiftEnd,
        is_overnight: shiftOvernight,
        grace_late_minutes: Number(shiftGraceLate || 0),
        weekly_off_days: shiftWeeklyOff,
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-shifts'] });
      setShowShiftModal(false);
      setShiftName('');
      setErrorMsg(null);
      setActionMsg('Shift schedule added.');
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to create shift.')),
  });

  const addHolidayMutation = useMutation({
    mutationFn: async () => {
      await api.post('/attendance/holidays', { holiday_date: holidayDate, name: holidayName });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-holidays'] });
      setHolidayDate('');
      setHolidayName('');
      setErrorMsg(null);
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Failed to add holiday.')),
  });

  const importPunchCsvMutation = useMutation({
    mutationFn: async () => {
      if (!punchCsvFile) return;
      const fd = new FormData();
      fd.append('file', punchCsvFile);
      return (
        await api.post<{ data: { sync_log: BiometricSyncLogItem; days_processed: number } }>(
          '/attendance/import-punches-csv',
          fd,
          { headers: { 'Content-Type': 'multipart/form-data' } },
        )
      ).data.data;
    },
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['attendance-sync-logs'] });
      await queryClient.invalidateQueries({ queryKey: ['attendance-daily'] });
      setPunchCsvFile(null);
      setErrorMsg(null);
      setActionMsg(
        `CSV processed: ${res?.sync_log.records_inserted ?? 0} punches inserted, ${res?.sync_log.records_duplicate ?? 0} duplicates ignored.`,
      );
    },
    onError: (err) => setErrorMsg(extractErrorMessage(err, 'Punch CSV import failed.')),
  });

  const downloadDailyCsv = async () => {
    setIsExportingDaily(true);
    setErrorMsg(null);
    try {
      const res = await api.get<Blob>('/attendance/daily/export', {
        params: {
          date_from: dateFrom || undefined,
          date_to: dateTo || undefined,
          status: statusFilter || undefined,
          department_id: departmentId || undefined,
          search: dailySearch.trim() || undefined,
        },
        responseType: 'blob',
      });
      const url = URL.createObjectURL(res.data);
      const a = document.createElement('a');
      a.href = url;
      const suffix = dateFrom && dateTo
        ? `${dateFrom}-to-${dateTo}`
        : dateFrom
          ? `from-${dateFrom}`
          : dateTo
            ? `until-${dateTo}`
            : new Date().toISOString().slice(0, 10);
      a.download = `daily-attendance-${suffix}.csv`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch (err) {
      setErrorMsg(extractErrorMessage(err, 'Failed to download daily attendance CSV.'));
    } finally {
      setIsExportingDaily(false);
    }
  };

  const downloadPunchTemplate = () => {
    const csv =
      'pin_or_code,punch_time_dubai,device_sn,punch_state\n' +
      '1001,2026-12-10 08:55:00,SA40-DXB-1,check_in\n' +
      '1001,2026-12-10 18:05:00,SA40-DXB-1,check_out\n';
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'biotime-punch-fallback-template.csv';
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Attendance &amp; Shifts</h2>
          <p className="text-sm text-slate-500">
            {branch.shortLabel} local time ({timezone}). Manual entries, audited corrections, configurable shifts, and CSV punch fallback.
          </p>
        </div>
        {canManage && (
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              disabled={
                requestSyncMutation.isPending || syncLogsQuery.data?.relay?.pending_request?.status === 'pending'
              }
              onClick={() => requestSyncMutation.mutate(undefined)}
              className="inline-flex items-center gap-2 rounded-lg border border-[#0C1744] bg-white px-3.5 py-2 text-sm font-semibold text-[#0C1744] hover:bg-slate-50 disabled:opacity-60 cursor-pointer"
              title={`Trigger BioTime 9.5 punch sync from ${branch.shortLabel} office PC`}
            >
              <RefreshCw
                className={`h-4 w-4 ${
                  requestSyncMutation.isPending || syncLogsQuery.data?.relay?.pending_request?.status === 'pending'
                    ? 'animate-spin text-[#B94800]'
                    : ''
                }`}
              />
              {syncLogsQuery.data?.relay?.pending_request?.status === 'pending' ? 'Syncing BioTime...' : 'Refresh BioTime'}
            </button>
            <button
              type="button"
              onClick={() => {
                setErrorMsg(null);
                setShowManualModal(true);
              }}
              className="inline-flex items-center gap-2 rounded-lg bg-[#C2410C] px-4 py-2 text-sm font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
            >
              <Plus className="h-4 w-4" />
              Record Attendance
            </button>
          </div>
        )}
      </div>

      {actionMsg && (
        <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between">
          <span>{actionMsg}</span>
          <button type="button" onClick={() => setActionMsg(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      {errorMsg && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center justify-between">
          <span>{errorMsg}</span>
          <button type="button" onClick={() => setErrorMsg(null)}><X className="h-4 w-4" /></button>
        </div>
      )}

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200">
        {(
          [
            ['daily', 'Daily Records'],
            ['corrections', 'Corrections'],
            ['summary', 'Monthly Summary'],
            ...(canViewShifts || canViewSync ? [['policies', 'Shifts, Holidays & BioTime']] : []),
          ] as Array<[AttTab, string]>
        ).map(([key, label]) => (
          <button
            key={key}
            type="button"
            onClick={() => setTab(key)}
            className={`px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
              tab === key ? 'border-[#FF6800] text-[#B94800]' : 'border-transparent text-slate-600 hover:text-[#0C1744]'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {/* Daily Records Tab */}
      {tab === 'daily' && (
        <div className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-6 gap-3 rounded-xl border border-slate-200 bg-white p-4">
            <div className="relative">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
              <input
                type="text"
                value={dailySearch}
                onChange={(e) => { setDailySearch(e.target.value); setPage(1); }}
                placeholder="Search employee / PIN..."
                className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm"
              />
            </div>
            <input type="date" value={dateFrom} onChange={(e) => { setDateFrom(e.target.value); setPage(1); }} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <input type="date" value={dateTo} onChange={(e) => { setDateTo(e.target.value); setPage(1); }} className="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
              <option value="">All Statuses</option>
              {statusesQuery.data?.map((s) => (
                <option key={s.code} value={s.code}>{s.label}</option>
              ))}
            </select>
            {canViewShifts && (
              <select value={departmentId} onChange={(e) => { setDepartmentId(e.target.value); setPage(1); }} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">All Departments</option>
                {departmentsQuery.data?.map((d) => (
                  <option key={d.id} value={d.id}>{d.name}</option>
                ))}
              </select>
            )}
            <button
              type="button"
              disabled={isExportingDaily}
              onClick={() => void downloadDailyCsv()}
              className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-[#0C1744] bg-white px-3 py-2 text-sm font-semibold text-[#0C1744] hover:bg-slate-50 disabled:opacity-60 cursor-pointer whitespace-nowrap"
            >
              <Download className="h-4 w-4 shrink-0" />
              {isExportingDaily ? 'Downloading...' : 'Download CSV'}
            </button>
          </div>

          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            {dailyQuery.isLoading ? (
              <div className="p-8 text-center text-sm text-slate-500">Loading attendance records...</div>
            ) : !dailyQuery.data?.data.length ? (
              <div className="p-10 text-center text-sm text-slate-500">No attendance records found.</div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                    <tr>
                      <th className="px-4 py-3">Date</th>
                      <th className="px-4 py-3">Employee</th>
                      <th className="px-4 py-3">In / Out ({branch.shortLabel})</th>
                      <th className="px-4 py-3">Worked / Late / OT</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {dailyQuery.data.data.map((row) => (
                      <tr key={row.id} className="hover:bg-slate-50">
                        <td className="px-4 py-3 text-xs font-medium tabular-nums">{row.attendance_date}</td>
                        <td className="px-4 py-3">
                          <div className="font-semibold text-[#0C1744]">{row.employee?.full_name}</div>
                          <div className="text-xs text-slate-500">{row.employee?.employee_code} - {row.employee?.department?.name}</div>
                        </td>
                        <td className="px-4 py-3 text-xs tabular-nums">
                          {row.check_in_dubai ?? '-'} / {row.check_out_dubai ?? '-'}
                        </td>
                        <td className="px-4 py-3 text-xs tabular-nums text-slate-600">
                          {formatMinutes(row.worked_minutes)}
                          {row.late_minutes > 0 ? ` | Late ${row.late_minutes}m` : ''}
                          {row.overtime_minutes > 0 ? ` | OT ${row.overtime_minutes}m` : ''}
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex items-center gap-1.5">
                            <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize text-[#0C1744]">
                              {row.status.replace('_', ' ')}
                            </span>
                            {row.is_locked && <Lock className="h-3.5 w-3.5 text-slate-600" aria-label="Locked" />}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right">
                          {canManage && (
                            <button
                              type="button"
                              onClick={() => {
                                setCorrTarget(row);
                                setCorrIn(row.check_in_dubai ?? '');
                                setCorrOut(row.check_out_dubai ?? '');
                                setCorrStatus(row.status);
                              }}
                              className="rounded border border-slate-200 px-2.5 py-1 text-xs font-medium text-[#0C1744] hover:bg-slate-100 cursor-pointer"
                            >
                              Request Correction
                            </button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Corrections Tab */}
      {tab === 'corrections' && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          {correctionsQuery.isLoading ? (
            <div className="p-8 text-center text-sm text-slate-500">Loading corrections...</div>
          ) : !correctionsQuery.data?.data.length ? (
            <div className="p-10 text-center text-sm text-slate-500">No attendance correction requests found.</div>
          ) : (
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Employee &amp; Date</th>
                  <th className="px-4 py-3">Original -&gt; Proposed</th>
                  <th className="px-4 py-3">Reason</th>
                  <th className="px-4 py-3">Status</th>
                  {canApprove && <th className="px-4 py-3 text-right">Review</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {correctionsQuery.data.data.map((c) => (
                  <tr key={c.id}>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-[#0C1744]">{c.daily_record?.employee?.full_name}</div>
                      <div className="text-xs text-slate-500 tabular-nums">{c.daily_record?.attendance_date?.slice(0, 10)}</div>
                    </td>
                    <td className="px-4 py-3 text-xs tabular-nums">
                      <div>Old: {String(c.original_snapshot.check_in_dubai ?? '-')} / {String(c.original_snapshot.check_out_dubai ?? '-')}</div>
                      <div className="text-[#B94800] font-medium">New: {String(c.proposed_snapshot.check_in_dubai ?? '-')} / {String(c.proposed_snapshot.check_out_dubai ?? '-')}</div>
                    </td>
                    <td className="px-4 py-3 text-xs text-slate-600">{c.reason}</td>
                    <td className="px-4 py-3">
                      <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold capitalize">{c.status}</span>
                    </td>
                    {canApprove && (
                      <td className="px-4 py-3 text-right">
                        {c.status === 'pending' && (
                          <button
                            type="button"
                            onClick={() => setReviewTarget(c)}
                            className="rounded bg-[#0C1744] px-3 py-1 text-xs font-semibold text-white hover:bg-[#1E2547] cursor-pointer"
                          >
                            Review
                          </button>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
        </div>
      )}

      {/* Monthly Summary Tab */}
      {tab === 'summary' && (
        <div className="space-y-4">
          <div className="flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4">
            <select value={summaryMonth} onChange={(e) => setSummaryMonth(Number(e.target.value))} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
              {Array.from({ length: 12 }, (_, idx) => (
                <option key={idx + 1} value={idx + 1}>Month {idx + 1}</option>
              ))}
            </select>
            <input type="number" value={summaryYear} onChange={(e) => setSummaryYear(Number(e.target.value))} className="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums" />
          </div>

          <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            {summaryQuery.isLoading ? (
              <div className="p-8 text-center text-sm text-slate-500">Aggregating monthly attendance...</div>
            ) : !summaryQuery.data?.data.length ? (
              <div className="p-10 text-center text-sm text-slate-500">No active employees in scope.</div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="bg-[#F4F6FA] border-b border-slate-200 font-semibold uppercase text-slate-500">
                    <tr>
                      <th className="px-4 py-3">Employee</th>
                      <th className="px-3 py-3">Present</th>
                      <th className="px-3 py-3">Late</th>
                      <th className="px-3 py-3">Absent</th>
                      <th className="px-3 py-3">Incomplete</th>
                      <th className="px-3 py-3">Worked</th>
                      <th className="px-3 py-3">OT</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 tabular-nums">
                    {summaryQuery.data.data.map((r) => (
                      <tr key={r.employee_id}>
                        <td className="px-4 py-3">
                          <div className="font-semibold text-[#0C1744]">{r.full_name}</div>
                          <div className="text-slate-500">{r.employee_code} - {r.department}</div>
                        </td>
                        <td className="px-3 py-3">{r.present_days}</td>
                        <td className="px-3 py-3">{r.late_days}</td>
                        <td className="px-3 py-3">{r.absent_days}</td>
                        <td className="px-3 py-3">{r.incomplete_days}</td>
                        <td className="px-3 py-3 font-medium">{formatMinutes(r.total_worked_minutes)}</td>
                        <td className="px-3 py-3 font-medium text-[#B94800]">{formatMinutes(r.total_overtime_minutes)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Policies, Shifts & BioTime Tab */}
      {tab === 'policies' && (
        <div className="space-y-6">
          <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
              <div>
                <div className="flex items-center gap-2">
                  <h3 className="text-base font-bold text-[#0C1744]">ZKTeco BioTime 9.5 Live Relay ({branch.shortLabel} Office)</h3>
                  <span
                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                      syncLogsQuery.data?.relay?.agent_online
                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                        : 'bg-amber-50 text-amber-800 border border-amber-200'
                    }`}
                  >
                    <span
                      className={`h-1.5 w-1.5 rounded-full ${
                        syncLogsQuery.data?.relay?.agent_online ? 'bg-emerald-500' : 'bg-amber-500'
                      }`}
                    />
                    {syncLogsQuery.data?.relay?.agent_online ? `${branch.shortLabel} Agent Online` : `${branch.shortLabel} Agent Offline`}
                  </span>
                </div>
                <p className="text-xs text-slate-500 mt-1">
                  Auto-syncs every 10 minutes during office hours (since {syncLogsQuery.data?.relay?.default_since_date ?? '2026-12-01'}) via outbound HTTPS from the {branch.shortLabel} PC without exposing BioTime publicly.
                </p>
              </div>
              {canManage && (
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    disabled={
                      requestSyncMutation.isPending || syncLogsQuery.data?.relay?.pending_request?.status === 'pending'
                    }
                    onClick={() => requestSyncMutation.mutate(undefined)}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#162766] disabled:opacity-60 cursor-pointer"
                  >
                    <RefreshCw
                      className={`h-3.5 w-3.5 ${
                        requestSyncMutation.isPending || syncLogsQuery.data?.relay?.pending_request?.status === 'pending'
                          ? 'animate-spin'
                          : ''
                      }`}
                    />
                    Refresh Now
                  </button>
                  <button
                    type="button"
                    disabled={
                      requestSyncMutation.isPending || syncLogsQuery.data?.relay?.pending_request?.status === 'pending'
                    }
                    onClick={() => requestSyncMutation.mutate('2026-12-01')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-[#0C1744] hover:bg-slate-50 disabled:opacity-60 cursor-pointer"
                  >
                    Resync Since 2026-12-01
                  </button>
                  <button
                    type="button"
                    disabled={issueRelayTokenMutation.isPending}
                    onClick={() => issueRelayTokenMutation.mutate()}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-[#FF6800] bg-white px-3 py-1.5 text-xs font-semibold text-[#B94800] hover:bg-orange-50 disabled:opacity-60 cursor-pointer"
                  >
                    <KeyRound className="h-3.5 w-3.5" />
                    Generate Relay Token
                  </button>
                </div>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
              <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="text-slate-500">Agent Host &amp; Last Heartbeat</div>
                <div className="font-semibold text-[#0C1744] mt-0.5">
                  {syncLogsQuery.data?.relay?.agent_host ?? 'Not connected yet'}
                </div>
                <div className="text-slate-500 mt-0.5 tabular-nums">
                  {syncLogsQuery.data?.relay?.last_heartbeat_at_utc
                    ? new Date(syncLogsQuery.data.relay.last_heartbeat_at_utc).toLocaleString()
                    : 'Waiting for first poll'}
                </div>
              </div>
              <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="text-slate-500">Last Completed Sync</div>
                <div className="font-semibold text-[#0C1744] mt-0.5 tabular-nums">
                  {syncLogsQuery.data?.relay?.last_sync_at_utc
                    ? new Date(syncLogsQuery.data.relay.last_sync_at_utc).toLocaleString()
                    : 'Never synced'}
                </div>
                <div className="text-slate-500 mt-0.5 tabular-nums">
                  {syncLogsQuery.data?.relay?.last_sync_summary
                    ? `Inserted: ${syncLogsQuery.data.relay.last_sync_summary.inserted ?? 0} | Dupes: ${syncLogsQuery.data.relay.last_sync_summary.duplicates ?? 0}`
                    : 'No summary yet'}
                </div>
              </div>
              <div className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                <div className="text-slate-500">Registered Devices</div>
                {syncLogsQuery.data?.devices?.length ? (
                  <div className="mt-0.5 space-y-0.5">
                    {syncLogsQuery.data.devices.map((d) => (
                      <div key={d.id} className="font-semibold text-[#0C1744] font-mono">
                        {d.device_sn} <span className="font-sans font-normal text-slate-500">({d.device_name})</span>
                      </div>
                    ))}
                  </div>
                ) : (
                  <div className="font-semibold text-slate-600 mt-0.5">Awaiting device push</div>
                )}
              </div>
            </div>

            {syncLogsQuery.data?.unmapped_pins?.length ? (
              <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="font-bold text-amber-900">
                    {syncLogsQuery.data.unmapped_pins.length} BioTime PIN(s) waiting to be mapped to HRMS Employee profiles:
                  </div>
                  {canManage && (
                    <button
                      type="button"
                      disabled={reprocessUnmappedMutation.isPending}
                      onClick={() => reprocessUnmappedMutation.mutate()}
                      className="rounded bg-amber-800 px-2.5 py-1 font-semibold text-white hover:bg-amber-900 disabled:opacity-50 cursor-pointer"
                    >
                      {reprocessUnmappedMutation.isPending ? 'Processing...' : 'Reprocess Mapped Punches'}
                    </button>
                  )}
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {syncLogsQuery.data.unmapped_pins.map((item) => (
                    <span
                      key={item.biometric_pin}
                      className="inline-flex items-center gap-1 rounded border border-amber-300 bg-white px-2 py-0.5 font-mono text-xs text-amber-950"
                    >
                      PIN {item.biometric_pin} <span className="text-slate-500">({item.punch_count})</span>
                    </span>
                  ))}
                </div>
                <p className="text-amber-800">
                  Open each employee profile in HRMS and save their numeric BioTime PIN (`emp_code`). Daily attendance fills in automatically once saved.
                </p>
              </div>
            ) : null}

            {relayToken && (
              <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs space-y-2">
                <div className="font-bold text-emerald-900">
                  Relay Token (shown once; paste into <code className="font-mono">ops/biotime-relay/config.json</code> on the {branch.shortLabel} PC):
                </div>
                <div className="flex items-center gap-2">
                  <code className="flex-1 rounded border border-emerald-300 bg-white px-2.5 py-1.5 font-mono text-xs break-all text-slate-800">
                    {relayToken}
                  </code>
                  <button
                    type="button"
                    onClick={() => {
                      void navigator.clipboard.writeText(relayToken);
                      setCopiedRelayToken(true);
                    }}
                    className="inline-flex items-center gap-1 rounded bg-emerald-700 px-2.5 py-1.5 font-semibold text-white cursor-pointer"
                  >
                    <Copy className="h-3.5 w-3.5" />
                    {copiedRelayToken ? 'Copied' : 'Copy'}
                  </button>
                </div>
              </div>
            )}
          </div>

          {/* Shift Schedules */}
          <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Clock className="h-4 w-4 text-[#B94800]" />
                <h3 className="text-base font-bold text-[#0C1744]">Configurable Shift Schedules</h3>
              </div>
              {canManage && (
                <button
                  type="button"
                  onClick={() => setShowShiftModal(true)}
                  className="rounded-lg bg-[#0C1744] px-3 py-1.5 text-xs font-semibold text-white cursor-pointer"
                >
                  Add Shift
                </button>
              )}
            </div>
            {!shiftsQuery.data?.length ? (
              <p className="text-xs text-slate-500">No shift schedules configured yet. Add department or default shifts once confirmed by client.</p>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                {shiftsQuery.data.map((s) => (
                  <div key={s.id} className="rounded-lg border border-slate-200 bg-[#F4F6FA] p-3">
                    <div className="font-bold text-[#0C1744]">{s.name}</div>
                    <div className="text-slate-600 mt-1 tabular-nums">
                      {s.start_time.slice(0, 5)} - {s.end_time.slice(0, 5)} {s.is_overnight ? '(Overnight)' : ''} | Grace: {s.grace_late_minutes}m
                    </div>
                    <div className="text-slate-500 mt-1">
                      Dept: {s.department?.name ?? 'All (Default)'} | Off: {s.weekly_off_days.join(', ')}
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* Holidays */}
          <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
            <div className="flex items-center gap-2">
              <Calendar className="h-4 w-4 text-[#B94800]" />
              <h3 className="text-base font-bold text-[#0C1744]">Company Holidays</h3>
            </div>
            {canManage && (
              <div className="flex flex-wrap gap-2">
                <input type="date" value={holidayDate} onChange={(e) => setHolidayDate(e.target.value)} className="rounded border border-slate-300 px-3 py-1.5 text-xs" />
                <input value={holidayName} onChange={(e) => setHolidayName(e.target.value)} placeholder="Holiday name" className="rounded border border-slate-300 px-3 py-1.5 text-xs flex-1 min-w-48" />
                <button
                  type="button"
                  disabled={!holidayDate || !holidayName.trim() || addHolidayMutation.isPending}
                  onClick={() => addHolidayMutation.mutate()}
                  className="rounded bg-[#0C1744] px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50"
                >
                  Add Holiday
                </button>
              </div>
            )}
            <div className="flex flex-wrap gap-2">
              {holidaysQuery.data?.map((h) => (
                <span key={h.id} className="rounded-md border border-slate-200 bg-[#F4F6FA] px-2.5 py-1 text-xs">
                  <strong>{h.holiday_date.slice(0, 10)}</strong>: {h.name}
                </span>
              ))}
            </div>
          </div>

          {/* CSV Fallback Upload & Sync Logs */}
          {canManage && (
            <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="text-base font-bold text-[#0C1744]">BioTime CSV Punch Fallback Import</h3>
                <button type="button" onClick={downloadPunchTemplate} className="inline-flex items-center gap-1 text-xs font-semibold text-[#B94800] hover:underline cursor-pointer">
                  <FileSpreadsheet className="h-3.5 w-3.5" /> Template CSV
                </button>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <input type="file" accept=".csv,text/csv" onChange={(e) => setPunchCsvFile(e.target.files?.[0] ?? null)} className="text-xs" />
                <button
                  type="button"
                  disabled={!punchCsvFile || importPunchCsvMutation.isPending}
                  onClick={() => importPunchCsvMutation.mutate()}
                  className="inline-flex items-center gap-1.5 rounded bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white disabled:opacity-50"
                >
                  <Upload className="h-3.5 w-3.5" />
                  Import Raw Punches
                </button>
              </div>
              {syncLogsQuery.data?.logs.length ? (
                <div className="mt-3 text-xs text-slate-600 space-y-1">
                  {syncLogsQuery.data.logs.slice(0, 5).map((log) => (
                    <div key={log.id} className="flex justify-between border-t border-slate-100 pt-1.5">
                      <span>{log.source} ({log.status})</span>
                      <span className="tabular-nums">Inserted: {log.records_inserted} | Duplicates: {log.records_duplicate}</span>
                    </div>
                  ))}
                </div>
              ) : null}
            </div>
          )}
        </div>
      )}

      {/* Manual Attendance Modal */}
      {showManualModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Record Manual Attendance</h3>
            <select value={manualEmpId} onChange={(e) => setManualEmpId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Select employee...</option>
              {employeesQuery.data?.map((e) => (
                <option key={e.id} value={e.id}>{e.employee_code} - {e.full_name}</option>
              ))}
            </select>
            <input type="date" value={manualDate} onChange={(e) => setManualDate(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label htmlFor="attendancepage-field-1" className="text-xs text-slate-500">Check-In ({branch.shortLabel})</label>
                <input id="attendancepage-field-1" type="time" value={manualIn} onChange={(e) => setManualIn(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label htmlFor="attendancepage-field-2" className="text-xs text-slate-500">Check-Out ({branch.shortLabel})</label>
                <input id="attendancepage-field-2" type="time" value={manualOut} onChange={(e) => setManualOut(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <select value={manualStatus} onChange={(e) => setManualStatus(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">Auto-detect status</option>
              {statusesQuery.data?.map((s) => <option key={s.code} value={s.code}>{s.label}</option>)}
            </select>
            <input value={manualNotes} onChange={(e) => setManualNotes(e.target.value)} placeholder="Notes (optional)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowManualModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!manualEmpId || !manualDate || manualMutation.isPending} onClick={() => manualMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">Save</button>
            </div>
          </div>
        </div>
      )}

      {/* Request Correction Modal */}
      {corrTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Submit Attendance Correction</h3>
            <p className="text-xs text-slate-500">{corrTarget.employee?.full_name} ({corrTarget.attendance_date})</p>
            <div className="grid grid-cols-2 gap-2">
              <input type="time" value={corrIn} onChange={(e) => setCorrIn(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
              <input type="time" value={corrOut} onChange={(e) => setCorrOut(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <select value={corrStatus} onChange={(e) => setCorrStatus(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              {statusesQuery.data?.map((s) => <option key={s.code} value={s.code}>{s.label}</option>)}
            </select>
            <textarea value={corrReason} onChange={(e) => setCorrReason(e.target.value)} rows={2} placeholder="Mandatory reason for correction..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setCorrTarget(null)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={corrReason.trim().length < 3 || submitCorrectionMutation.isPending} onClick={() => submitCorrectionMutation.mutate()} className="rounded-lg bg-[#C2410C] px-4 py-2 font-semibold text-white disabled:opacity-50">Submit</button>
            </div>
          </div>
        </div>
      )}

      {/* Review Correction Modal */}
      {reviewTarget && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Review Correction</h3>
            <p className="text-xs text-slate-600">{reviewTarget.reason}</p>
            <textarea value={reviewNotes} onChange={(e) => setReviewNotes(e.target.value)} rows={2} placeholder="Review notes (mandatory for rejection)..." className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setReviewTarget(null)} className="rounded-lg border border-slate-300 px-3 py-2">Cancel</button>
              <button type="button" onClick={() => reviewCorrectionMutation.mutate('rejected')} className="rounded-lg border border-rose-300 px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50">Reject</button>
              <button type="button" onClick={() => reviewCorrectionMutation.mutate('approved')} className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3.5 py-2 font-semibold text-white hover:bg-emerald-700">
                <Check className="h-4 w-4" /> Approve &amp; Lock
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Add Shift Modal */}
      {showShiftModal && (
        <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 flex items-center justify-center bg-[#0C1744]/50 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-3 text-sm">
            <h3 className="text-base font-bold text-[#0C1744]">Add Shift Schedule</h3>
            <input value={shiftName} onChange={(e) => setShiftName(e.target.value)} placeholder="Shift Name (e.g. Ops Day Shift)" className="w-full rounded-lg border border-slate-300 px-3 py-2" />
            <select value={shiftDeptId} onChange={(e) => setShiftDeptId(e.target.value)} className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
              <option value="">All Departments (Default)</option>
              {departmentsQuery.data?.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <input type="time" value={shiftStart} onChange={(e) => setShiftStart(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
              <input type="time" value={shiftEnd} onChange={(e) => setShiftEnd(e.target.value)} className="rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <label className="inline-flex items-center gap-2 text-xs">
              <input type="checkbox" checked={shiftOvernight} onChange={(e) => setShiftOvernight(e.target.checked)} />
              Overnight shift (crosses midnight)
            </label>
            <div>
              <label htmlFor="attendancepage-field-3" className="block text-xs text-slate-500">Late Grace (minutes)</label>
              <input id="attendancepage-field-3" type="number" min="0" value={shiftGraceLate} onChange={(e) => setShiftGraceLate(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs text-slate-500 mb-1">Weekly Off Days</label>
              <div className="flex flex-wrap gap-2 text-xs">
                {['friday', 'saturday', 'sunday'].map((day) => (
                  <label key={day} className="inline-flex items-center gap-1 capitalize">
                    <input
                      type="checkbox"
                      checked={shiftWeeklyOff.includes(day)}
                      onChange={(e) =>
                        setShiftWeeklyOff((prev) =>
                          e.target.checked ? [...prev, day] : prev.filter((d) => d !== day),
                        )
                      }
                    />
                    {day}
                  </label>
                ))}
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setShowShiftModal(false)} className="rounded-lg border border-slate-300 px-4 py-2">Cancel</button>
              <button type="button" disabled={!shiftName.trim() || createShiftMutation.isPending} onClick={() => createShiftMutation.mutate()} className="rounded-lg bg-[#0C1744] px-4 py-2 font-semibold text-white disabled:opacity-50">Save Shift</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
