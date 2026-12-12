import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, type ReactNode } from 'react';
import { api, ensureCsrfCookie, IS_CROSS_ORIGIN, setAuthToken, setUnauthorizedHandler } from '../lib/api';
import type { AppConfig, AuthUser } from '../types/hrms';
import { AuthContext } from './auth-context';

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();

  useEffect(() => {
    return setUnauthorizedHandler(() => {
      setAuthToken(null);
      queryClient.setQueryData(['auth-me'], null);
      queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== 'auth-me' });
    });
  }, [queryClient]);

  const meQuery = useQuery({
    queryKey: ['auth-me'],
    queryFn: async () => {
      try {
        const res = await api.get<{ user: AuthUser; app: AppConfig }>('/auth/me');
        return res.data;
      } catch {
        return null;
      }
    },
    retry: false,
    staleTime: 10_000,
  });

  const user = meQuery.data?.user ?? null;
  const appConfig = meQuery.data?.app ?? null;

  const refreshSession = async () => {
    await queryClient.invalidateQueries({ queryKey: ['auth-me'] });
    await meQuery.refetch();
  };

  const login = async (loginIdentifier: string, password: string) => {
    await ensureCsrfCookie();
    const res = await api.post<{ user: AuthUser; token: string | null }>(
      '/auth/login',
      {
        login: loginIdentifier,
        password,
      },
      IS_CROSS_ORIGIN ? { headers: { 'X-Auth-Mode': 'token' } } : undefined,
    );
    if (res.data.token) {
      setAuthToken(res.data.token);
    }
    await refreshSession();
  };

  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } finally {
      setAuthToken(null);
      queryClient.setQueryData(['auth-me'], null);
      queryClient.clear();
    }
  };

  const hasPermission = (...codes: string[]): boolean => {
    if (!user || !user.is_active) return false;
    if (user.role?.name === 'admin') return true;
    return codes.some((code) => user.permissions.includes(code));
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        appConfig,
        isLoading: meQuery.isLoading,
        login,
        logout,
        refreshSession,
        hasPermission,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}
