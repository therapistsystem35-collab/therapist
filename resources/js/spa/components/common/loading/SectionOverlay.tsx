import type { AriaRole, ReactNode } from 'react';
import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';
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
    <div className={`absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-card/80 p-4 text-control font-semibold text-foreground backdrop-blur-[2px] ${pulse}`} role={role} aria-live="polite">
      {variant === 'spinner' && (
        <>
          <BrandMark size="sm" />
          {message && <span>{message}</span>}
        </>
      )}
      {variant === 'skeleton' && (
        <>
          <div className="flex w-full max-w-xs flex-col gap-2" aria-hidden="true">
            <UiSkeleton className="h-3 w-full" />
            <UiSkeleton className="h-3 w-2/3" />
            <UiSkeleton className="h-3 w-1/2" />
          </div>
          {message && <span className="sr-only">{message}</span>}
        </>
      )}
      {variant !== 'spinner' && variant !== 'skeleton' && message && <span>{message}</span>}
    </div>
  );
}
