import axios from 'axios';
import { getActiveBranchId, getBranchConfig, isBranchCrossOrigin, type BranchId } from './branch';

const TOKEN_STORAGE_KEY = 'hrms_auth_token';

function resolveBaseUrl(branchId: BranchId): string {
  const origin = getBranchConfig(branchId).apiOrigin;
  return `${origin}/api/v1`;
}

export const IS_CROSS_ORIGIN = isBranchCrossOrigin();

export const api = axios.create({
  baseURL: resolveBaseUrl(getActiveBranchId()),
  withCredentials: !isBranchCrossOrigin(),
  withXSRFToken: !isBranchCrossOrigin(),
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

export function syncApiToBranch(branchId: BranchId): void {
  const crossOrigin = isBranchCrossOrigin(branchId);
  api.defaults.baseURL = resolveBaseUrl(branchId);
  api.defaults.withCredentials = !crossOrigin;
  api.defaults.withXSRFToken = !crossOrigin;
}

if (typeof window !== 'undefined') {
  const savedToken = window.sessionStorage.getItem(TOKEN_STORAGE_KEY);
  if (savedToken) {
    api.defaults.headers.common.Authorization = `Bearer ${savedToken}`;
  }
}

export function setAuthToken(token: string | null): void {
  if (token) {
    api.defaults.headers.common.Authorization = `Bearer ${token}`;
    if (typeof window !== 'undefined') {
      window.sessionStorage.setItem(TOKEN_STORAGE_KEY, token);
    }
  } else {
    delete api.defaults.headers.common.Authorization;
    if (typeof window !== 'undefined') {
      window.sessionStorage.removeItem(TOKEN_STORAGE_KEY);
    }
  }
}

let unauthorizedCallback: (() => void) | null = null;

export function setUnauthorizedHandler(handler: () => void): () => void {
  unauthorizedCallback = handler;
  return () => {
    if (unauthorizedCallback === handler) {
      unauthorizedCallback = null;
    }
  };
}

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      const url = error.config?.url ?? '';
      if (!url.includes('/auth/login') && !url.includes('/auth/me')) {
        setAuthToken(null);
        unauthorizedCallback?.();
      }
    }
    return Promise.reject(error);
  },
);

export async function ensureCsrfCookie(branchId: BranchId = getActiveBranchId()): Promise<void> {
  if (isBranchCrossOrigin(branchId)) {
    return;
  }
  const origin = getBranchConfig(branchId).apiOrigin;
  await axios.get(`${origin}/sanctum/csrf-cookie`, {
    withCredentials: true,
    withXSRFToken: true,
  });
}

export function extractErrorMessage(err: unknown, fallback = 'An unexpected error occurred.'): string {
  if (axios.isAxiosError(err)) {
    const data = err.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    if (data?.errors) {
      const firstKey = Object.keys(data.errors)[0];
      if (firstKey && data.errors[firstKey]?.length) {
        return data.errors[firstKey][0];
      }
    }
    if (data?.message) {
      return data.message;
    }
  }
  return fallback;
}
