import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from './cn';

export type BadgeVariant = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'brand';

export interface BadgeProps extends HTMLAttributes<HTMLSpanElement> {
  variant?: BadgeVariant;
  dot?: boolean;
  children: ReactNode;
}

const VARIANT_CLASSES: Record<BadgeVariant, string> = {
  success: 'bg-[var(--color-status-success-bg)] text-[var(--color-status-success)] border-[var(--color-status-success-border)]',
  warning: 'bg-[var(--color-status-warning-bg)] text-[var(--color-status-warning)] border-[var(--color-status-warning-border)]',
  danger: 'bg-[var(--color-status-danger-bg)] text-[var(--color-status-danger)] border-[var(--color-status-danger-border)]',
  info: 'bg-[var(--color-status-info-bg)] text-[var(--color-status-info)] border-[var(--color-status-info-border)]',
  brand: 'bg-[var(--color-brand-orange-soft)] text-[var(--color-brand-orange-text)] border-[var(--color-brand-orange-border)]',
  neutral: 'bg-[var(--color-surface-subtle)] text-[var(--color-text-primary)] border-[var(--color-border-default)]',
};

const DOT_CLASSES: Record<BadgeVariant, string> = {
  success: 'bg-[var(--color-status-success)]',
  warning: 'bg-[var(--color-status-warning)]',
  danger: 'bg-[var(--color-status-danger)]',
  info: 'bg-[var(--color-status-info)]',
  brand: 'bg-[var(--color-brand-orange)]',
  neutral: 'bg-slate-500',
};

export function Badge({ variant = 'neutral', dot = false, className, children, ...props }: BadgeProps) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold leading-tight whitespace-nowrap',
        VARIANT_CLASSES[variant],
        className,
      )}
      {...props}
    >
      {dot && <span aria-hidden="true" className={cn('h-1.5 w-1.5 rounded-full shrink-0', DOT_CLASSES[variant])} />}
      {children}
    </span>
  );
}
