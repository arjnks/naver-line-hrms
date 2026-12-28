import { createContext, useContext } from 'react';
import type { BranchConfig, BranchId } from '../lib/branch';
import type { AppConfig, AuthUser } from '../types/hrms';

export interface AuthContextValue {
  user: AuthUser | null;
  appConfig: AppConfig | null;
  branchId: BranchId;
  branch: BranchConfig;
  currency: string;
  timezone: string;
  region: string;
  isLoading: boolean;
  switchBranch: (branchId: BranchId) => void;
  login: (login: string, password: string, branchId?: BranchId) => Promise<void>;
  logout: () => Promise<void>;
  refreshSession: () => Promise<void>;
  hasPermission: (...codes: string[]) => boolean;
}

export const AuthContext = createContext<AuthContextValue | null>(null);

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used inside AuthProvider');
  }
  return ctx;
}
