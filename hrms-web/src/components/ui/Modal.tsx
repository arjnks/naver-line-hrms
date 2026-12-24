import { X } from 'lucide-react';
import { useEffect, useId, useRef, type ReactNode } from 'react';
import { cn } from './cn';

export interface ModalProps {
  open: boolean;
  onClose: () => void;
  title: ReactNode;
  description?: ReactNode;
  size?: 'sm' | 'md' | 'lg' | 'xl';
  footer?: ReactNode;
  children: ReactNode;
}

const SIZE_CLASSES: Record<NonNullable<ModalProps['size']>, string> = {
  sm: 'max-w-sm',
  md: 'max-w-md',
  lg: 'max-w-lg',
  xl: 'max-w-2xl',
};

/**
 * Native <dialog> modal with built-in top-layer stacking, aria-modal,
 * Escape dismissal, focus trapping, focus restoration, and inert background.
 */
export function Modal({ open, onClose, title, description, size = 'md', footer, children }: ModalProps) {
  const ref = useRef<HTMLDialogElement>(null);
  const titleId = useId();
  const descId = useId();

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open) {
      if (!dialog.open) {
        dialog.showModal();
      }
      document.body.style.overflow = 'hidden';
    } else if (dialog.open) {
      dialog.close();
      document.body.style.overflow = '';
    }
    return () => {
      document.body.style.overflow = '';
    };
  }, [open]);

  if (!open) return null;

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      aria-describedby={description ? descId : undefined}
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      onClick={(e) => {
        if (e.target === ref.current) {
          onClose();
        }
      }}
      className={cn(
        'm-auto w-[calc(100%-2rem)] rounded-[var(--radius-card)] border border-[var(--color-border-default)] bg-[var(--color-surface)] p-0 text-left shadow-[var(--shadow-modal)] backdrop:bg-[#0C1744]/50 backdrop:backdrop-blur-[1px] max-h-[90svh] overflow-y-auto modal-enter',
        SIZE_CLASSES[size],
      )}
    >
      <div className="flex items-start justify-between gap-4 border-b border-[var(--color-border-default)] px-5 py-4 sticky top-0 bg-[var(--color-surface)] z-10">
        <div className="min-w-0">
          <h3 id={titleId} className="text-base font-bold text-[var(--color-text-primary)]">
            {title}
          </h3>
          {description && (
            <p id={descId} className="mt-0.5 text-xs text-[var(--color-text-secondary)]">
              {description}
            </p>
          )}
        </div>
        <button
          type="button"
          onClick={onClose}
          aria-label="Close dialog"
          className="rounded-[var(--radius-control)] p-1 text-slate-500 hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-text-primary)] cursor-pointer shrink-0"
        >
          <X className="h-4 w-4" />
        </button>
      </div>
      <div className="p-5">{children}</div>
      {footer && (
        <div className="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--color-border-default)] bg-[var(--color-surface-subtle)]/50 px-5 py-3">
          {footer}
        </div>
      )}
    </dialog>
  );
}
