import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import { AppShell } from './components/AppShell';
import { ProtectedRoute } from './components/ProtectedRoute';
import { ToastProvider } from './components/ui';
import { AuthProvider } from './context/AuthContext';
import { AuditLogsPage } from './pages/AuditLogsPage';
import { AttendancePage } from './pages/AttendancePage';
import { DashboardPage } from './pages/DashboardPage';
import { EmployeeDetailPage } from './pages/EmployeeDetailPage';
import { EmployeesPage } from './pages/EmployeesPage';
import { ForbiddenPage, NotFoundPage } from './pages/ErrorPages';
import { ExpiryReportsPage } from './pages/ExpiryReportsPage';
import { IncentivesPage } from './pages/IncentivesPage';
import { LeavePage } from './pages/LeavePage';
import { LoansAndExitPage } from './pages/LoansAndExitPage';
import { LoginPage } from './pages/LoginPage';
import { OrganizationPage } from './pages/OrganizationPage';
import { PayrollPage } from './pages/PayrollPage';
import { PerformancePage } from './pages/PerformancePage';
import { RecruitmentPage } from './pages/RecruitmentPage';
import { ReportsPage } from './pages/ReportsPage';
import { SettingsPage } from './pages/SettingsPage';
import { UsersPage } from './pages/UsersPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
    },
  },
});

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ToastProvider>
        <AuthProvider>
          <BrowserRouter>
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route path="/403" element={<ForbiddenPage />} />

            <Route
              path="/"
              element={
                <ProtectedRoute>
                  <AppShell>
                    <DashboardPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/employees"
              element={
                <ProtectedRoute requiredPermissions={['employees.view_all', 'employees.view_team', 'employees.view_own']}>
                  <AppShell>
                    <EmployeesPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/employees/:id"
              element={
                <ProtectedRoute requiredPermissions={['employees.view_all', 'employees.view_team', 'employees.view_own']}>
                  <AppShell>
                    <EmployeeDetailPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/attendance"
              element={
                <ProtectedRoute requiredPermissions={['attendance.view_all', 'attendance.view_team', 'attendance.view_own']}>
                  <AppShell>
                    <AttendancePage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/leave"
              element={
                <ProtectedRoute requiredPermissions={['leave.view_all', 'leave.view_team', 'leave.view_own']}>
                  <AppShell>
                    <LeavePage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/payroll"
              element={
                <ProtectedRoute requiredPermissions={['payroll.view_summary', 'payroll.prepare', 'payslips.view_own']}>
                  <AppShell>
                    <PayrollPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/incentives"
              element={
                <ProtectedRoute requiredPermissions={['incentives.recommend', 'incentives.verify', 'incentives.approve']}>
                  <AppShell>
                    <IncentivesPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/loans-exit"
              element={
                <ProtectedRoute requiredPermissions={['loans.request_own', 'loans.recommend', 'loans.approve', 'loans.process', 'settlement.prepare', 'settlement.verify', 'settlement.approve']}>
                  <AppShell>
                    <LoansAndExitPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/reports"
              element={
                <ProtectedRoute requiredPermissions={['reports.hr', 'reports.financial']}>
                  <AppShell>
                    <ReportsPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/reports/expiries"
              element={
                <ProtectedRoute requiredPermissions={['reports.hr']}>
                  <AppShell>
                    <ExpiryReportsPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/recruitment"
              element={
                <ProtectedRoute requiredPermissions={['recruitment.view', 'recruitment.manage']}>
                  <AppShell>
                    <RecruitmentPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/appraisals"
              element={
                <ProtectedRoute requiredPermissions={['appraisals.view_own', 'appraisals.view_team', 'appraisals.view_all', 'appraisals.manage']}>
                  <AppShell>
                    <PerformancePage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/organization"
              element={
                <ProtectedRoute requiredPermissions={['departments.view', 'departments.manage']}>
                  <AppShell>
                    <OrganizationPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/users"
              element={
                <ProtectedRoute requiredPermissions={['users.view', 'users.manage']}>
                  <AppShell>
                    <UsersPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/audit-logs"
              element={
                <ProtectedRoute requiredPermissions={['audit_logs.view']}>
                  <AppShell>
                    <AuditLogsPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route
              path="/settings"
              element={
                <ProtectedRoute requiredPermissions={['settings.view', 'settings.manage']}>
                  <AppShell>
                    <SettingsPage />
                  </AppShell>
                </ProtectedRoute>
              }
            />

            <Route path="*" element={<NotFoundPage />} />
          </Routes>
        </BrowserRouter>
        </AuthProvider>
      </ToastProvider>
    </QueryClientProvider>
  );
}

export default App;
