import axios from 'axios';

const API_ORIGIN = (import.meta.env.VITE_API_ORIGIN ?? '').replace(/\/$/, '');
const TOKEN_STORAGE_KEY = 'hrms_auth_token';

export const IS_CROSS_ORIGIN =
  Boolean(API_ORIGIN) && typeof window !== 'undefined' && API_ORIGIN !== window.location.origin;

export const api = axios.create({
  baseURL: `${API_ORIGIN}/api/v1`,
  withCredentials: !IS_CROSS_ORIGIN,
  withXSRFToken: !IS_CROSS_ORIGIN,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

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

export async function ensureCsrfCookie(): Promise<void> {
  if (IS_CROSS_ORIGIN) {
    return;
  }
  await axios.get(`${API_ORIGIN}/sanctum/csrf-cookie`, {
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
