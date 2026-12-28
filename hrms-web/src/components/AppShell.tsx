import {
  Award,
  Banknote,
  BarChart3,
  Briefcase,
  Building2,
  CalendarClock,
  CalendarDays,
  ClipboardList,
  Clock,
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
import { useEffect, useState, type ReactNode } from 'react';
import { NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/auth-context';
import { Badge } from './ui';

interface NavItem {
  label: string;
  to: string;
  icon: typeof LayoutDashboard;
  requiredPermissions?: string[];
}

interface NavGroup {
  title: string;
  items: NavItem[];
}

const NAV_GROUPS: NavGroup[] = [
  {
    title: 'Core Operations',
    items: [
      { label: 'Dashboard', to: '/', icon: LayoutDashboard },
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
    ],
  },
  {
    title: 'Compensation & Exit',
    items: [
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
        requiredPermissions: [
          'loans.request_own',
          'loans.recommend',
          'loans.approve',
          'loans.process',
          'settlement.prepare',
          'settlement.verify',
          'settlement.approve',
        ],
      },
    ],
  },
  {
    title: 'Talent & Reports',
    items: [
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
    ],
  },
  {
    title: 'Administration',
    items: [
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
    ],
  },
];

export function AppShell({ children }: { children: ReactNode }) {
  const { user, appConfig, branch, currency, timezone, logout, hasPermission } = useAuth();
  const [mobileOpen, setMobileOpen] = useState(false);
  const navigate = useNavigate();

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return;
      if (mobileOpen) {
        setMobileOpen(false);
        return;
      }
      const dialogs = document.querySelectorAll<HTMLElement>('[role="dialog"]');
      const topDialog = dialogs[dialogs.length - 1];
      if (!topDialog || topDialog.tagName === 'DIALOG') return;
      const closeBtn = Array.from(topDialog.querySelectorAll<HTMLButtonElement>('button')).find(
        (b) => /^(cancel|close)$/i.test((b.textContent ?? '').trim()) || /close/i.test(b.getAttribute('aria-label') ?? ''),
      );
      closeBtn?.click();
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [mobileOpen]);

  const visibleGroups = NAV_GROUPS.map((group) => ({
    ...group,
    items: group.items.filter(
      (item) => !item.requiredPermissions || hasPermission(...item.requiredPermissions),
    ),
  })).filter((group) => group.items.length > 0);

  const handleLogout = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  const navLinkClass = ({ isActive }: { isActive: boolean }) =>
    `flex items-center gap-3 rounded-lg border -mx-1.5 px-4 py-2 text-sm font-medium transition-colors duration-150 ${
      isActive
        ? 'bg-[var(--color-brand-orange-soft)] text-[var(--color-brand-orange-text)] border-[var(--color-brand-orange-border)] font-semibold'
        : 'border-transparent text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-text-primary)]'
    }`;

  const sidebarContent = (
    <div className="flex h-full flex-col bg-white border-r border-[var(--color-border-default)]">
      <div className="bg-[var(--color-background)] border-b border-[var(--color-border-default)] px-5 py-3.5 flex items-center justify-between gap-2">
        <img
          src="/brand/logo_new.jpg"
          alt="NAVER LINE"
          decoding="async"
          className="h-auto w-full max-w-[175px] object-contain"
        />
        <button
          type="button"
          onClick={() => setMobileOpen(false)}
          className="lg:hidden rounded-lg p-1.5 text-slate-600 hover:bg-slate-200 cursor-pointer"
          aria-label="Close navigation menu"
        >
          <X className="h-5 w-5" />
        </button>
      </div>

      <nav aria-label="Primary navigation" className="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 space-y-5">
        {user?.employee?.id && (
          <div className="space-y-0.5">
            <NavLink
              to={`/employees/${user.employee.id}`}
              onClick={() => setMobileOpen(false)}
              className={navLinkClass}
            >
              <UserCircle className="h-4 w-4 shrink-0" aria-hidden="true" />
              <span>My Profile</span>
            </NavLink>
          </div>
        )}

        {visibleGroups.map((group) => (
          <div key={group.title} className="space-y-1">
            <p className="px-2.5 text-xs font-semibold uppercase tracking-wider text-slate-600">
              {group.title}
            </p>
            <div className="space-y-0.5">
              {group.items.map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.to === '/' || item.to === '/reports'}
                    onClick={() => setMobileOpen(false)}
                    className={navLinkClass}
                  >
                    <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>{item.label}</span>
                  </NavLink>
                );
              })}
            </div>
          </div>
        ))}
      </nav>

      {/* Single canonical account & sign-out area */}
      <div className="border-t border-[var(--color-border-default)] bg-[var(--color-background)]/60 p-4 space-y-3">
        <div className="min-w-0">
          <div className="flex items-center gap-1.5 text-xs font-semibold text-[var(--color-brand-orange-text)]">
            <ShieldCheck className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <span className="truncate">{user?.role?.label ?? 'Authenticated'}</span>
          </div>
          <p className="mt-1 text-sm font-semibold text-[var(--color-text-primary)] truncate">{user?.name}</p>
          <p className="text-xs text-[var(--color-text-secondary)] truncate font-mono">{user?.username}</p>
        </div>
        <button
          type="button"
          onClick={handleLogout}
          className="flex w-full h-9 items-center justify-center gap-2 rounded-lg border border-[var(--color-border-strong)] bg-white px-3 text-xs font-semibold text-[var(--color-text-primary)] hover:bg-[var(--color-status-danger-bg)] hover:text-[var(--color-status-danger)] hover:border-[var(--color-status-danger-border)] transition-colors cursor-pointer"
        >
          <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
          Sign Out
        </button>
      </div>
    </div>
  );

  return (
    <div className="min-h-svh flex bg-[var(--color-background)] overflow-x-clip">
      <aside className="hidden lg:block lg:w-64 lg:shrink-0 lg:sticky lg:top-0 lg:h-svh">
        {sidebarContent}
      </aside>

      {mobileOpen && (
        <div
          role="dialog"
          aria-modal="true"
          aria-label="Navigation menu"
          className="fixed inset-0 z-50 flex lg:hidden fade-group"
        >
          <div
            className="fixed inset-0 bg-[#0C1744]/50"
            onClick={() => setMobileOpen(false)}
          />
          <div className="relative w-72 max-w-[85vw] h-full z-10 shadow-[var(--shadow-modal)]">
            {sidebarContent}
          </div>
        </div>
      )}

      <div className="flex-1 flex flex-col min-w-0">
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between bg-white border-b border-[var(--color-border-default)] px-4 lg:px-8 gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="lg:hidden rounded-lg p-2 text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
              aria-label="Open navigation menu"
            >
              <Menu className="h-5 w-5" />
            </button>
            <div className="min-w-0">
              <h1 className="text-sm font-semibold text-[var(--color-text-primary)] truncate">
                HR &amp; Payroll Management System
              </h1>
              <p className="text-xs text-[var(--color-text-secondary)] truncate tabular-nums">
                {appConfig?.branch_name ?? branch.label} &middot; {timezone} ({currency})
              </p>
            </div>
          </div>

          <div className="hidden sm:flex items-center gap-2 shrink-0">
            <Badge variant={branch.id === 'palakkad' ? 'warning' : 'info'}>{branch.shortLabel}</Badge>
            <Badge variant="neutral">{user?.role?.label ?? 'Workspace'}</Badge>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto min-w-0">
          {children}
        </main>
      </div>
    </div>
  );
}
