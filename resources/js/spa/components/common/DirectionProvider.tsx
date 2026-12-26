import type { ReactNode } from 'react';
import { DirectionProvider as UiDirectionProvider } from '@/components/ui/direction';

/** Sets the reading direction for the kit's menus, popovers and selects below it. */
export function DirectionProvider({ dir, children }: { dir: 'ltr' | 'rtl'; children: ReactNode }) {
  return <UiDirectionProvider dir={dir}>{children}</UiDirectionProvider>;
}
