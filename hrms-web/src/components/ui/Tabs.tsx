import { useRef, type KeyboardEvent } from 'react';
import { cn } from './cn';

export interface TabItem<T extends string = string> {
  key: T;
  label: string;
  badge?: number | string;
}

export interface TabsProps<T extends string = string> {
  items: Array<TabItem<T>>;
  activeKey: T;
  onChange: (key: T) => void;
  ariaLabel?: string;
  className?: string;
}

export function Tabs<T extends string = string>({
  items,
  activeKey,
  onChange,
  ariaLabel = 'Section tabs',
  className,
}: TabsProps<T>) {
  const refs = useRef<Array<HTMLButtonElement | null>>([]);

  const handleKeyDown = (idx: number, e: KeyboardEvent<HTMLButtonElement>) => {
    let nextIdx = -1;
    if (e.key === 'ArrowRight') nextIdx = (idx + 1) % items.length;
    else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + items.length) % items.length;
    else if (e.key === 'Home') nextIdx = 0;
    else if (e.key === 'End') nextIdx = items.length - 1;
    if (nextIdx >= 0) {
      e.preventDefault();
      refs.current[nextIdx]?.focus();
      onChange(items[nextIdx].key);
    }
  };

  return (
    <div
      role="tablist"
      aria-label={ariaLabel}
      className={cn(
        'flex flex-wrap gap-1 border-b border-[var(--color-border-default)] overflow-x-auto',
        className,
      )}
    >
      {items.map((item, idx) => {
        const selected = item.key === activeKey;
        return (
          <button
            key={item.key}
            ref={(el) => {
              refs.current[idx] = el;
            }}
            type="button"
            role="tab"
            id={`tab-${item.key}`}
            aria-selected={selected}
            tabIndex={selected ? 0 : -1}
            onClick={() => onChange(item.key)}
            onKeyDown={(e) => handleKeyDown(idx, e)}
            className={cn(
              'relative inline-flex items-center gap-1.5 px-3.5 py-2.5 text-sm font-semibold border-b-2 -mb-px transition-colors duration-150 cursor-pointer whitespace-nowrap',
              selected
                ? 'border-[var(--color-brand-orange)] text-[var(--color-brand-orange-text)]'
                : 'border-transparent text-[var(--color-text-secondary)] hover:text-[var(--color-text-primary)]',
            )}
          >
            <span>{item.label}</span>
            {item.badge !== undefined && (
              <span
                className={cn(
                  'rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums leading-none',
                  selected
                    ? 'bg-[var(--color-brand-orange-soft)] text-[var(--color-brand-orange-text)]'
                    : 'bg-[var(--color-surface-subtle)] text-[var(--color-text-secondary)]',
                )}
              >
                {item.badge}
              </span>
            )}
          </button>
        );
      })}
    </div>
  );
}
