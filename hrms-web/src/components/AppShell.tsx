import {
  Award,
  Banknote,
  BarChart3,
  Briefcase,
  Building2,
  CalendarClock,
  CalendarDays,
  Clock,
  ClipboardList,
  IdCard,
  LayoutDashboard,
  LogOut,
  Menu,
  Settings,
  ShieldCheck,
  Target,
  UserCircle,
  Users,
  Wallet,
  X,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/auth-context';

interface NavItem {
  label: string;
  to: string;
  icon: typeof LayoutDashboard;
  requiredPermissions?: string[];
}

const NAV_ITEMS: NavItem[] = [
  {
    label: 'Dashboard',
    to: '/',
    icon: LayoutDashboard,
  },
  {
    label: 'Employees',
    to: '/employees',
    icon: IdCard,
    requiredPermissions: ['employees.view_all', 'employees.view_team', 'employees.view_own'],
  },
  {
    label: 'Attendance',
    to: '/attendance',
    icon: Clock,
    requiredPermissions: ['attendance.view_all', 'attendance.view_team', 'attendance.view_own'],
  },
  {
    label: 'Leave',
    to: '/leave',
    icon: CalendarDays,
    requiredPermissions: ['leave.view_all', 'leave.view_team', 'leave.view_own'],
  },
  {
    label: 'Payroll & Payslips',
    to: '/payroll',
    icon: Wallet,
    requiredPermissions: ['payroll.view_summary', 'payroll.prepare', 'payslips.view_own'],
  },
  {
    label: 'Sales Incentives',
    to: '/incentives',
    icon: Award,
    requiredPermissions: ['incentives.recommend', 'incentives.verify', 'incentives.approve'],
  },
  {
    label: 'Loans & Exit',
    to: '/loans-exit',
    icon: Banknote,
    requiredPermissions: ['loans.request_own', 'loans.recommend', 'loans.approve', 'loans.process', 'settlement.prepare', 'settlement.verify', 'settlement.approve'],
  },
  {
    label: 'Reports & Exports',
    to: '/reports',
    icon: BarChart3,
    requiredPermissions: ['reports.hr', 'reports.financial'],
  },
  {
    label: 'ID & Visa Expiries',
    to: '/reports/expiries',
    icon: CalendarClock,
    requiredPermissions: ['reports.hr'],
  },
  {
    label: 'Recruitment',
    to: '/recruitment',
    icon: Briefcase,
    requiredPermissions: ['recruitment.view', 'recruitment.manage'],
  },
  {
    label: 'Appraisals',
    to: '/appraisals',
    icon: Target,
    requiredPermissions: ['appraisals.view_own', 'appraisals.view_team', 'appraisals.view_all', 'appraisals.manage'],
  },
  {
    label: 'Departments & Roles',
    to: '/organization',
    icon: Building2,
    requiredPermissions: ['departments.view', 'departments.manage'],
  },
  {
    label: 'Users & Access',
    to: '/users',
    icon: Users,
    requiredPermissions: ['users.view', 'users.manage'],
  },
  {
    label: 'Audit Logs',
    to: '/audit-logs',
    icon: ClipboardList,
    requiredPermissions: ['audit_logs.view'],
  },
  {
    label: 'System Settings',
    to: '/settings',
    icon: Settings,
    requiredPermissions: ['settings.view', 'settings.manage'],
  },
];

export function AppShell({ children }: { children: ReactNode }) {
  const { user, appConfig, logout, hasPermission } = useAuth();
  const [mobileOpen, setMobileOpen] = useState(false);
  const navigate = useNavigate();

  const visibleItems = NAV_ITEMS.filter(
    (item) => !item.requiredPermissions || hasPermission(...item.requiredPermissions),
  );

  const handleLogout = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  const sidebarContent = (
    <div className="flex h-full flex-col bg-white border-r border-slate-200">
      <div className="bg-[#F4F6FA] border-b border-slate-200 px-5 py-4 flex items-center justify-between">
        <img
          src="/brand/logo_new.jpg"
          alt="NAVER LINE"
          decoding="async"
          className="h-auto w-full max-w-[185px] object-contain"
        />
        <button
          type="button"
          onClick={() => setMobileOpen(false)}
          className="lg:hidden rounded-md p-1.5 text-slate-500 hover:bg-slate-200"
          aria-label="Close navigation menu"
        >
          <X className="h-5 w-5" />
        </button>
      </div>

      <div className="px-4 py-3 bg-slate-50/70">
        <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Workspace</p>
        <div className="mt-1 flex items-center gap-2">
          <ShieldCheck className="h-4 w-4 text-[#FF6800]" />
          <span className="text-sm font-semibold text-[#0C1744]">
            {user?.role?.label ?? 'Authenticated'}
          </span>
        </div>
      </div>

      <nav className="flex-1 space-y-1 p-3 overflow-y-auto overflow-x-hidden">
        {user?.employee?.id && (
          <NavLink
            to={`/employees/${user.employee.id}`}
            onClick={() => setMobileOpen(false)}
            className={({ isActive }) =>
              `flex items-center gap-3 rounded-lg border -mx-1.5 px-4.5 py-2.5 text-sm font-medium transition-colors ${
                isActive
                  ? 'bg-[#FFF4EC] text-[#FF6800] border-[#FFD8BF]'
                  : 'border-transparent text-slate-700 hover:bg-slate-100 hover:text-[#0C1744]'
              }`
            }
          >
            <UserCircle className="h-4 w-4 shrink-0" />
            <span>My Profile</span>
          </NavLink>
        )}
        {visibleItems.map((item) => {
          const Icon = item.icon;
          return (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to === '/' || item.to === '/reports'}
              onClick={() => setMobileOpen(false)}
              className={({ isActive }) =>
                `flex items-center gap-3 rounded-lg border -mx-1.5 px-4.5 py-2.5 text-sm font-medium transition-colors ${
                  isActive
                    ? 'bg-[#FFF4EC] text-[#FF6800] border-[#FFD8BF]'
                    : 'border-transparent text-slate-700 hover:bg-slate-100 hover:text-[#0C1744]'
                }`
              }
            >
              <Icon className="h-4 w-4 shrink-0" />
              <span>{item.label}</span>
            </NavLink>
          );
        })}
      </nav>

      <div className="border-t border-slate-200 p-4">
        <div className="mb-3">
          <p className="text-sm font-medium text-[#0C1744] truncate">{user?.name}</p>
          <p className="text-xs text-slate-500 truncate">{user?.username}</p>
        </div>
        <button
          type="button"
          onClick={handleLogout}
          className="flex w-full items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 hover:text-rose-600 transition-colors cursor-pointer"
        >
          <LogOut className="h-4 w-4" />
          Sign Out
        </button>
      </div>
    </div>
  );

  return (
    <div className="min-h-svh flex bg-[#F4F6FA] overflow-x-clip">
      {/* Desktop Sidebar */}
      <aside className="hidden lg:block lg:w-64 lg:shrink-0 lg:sticky lg:top-0 lg:h-svh">{sidebarContent}</aside>

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden fade-group">
          <div
            className="fixed inset-0 bg-[#0C1744]/50"
            onClick={() => setMobileOpen(false)}
          />
          <div className="relative w-72 max-w-full h-full z-10">{sidebarContent}</div>
        </div>
      )}

      {/* Main Content */}
      <div className="flex-1 flex flex-col min-w-0">
        <header className="sticky top-0 z-30 flex items-center justify-between bg-white border-b border-slate-200 px-4 py-3 lg:px-8">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="lg:hidden rounded-md p-2 text-slate-600 hover:bg-slate-100"
              aria-label="Open navigation menu"
            >
              <Menu className="h-5 w-5" />
            </button>
            <div>
              <h1 className="text-sm font-semibold text-[#0C1744]">
                HR &amp; Payroll Management System
              </h1>
              <p className="text-xs text-slate-500">
                Dubai Operations - {appConfig?.timezone ?? 'Asia/Dubai'} ({appConfig?.currency ?? 'AED'})
              </p>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={handleLogout}
              className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 transition-colors cursor-pointer"
            >
              <LogOut className="h-3.5 w-3.5" />
              Sign Out
            </button>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">{children}</main>
      </div>
    </div>
  );
}
