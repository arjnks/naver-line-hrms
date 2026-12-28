import { useQuery } from '@tanstack/react-query';
import { ChevronDown, ChevronUp, Search } from 'lucide-react';
import { Fragment, useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { AuditLogRecord, PaginatedResponse } from '../types/hrms';

export function AuditLogsPage() {
  const { branch, timezone } = useAuth();
  const [eventType, setEventType] = useState('');
  const [page, setPage] = useState(1);
  const [expandedId, setExpandedId] = useState<number | null>(null);

  const logsQuery = useQuery({
    queryKey: ['audit-logs', eventType, page],
    queryFn: async () => {
      const res = await api.get<PaginatedResponse<AuditLogRecord>>('/audit-logs', {
        params: {
          event_type: eventType || undefined,
          page,
        },
      });
      return res.data;
    },
  });

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-xl font-bold text-[#0C1744]">Immutable Audit Trail</h2>
        <p className="text-sm text-slate-500">
          Security, RBAC, configuration, and authentication events recorded in UTC and displayed in {timezone}.
        </p>
      </div>

      <div className="rounded-xl border border-slate-200 bg-white p-4">
        <div className="relative max-w-sm">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
          <input
            type="text"
            value={eventType}
            onChange={(e) => {
              setEventType(e.target.value);
              setPage(1);
            }}
            placeholder="Filter by event (e.g. user., auth., setting.)"
            className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-[#0C1744]"
          />
        </div>
      </div>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {logsQuery.isLoading ? (
          <div className="p-8 text-center text-sm text-slate-500">Loading audit events...</div>
        ) : logsQuery.error ? (
          <div className="p-8 text-center text-sm text-rose-600">
            {extractErrorMessage(logsQuery.error, 'Unable to load audit logs.')}
          </div>
        ) : !logsQuery.data?.data.length ? (
          <div className="p-10 text-center text-sm text-slate-500">No audit records found.</div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-[#F4F6FA] border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                  <th className="px-4 py-3">{branch.shortLabel} Time</th>
                  <th className="px-4 py-3">Event</th>
                  <th className="px-4 py-3">Actor</th>
                  <th className="px-4 py-3">IP Address</th>
                  <th className="px-4 py-3 text-right">Diff</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {logsQuery.data.data.map((log) => {
                  const isOpen = expandedId === log.id;
                  return (
                    <Fragment key={log.id}>
                      <tr className="hover:bg-slate-50">
                        <td className="px-4 py-3 text-xs text-slate-600 tabular-nums">
                          {log.created_at_dubai ?? '-'}
                        </td>
                        <td className="px-4 py-3">
                          <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs text-[#0C1744]">
                            {log.event_type}
                          </span>
                        </td>
                        <td className="px-4 py-3 text-xs text-slate-700">
                          {log.actor ? `${log.actor.name} (${log.actor.username})` : 'System / Unauthenticated'}
                        </td>
                        <td className="px-4 py-3 text-xs text-slate-500 tabular-nums">
                          {log.ip_address ?? '-'}
                        </td>
                        <td className="px-4 py-3 text-right">
                          <button
                            type="button"
                            onClick={() => setExpandedId(isOpen ? null : log.id)}
                            className="inline-flex items-center gap-1 text-xs font-medium text-[#B94800] hover:underline cursor-pointer"
                          >
                            {isOpen ? (
                              <>
                                Hide <ChevronUp className="h-3.5 w-3.5" />
                              </>
                            ) : (
                              <>
                                Details <ChevronDown className="h-3.5 w-3.5" />
                              </>
                            )}
                          </button>
                        </td>
                      </tr>
                      {isOpen && (
                        <tr key={`${log.id}-detail`} className="bg-slate-50/70">
                          <td colSpan={5} className="px-4 py-3">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                              <div>
                                <p className="font-semibold text-slate-600 mb-1">Before (Old Values)</p>
                                <pre className="rounded border border-slate-200 bg-white p-2.5 overflow-x-auto text-xs text-slate-700">
                                  {JSON.stringify(log.old_values, null, 2)}
                                </pre>
                              </div>
                              <div>
                                <p className="font-semibold text-slate-600 mb-1">After (New Values)</p>
                                <pre className="rounded border border-slate-200 bg-white p-2.5 overflow-x-auto text-xs text-slate-700">
                                  {JSON.stringify(log.new_values, null, 2)}
                                </pre>
                              </div>
                            </div>
                          </td>
                        </tr>
                      )}
                    </Fragment>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}

        {logsQuery.data && logsQuery.data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-slate-200 bg-[#F4F6FA] px-4 py-3 text-xs text-slate-600">
            <span>
              Page {logsQuery.data.current_page} of {logsQuery.data.last_page}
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
                disabled={page >= logsQuery.data.last_page}
                onClick={() => setPage((p) => p + 1)}
                className="rounded border border-slate-300 bg-white px-2.5 py-1 disabled:opacity-50"
              >
                Next
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
