import { zodResolver } from '@hookform/resolvers/zod';
import { Building2, Eye, EyeOff, Lock, User } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useNavigate } from 'react-router-dom';
import { z } from 'zod';
import { Button } from '../components/ui';
import { useAuth } from '../context/auth-context';
import { extractErrorMessage } from '../lib/api';
import { BRANCH_LIST, getBranchConfig, type BranchId } from '../lib/branch';

const loginSchema = z.object({
  login: z.string().trim().min(1, 'Username or email is required.'),
  password: z.string().min(1, 'Password is required.'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export function LoginPage() {
  const { login, branchId, switchBranch } = useAuth();
  const navigate = useNavigate();
  const [selectedBranch, setSelectedBranch] = useState<BranchId>(branchId);
  const [serverError, setServerError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);

  const activeBranch = getBranchConfig(selectedBranch);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { login: '', password: '' },
  });

  const handleBranchChange = (nextBranch: BranchId) => {
    setSelectedBranch(nextBranch);
    setServerError(null);
    switchBranch(nextBranch);
  };

  const onSubmit = async (values: LoginFormValues) => {
    setServerError(null);
    if (!activeBranch.configured) {
      setServerError(
        `${activeBranch.label} backend is not configured yet. Add VITE_API_ORIGIN_${activeBranch.id.toUpperCase()} in Vercel and redeploy.`,
      );
      return;
    }
    try {
      await login(values.login, values.password, selectedBranch);
      navigate('/', { replace: true });
    } catch (err) {
      setServerError(extractErrorMessage(err, 'Unable to sign in. Please verify your credentials.'));
    }
  };

  return (
    <div className="min-h-svh flex flex-col justify-center items-center bg-eased-brand px-4 py-10">
      <div className="w-full max-w-md overflow-hidden rounded-[var(--radius-card)] border border-[var(--color-border-default)] bg-white shadow-navy-tint">
        <div className="bg-[var(--color-brand-orange)] px-6 py-5 flex justify-center">
          <img
            src="/brand/ngl_logo.jpg"
            alt="NAVER LINE - We bring you the World."
            decoding="async"
            className="h-auto w-full max-w-[260px] object-contain bg-[var(--color-brand-orange)]"
          />
        </div>

        <div className="p-6 sm:p-8">
          <div className="mb-6">
            <h1 className="text-xl font-bold tracking-[-0.015em] text-[var(--color-text-primary)]">
              HR &amp; Payroll Portal
            </h1>
            <p className="mt-1 text-sm text-[var(--color-text-secondary)]">
              Select your branch and sign in with your NAVER LINE credentials.
            </p>
          </div>

          {!activeBranch.configured && (
            <div
              role="alert"
              className="mb-5 rounded-[var(--radius-control)] border border-[var(--color-status-warning-border)] bg-[var(--color-status-warning-bg)] px-4 py-3 text-xs text-[var(--color-status-warning)]"
            >
              <strong>{activeBranch.label}</strong> is not linked to a server URL yet. Configure{' '}
              <code className="font-mono font-semibold">VITE_API_ORIGIN_{activeBranch.id.toUpperCase()}</code> in
              Vercel environment variables and redeploy to activate this branch.
            </div>
          )}

          {serverError && (
            <div
              role="alert"
              className="mb-5 rounded-[var(--radius-control)] border border-[var(--color-status-danger-border)] bg-[var(--color-status-danger-bg)] px-4 py-3 text-sm text-[var(--color-status-danger)]"
            >
              {serverError}
            </div>
          )}

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <div>
              <label htmlFor="branch" className="block text-xs font-semibold text-[var(--color-text-primary)]">
                Office Branch
              </label>
              <div className="relative mt-1.5">
                <Building2
                  className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"
                  aria-hidden="true"
                />
                <select
                  id="branch"
                  value={selectedBranch}
                  onChange={(e) => handleBranchChange(e.target.value as BranchId)}
                  className="h-10 w-full rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white pl-10 pr-3 text-sm font-medium text-[var(--color-text-strong)] focus:border-[var(--color-brand-navy)]"
                >
                  {BRANCH_LIST.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.label} ({b.currency})
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div>
              <label htmlFor="login" className="block text-xs font-semibold text-[var(--color-text-primary)]">
                Username or Email
              </label>
              <div className="relative mt-1.5">
                <User className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" aria-hidden="true" />
                <input
                  id="login"
                  type="text"
                  autoComplete="username"
                  aria-invalid={Boolean(errors.login) || undefined}
                  aria-describedby={errors.login ? 'login-err' : undefined}
                  placeholder="e.g. admin or hr.manager"
                  className="h-10 w-full rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white pl-10 pr-3 text-sm text-[var(--color-text-strong)] placeholder:text-slate-500 focus:border-[var(--color-brand-navy)]"
                  {...register('login')}
                />
              </div>
              {errors.login && (
                <p id="login-err" role="alert" className="mt-1 text-xs text-[var(--color-status-danger)]">
                  {errors.login.message}
                </p>
              )}
            </div>

            <div>
              <label htmlFor="password" className="block text-xs font-semibold text-[var(--color-text-primary)]">
                Password
              </label>
              <div className="relative mt-1.5">
                <Lock className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" aria-hidden="true" />
                <input
                  id="password"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  aria-invalid={Boolean(errors.password) || undefined}
                  aria-describedby={errors.password ? 'password-err' : undefined}
                  placeholder="Enter your password"
                  className="h-10 w-full rounded-[var(--radius-control)] border border-[var(--color-border-strong)] bg-white pl-10 pr-10 text-sm text-[var(--color-text-strong)] placeholder:text-slate-500 focus:border-[var(--color-brand-navy)]"
                  {...register('password')}
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-slate-600 hover:text-[var(--color-text-primary)] cursor-pointer"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
              {errors.password && (
                <p id="password-err" role="alert" className="mt-1 text-xs text-[var(--color-status-danger)]">
                  {errors.password.message}
                </p>
              )}
            </div>

            <Button
              type="submit"
              variant="primary"
              size="lg"
              loading={isSubmitting}
              disabled={!activeBranch.configured}
              className="mt-2 w-full"
            >
              {isSubmitting ? 'Signing in...' : `Sign In to ${activeBranch.shortLabel}`}
            </Button>
          </form>

          <p className="mt-6 text-center text-xs text-[var(--color-text-secondary)]">
            {activeBranch.label} &middot; {activeBranch.timezone} ({activeBranch.currency}) &middot; Access is audited
          </p>
        </div>
      </div>
    </div>
  );
}
