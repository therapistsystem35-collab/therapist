import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * The slot left of the phone box: holds the country button, or the open list in its place. The open list is the
 * shared FlagSearchableSelect; its trigger wears the closed button's face through the descendant utilities below,
 * because the kit button takes no className. The selector (.cls button[role=combobox]) is more specific than the kit's own
 * single-class utilities, so it wins as the old unlayered rule did.
 */
const PICKER_TRIGGER =
  '[&_button[role=combobox]]:min-h-12 [&_button[role=combobox]]:w-auto [&_button[role=combobox]]:min-w-[5.75rem] [&_button[role=combobox]]:gap-2 [&_button[role=combobox]]:[border:1px_solid_var(--tl-input-border)] [&_button[role=combobox]]:rounded-brand-control [&_button[role=combobox]]:bg-tl-surface [&_button[role=combobox]]:ps-3 [&_button[role=combobox]]:pe-2 [&_button[role=combobox]]:text-tl-text [&_button[role=combobox]]:[font-size:max(16px,1rem)] [&_button[role=combobox]]:font-normal';

export function BookingCountryPicker({ picking, children }: { picking: boolean; children: ReactNode }) {
  return (
    <div className={cn('relative flex flex-none', picking && PICKER_TRIGGER)} data-country-picker>
      {children}
    </div>
  );
}
