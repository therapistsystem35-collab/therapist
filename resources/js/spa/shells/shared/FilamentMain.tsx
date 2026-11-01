import type { ReactNode } from 'react';

/**
 * Filament's layout wrappers around every page (vendor/filament/filament/resources/views/components/layout/index):
 *   div.fi-main-ctn > main.fi-main.fi-width-{7xl | none}
 * Admin and Patient use the default max width (7xl); Physio sets ->maxContentWidth(Width::None).
 * The `.fi-layout` root wraps the whole shell (see each shell).
 */
export function FilamentMain({ width, children }: { width: '7xl' | 'none'; children: ReactNode }) {
  return (
    <div className="fi-main-ctn">
      <main className={`fi-main fi-width-${width}`}>{children}</main>
    </div>
  );
}
