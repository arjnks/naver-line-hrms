export type BranchId = 'dubai' | 'palakkad';

export interface BranchConfig {
  id: BranchId;
  label: string;
  shortLabel: string;
  timezone: string;
  currency: string;
  region: 'uae' | 'india';
  apiOrigin: string;
  configured: boolean;
}

const BRANCH_STORAGE_KEY = 'hrms_active_branch';

const dubaiOrigin = (
  (import.meta.env.VITE_API_ORIGIN_DUBAI as string | undefined) ??
  (import.meta.env.VITE_API_ORIGIN as string | undefined) ??
  ''
)
  .trim()
  .replace(/\/$/, '');

const palakkadOrigin = ((import.meta.env.VITE_API_ORIGIN_PALAKKAD as string | undefined) ?? '')
  .trim()
  .replace(/\/$/, '');

export const BRANCH_LIST: BranchConfig[] = [
  {
    id: 'dubai',
    label: 'Dubai (UAE)',
    shortLabel: 'Dubai',
    timezone: 'Asia/Dubai',
    currency: 'AED',
    region: 'uae',
    apiOrigin: dubaiOrigin,
    configured: Boolean(dubaiOrigin) || !import.meta.env.PROD,
  },
  {
    id: 'palakkad',
    label: 'Palakkad (India)',
    shortLabel: 'Palakkad',
    timezone: 'Asia/Kolkata',
    currency: 'INR',
    region: 'india',
    apiOrigin: palakkadOrigin,
    configured: Boolean(palakkadOrigin),
  },
];

export function getBranchConfig(id: BranchId): BranchConfig {
  return BRANCH_LIST.find((b) => b.id === id) ?? BRANCH_LIST[0];
}

export function getActiveBranchId(): BranchId {
  if (typeof window === 'undefined') return 'dubai';
  const saved = window.sessionStorage.getItem(BRANCH_STORAGE_KEY);
  return saved === 'palakkad' ? 'palakkad' : 'dubai';
}

export function setActiveBranchId(id: BranchId): void {
  if (typeof window !== 'undefined') {
    window.sessionStorage.setItem(BRANCH_STORAGE_KEY, id);
  }
}

export function isBranchCrossOrigin(id: BranchId = getActiveBranchId()): boolean {
  const origin = getBranchConfig(id).apiOrigin;
  return Boolean(origin) && typeof window !== 'undefined' && origin !== window.location.origin;
}

export function getRegionLabels(region: string) {
  if (region === 'india') {
    return {
      officeName: 'Palakkad',
      idDocLabel: 'Aadhaar / PAN',
      idDocNumberLabel: 'Aadhaar / PAN Number',
      idDocExpiryLabel: 'ID Expiry (Optional)',
      idDocPlaceholder: 'e.g. PAN or Aadhaar',
      visaTypeLabel: 'Work Permit / Category',
      visaExpiryLabel: 'Permit Expiry (Optional)',
      bankCodeLabel: 'Account No. / IFSC',
      bankCodePlaceholder: 'Account No. / IFSC',
      addressPlaceholder: 'House, street, area, Palakkad, Kerala, India',
    };
  }

  return {
    officeName: 'Dubai',
    idDocLabel: 'Emirates ID',
    idDocNumberLabel: 'Emirates ID Number',
    idDocExpiryLabel: 'Emirates ID Expiry',
    idDocPlaceholder: '784-...',
    visaTypeLabel: 'Visa Type',
    visaExpiryLabel: 'Visa Expiry',
    bankCodeLabel: 'IBAN',
    bankCodePlaceholder: 'AE...',
    addressPlaceholder: 'Apartment, street, area, Dubai, UAE',
  };
}
