import type { AriaRole, ReactNode } from 'react';
import { cn } from '../../lib/cn';
import { BrandMark } from './BrandMark';

/**
 * SectionOverlay — React port of resources/views/components/loading/section-overlay.blade.php.
 * Loading case "Async section" (and "Wizard / 2FA panel" with variant="pulse").
 *
 *   div.tl-loading-section[--pulse|--text] role=status aria-live=polite
 *     spinner  → BrandMark size=sm (.tl-loading-section__brand) + optional message
 *     skeleton → .tl-loading-skeleton > 3 lines (medium, short) + sr-only message
 *     pulse/text → message
 */
export type SectionOverlayVariant = 'spinner' | 'pulse' | 'skeleton' | 'text';

export interface SectionOverlayProps {
  show: boolean;
  variant?: SectionOverlayVariant;
  message?: ReactNode;
  role?: AriaRole;
  className?: string;
}

export function SectionOverlay({ show, variant = 'spinner', message, role = 'status', className }: SectionOverlayProps) {
  if (!show) {
    return null;
  }

  const variantClass =
    variant === 'pulse'
      ? 'tl-loading-section tl-loading-section--pulse'
      : variant === 'text'
        ? 'tl-loading-section tl-loading-section--text'
        : 'tl-loading-section';

  return (
    <div className={cn(variantClass, className)} role={role} aria-live="polite">
      {variant === 'spinner' && (
        <>
          <BrandMark size="sm" className="tl-loading-section__brand" />
          {message && <span>{message}</span>}
        </>
      )}
      {variant === 'skeleton' && (
        <>
          <div className="tl-loading-skeleton" aria-hidden="true">
            <div className="tl-loading-skeleton__line" />
            <div className="tl-loading-skeleton__line tl-loading-skeleton__line--medium" />
            <div className="tl-loading-skeleton__line tl-loading-skeleton__line--short" />
          </div>
          {message && <span className="sr-only">{message}</span>}
        </>
      )}
      {variant !== 'spinner' && variant !== 'skeleton' && message && <span>{message}</span>}
    </div>
  );
}
