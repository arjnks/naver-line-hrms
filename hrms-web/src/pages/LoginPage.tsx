import { zodResolver } from '@hookform/resolvers/zod';
import { Eye, EyeOff, Lock, User } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Navigate, useNavigate } from 'react-router-dom';
import { z } from 'zod';
import { useAuth } from '../context/auth-context';
import { extractErrorMessage } from '../lib/api';

const loginSchema = z.object({
  login: z.string().trim().min(1, 'Username or email is required'),
  password: z.string().min(1, 'Password is required'),
});

type LoginFormValues = z.infer<typeof loginSchema>;

export function LoginPage() {
  const { user, login } = useAuth();
  const navigate = useNavigate();
  const [serverError, setServerError] = useState<string | null>(null);
  const [showPassword, setShowPassword] = useState(false);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
  });

  if (user) {
    return <Navigate to="/" replace />;
  }

  const onSubmit = async (values: LoginFormValues) => {
    setServerError(null);
    try {
      await login(values.login, values.password);
      navigate('/', { replace: true });
    } catch (err) {
      setServerError(extractErrorMessage(err, 'Unable to sign in. Please verify your credentials.'));
    }
  };

  return (
    <div className="min-h-svh flex flex-col justify-center items-center bg-eased-brand px-4 py-10">
      <div className="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-navy-tint">
        {/* Official Brand Header matched to #FF6800 to avoid seam/distortion */}
        <div className="bg-[#FF6800] px-6 py-5 flex justify-center">
          <img
            src="/brand/ngl_logo.jpg"
            alt="NAVER LINE - We bring you the World."
            decoding="async"
            className="h-auto w-full max-w-[270px] object-contain bg-[#FF6800]"
          />
        </div>

        <div className="p-6 sm:p-8">
          <div className="mb-6">
            <h1 className="text-xl font-bold text-[#0C1744]">HR &amp; Payroll Portal</h1>
            <p className="mt-1 text-sm text-slate-500">
              Sign in with your assigned NAVER LINE credentials.
            </p>
          </div>

          {serverError && (
            <div
              role="alert"
              className="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"
            >
              {serverError}
            </div>
          )}

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
            <div>
              <label htmlFor="login" className="block text-sm font-medium text-slate-700">
                Username or Email
              </label>
              <div className="relative mt-1.5">
                <User className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                  id="login"
                  type="text"
                  autoComplete="username"
                  placeholder="e.g. admin or hr.manager"
                  className="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0C1744] focus:ring-2 focus:ring-[#0C1744]/15"
                  {...register('login')}
                />
              </div>
              {errors.login && (
                <p className="mt-1 text-xs text-rose-600">{errors.login.message}</p>
              )}
            </div>

            <div>
              <label htmlFor="password" className="block text-sm font-medium text-slate-700">
                Password
              </label>
              <div className="relative mt-1.5">
                <Lock className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                  id="password"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  placeholder="Enter your password"
                  className="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-10 pr-10 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0C1744] focus:ring-2 focus:ring-[#0C1744]/15"
                  {...register('password')}
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
              {errors.password && (
                <p className="mt-1 text-xs text-rose-600">{errors.password.message}</p>
              )}
            </div>

            <button
              type="submit"
              disabled={isSubmitting}
              className="mt-2 w-full rounded-lg bg-[#0C1744] px-4 py-2.5 text-sm font-semibold text-white shadow-navy-tint hover:bg-[#1E2547] focus-visible:ring-2 focus-visible:ring-[#FF6800] disabled:opacity-60 transition-colors cursor-pointer"
            >
              {isSubmitting ? 'Signing in...' : 'Sign In'}
            </button>
          </form>

          <p className="mt-6 text-center text-xs text-slate-400">
            Dubai Timezone (Asia/Dubai) &bull; Access is audited
          </p>
        </div>
      </div>
    </div>
  );
}
