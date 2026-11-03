import type { AriaRole, ReactNode } from 'react';
import { BrandMark } from './BrandMark';

export type SectionOverlayVariant = 'spinner' | 'pulse' | 'skeleton' | 'text';

export interface SectionOverlayProps {
  show: boolean;
  variant?: SectionOverlayVariant;
  message?: ReactNode;
  role?: AriaRole;
}

/** Covers the nearest relative parent while a section loads. */
export function SectionOverlay({ show, variant = 'spinner', message, role = 'status' }: SectionOverlayProps) {
  if (!show) {
    return null;
  }

  const pulse = variant === 'pulse' ? 'animate-pulse' : '';

  return (
    <div className={`absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-surface/80 p-4 text-control font-semibold text-foreground backdrop-blur-[2px] ${pulse}`} role={role} aria-live="polite">
      {variant === 'spinner' && (
        <>
          <BrandMark size="sm" />
          {message && <span>{message}</span>}
        </>
      )}
      {variant === 'skeleton' && (
        <>
          <div className="flex w-full max-w-xs flex-col gap-2" aria-hidden="true">
            <div className="h-3 w-full animate-pulse rounded-control bg-[color-mix(in_srgb,var(--muted-foreground)_25%,var(--background))]" />
            <div className="h-3 w-2/3 animate-pulse rounded-control bg-[color-mix(in_srgb,var(--muted-foreground)_25%,var(--background))]" />
            <div className="h-3 w-1/2 animate-pulse rounded-control bg-[color-mix(in_srgb,var(--muted-foreground)_25%,var(--background))]" />
          </div>
          {message && <span className="sr-only">{message}</span>}
        </>
      )}
      {variant !== 'spinner' && variant !== 'skeleton' && message && <span>{message}</span>}
    </div>
  );
}
