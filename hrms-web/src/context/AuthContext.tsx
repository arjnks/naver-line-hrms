import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type ReactNode } from 'react';
import { api, ensureCsrfCookie, setAuthToken, setUnauthorizedHandler, syncApiToBranch } from '../lib/api';
import {
  getActiveBranchId,
  getBranchConfig,
  isBranchCrossOrigin,
  setActiveBranchId,
  type BranchId,
} from '../lib/branch';
import type { AppConfig, AuthUser } from '../types/hrms';
import { AuthContext } from './auth-context';

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [branchId, setBranchId] = useState<BranchId>(() => getActiveBranchId());
  const branch = getBranchConfig(branchId);

  useEffect(() => {
    return setUnauthorizedHandler(() => {
      setAuthToken(null);
      queryClient.setQueryData(['auth-me', branchId], null);
      queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== 'auth-me' });
    });
  }, [queryClient, branchId]);

  const switchBranch = (nextBranchId: BranchId) => {
    if (nextBranchId === branchId) return;
    setAuthToken(null);
    setActiveBranchId(nextBranchId);
    syncApiToBranch(nextBranchId);
    queryClient.clear();
    setBranchId(nextBranchId);
  };

  const meQuery = useQuery({
    queryKey: ['auth-me', branchId],
    queryFn: async () => {
      if (!branch.configured) {
        return null;
      }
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
  const currency = appConfig?.currency ?? branch.currency;
  const timezone = appConfig?.timezone ?? branch.timezone;
  const region = appConfig?.region ?? branch.region;

  const refreshSession = async (targetBranchId: BranchId = branchId) => {
    await queryClient.invalidateQueries({ queryKey: ['auth-me', targetBranchId] });
    await queryClient.refetchQueries({ queryKey: ['auth-me', targetBranchId] });
  };

  const login = async (loginIdentifier: string, password: string, targetBranchId: BranchId = branchId) => {
    const targetBranch = getBranchConfig(targetBranchId);
    if (!targetBranch.configured) {
      throw new Error(
        `${targetBranch.label} server URL is not configured yet. Set VITE_API_ORIGIN_${targetBranch.id.toUpperCase()} in the hosting environment.`,
      );
    }

    if (targetBranchId !== branchId) {
      setAuthToken(null);
      setActiveBranchId(targetBranchId);
      syncApiToBranch(targetBranchId);
      queryClient.clear();
      setBranchId(targetBranchId);
    } else {
      syncApiToBranch(targetBranchId);
    }

    await ensureCsrfCookie(targetBranchId);
    const res = await api.post<{ user: AuthUser; token: string | null }>(
      '/auth/login',
      {
        login: loginIdentifier,
        password,
      },
      isBranchCrossOrigin(targetBranchId) ? { headers: { 'X-Auth-Mode': 'token' } } : undefined,
    );
    if (res.data.token) {
      setAuthToken(res.data.token);
    }
    await refreshSession(targetBranchId);
  };

  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } finally {
      setAuthToken(null);
      queryClient.setQueryData(['auth-me', branchId], null);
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
        branchId,
        branch,
        currency,
        timezone,
        region,
        isLoading: meQuery.isLoading,
        switchBranch,
        login,
        logout,
        refreshSession: () => refreshSession(branchId),
        hasPermission,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}
