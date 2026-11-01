import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * PageFrame — <x-filament::page> / <x-filament-panels::page> (49 pages): the wrappers Filament renders
 * around page content (pages here set no Filament heading, so the header container stays empty).
 *   div.fi-page > div.fi-page-header-main-ctn > div.fi-page-main > div.fi-page-content
 */
export function PageFrame({ className, children }: { className?: string; children?: ReactNode }) {
  return (
    <div className={cn('fi-page', className)}>
      <div className="fi-page-header-main-ctn">
        <div className="fi-page-main">
          <div className="fi-page-content">{children}</div>
        </div>
      </div>
    </div>
  );
}
