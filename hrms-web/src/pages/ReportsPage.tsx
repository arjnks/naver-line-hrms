import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import { useState } from 'react';
import { useAuth } from '../context/auth-context';
import { api, extractErrorMessage } from '../lib/api';
import type { DepartmentItem } from '../types/hrms';

interface ReportMeta {
  key: string;
  label: string;
  permission: 'reports.hr' | 'reports.financial';
}

const REPORT_CATALOG: ReportMeta[] = [
  { key: 'employee_master', label: '1. Employee Master List', permission: 'reports.hr' },
  { key: 'department_employees', label: '2. Department-Wise Employee List', permission: 'reports.hr' },
  { key: 'monthly_attendance', label: '3. Monthly Attendance Report', permission: 'reports.hr' },
  { key: 'monthly_leave', label: '4. Monthly Leave Report', permission: 'reports.hr' },
  { key: 'overtime', label: '7. Overtime Report', permission: 'reports.hr' },
  { key: 'visa_expiry', label: '10. Visa Expiry Report', permission: 'reports.hr' },
  { key: 'passport_expiry', label: '11. Passport Expiry Report', permission: 'reports.hr' },
  { key: 'performance_appraisals', label: '15. Performance Appraisal Report', permission: 'reports.hr' },
  { key: 'monthly_payroll_summary', label: '5. Monthly Payroll Summary', permission: 'reports.financial' },
  { key: 'loan_and_advance', label: '8. Loan and Advance Report', permission: 'reports.financial' },
  { key: 'salary_increments', label: '9. Salary Increment Report', permission: 'reports.financial' },
  { key: 'end_of_service', label: '12. End-of-Service Report', permission: 'reports.financial' },
  { key: 'department_salary_cost', label: '13. Department-Wise Salary Cost Report', permission: 'reports.financial' },
  { key: 'annual_payroll_summary', label: '14. Annual Payroll Summary', permission: 'reports.financial' },
];

export function ReportsPage() {
  const { hasPermission } = useAuth();
  const availableReports = REPORT_CATALOG.filter((r) => hasPermission(r.permission));

  const [selectedKey, setSelectedKey] = useState(availableReports[0]?.key ?? 'employee_master');
  const [year, setYear] = useState('2026');
  const [month, setMonth] = useState('12');
  const [departmentId, setDepartmentId] = useState('');
  const [exportErr, setExportErr] = useState<string | null>(null);

  const departmentsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await api.get<{ data: DepartmentItem[] }>('/departments')).data.data,
  });

  const reportQuery = useQuery({
    queryKey: ['report', selectedKey, year, month, departmentId],
    queryFn: async () =>
      (
        await api.get<{
          title: string;
          columns: string[];
          count: number;
          data: Array<Array<string | number>>;
        }>(`/reports/${selectedKey}`, {
          params: { year, month, department_id: departmentId || undefined },
        })
      ).data,
    enabled: availableReports.length > 0,
  });

  const downloadFile = async (format: 'pdf' | 'xlsx') => {
    setExportErr(null);
    try {
      const res = await api.get(`/reports/${selectedKey}`, {
        params: { format, year, month, department_id: departmentId || undefined },
        responseType: 'blob',
        headers: { Accept: '*/*' },
      });
      const url = URL.createObjectURL(res.data as Blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `naver-line-${selectedKey}.${format}`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
      if (axios.isAxiosError(e) && e.response?.data instanceof Blob) {
        try {
          const parsed = JSON.parse(await e.response.data.text()) as { message?: string };
          if (parsed.message) {
            setExportErr(parsed.message);
            return;
          }
        } catch {
          // Fall through
        }
      }
      setExportErr(extractErrorMessage(e, `Failed to export ${format.toUpperCase()}.`));
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h2 className="text-xl font-bold text-[#0C1744]">Management Reports &amp; Exports</h2>
          <p className="text-sm text-slate-500">
            Branded PDF and Excel (.xlsx) exports. Individual payslips (#6) are generated in Payroll.
          </p>
        </div>

        <div className="flex gap-2">
          <button
            type="button"
            onClick={() => void downloadFile('pdf')}
            className="inline-flex items-center gap-1.5 rounded-lg bg-[#0C1744] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1E2547] cursor-pointer"
          >
            <FileDown className="h-4 w-4" /> Export PDF
          </button>
          <button
            type="button"
            onClick={() => void downloadFile('xlsx')}
            className="inline-flex items-center gap-1.5 rounded-lg bg-[#C2410C] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#9A3412] cursor-pointer"
          >
            <FileSpreadsheet className="h-4 w-4" /> Export Excel (.xlsx)
          </button>
        </div>
      </div>

      {exportErr && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{exportErr}</div>
      )}

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <select value={selectedKey} onChange={(e) => setSelectedKey(e.target.value)} className="sm:col-span-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-[#0C1744]">
          {availableReports.map((r) => (
            <option key={r.key} value={r.key}>{r.label}</option>
          ))}
        </select>
        <div className="flex gap-2">
          <input type="number" value={year} onChange={(e) => setYear(e.target.value)} className="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums" />
          <input type="number" min="1" max="12" value={month} onChange={(e) => setMonth(e.target.value)} className="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums" />
        </div>
        <select value={departmentId} onChange={(e) => setDepartmentId(e.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="">All Departments</option>
          {departmentsQuery.data?.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </select>
      </div>

      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
        {reportQuery.isLoading ? (
          <div className="p-8 text-center text-sm text-slate-500">Generating report...</div>
        ) : reportQuery.error ? (
          <div className="p-8 text-center text-sm text-rose-600">{extractErrorMessage(reportQuery.error, 'Report access denied.')}</div>
        ) : (
          <>
            <div className="border-b border-slate-200 bg-[#F4F6FA] px-4 py-3 flex items-center justify-between">
              <h3 className="text-sm font-bold text-[#0C1744]">{reportQuery.data?.title}</h3>
              <span className="text-xs text-slate-500 tabular-nums">{reportQuery.data?.count ?? 0} rows</span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="border-b border-slate-200 bg-slate-50 font-semibold uppercase text-slate-500">
                  <tr>
                    {reportQuery.data?.columns.map((c) => <th key={c} className="px-3 py-2.5">{c}</th>)}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {!reportQuery.data?.data.length ? (
                    <tr>
                      <td colSpan={reportQuery.data?.columns.length ?? 1} className="px-4 py-8 text-center text-slate-500">No records matched the selected filter.</td>
                    </tr>
                  ) : (
                    reportQuery.data.data.map((row, idx) => (
                      <tr key={idx} className="hover:bg-slate-50">
                        {row.map((cell, ci) => <td key={ci} className="px-3 py-2.5 text-slate-700">{String(cell)}</td>)}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </>
        )}
      </div>
    </div>
  );
}
