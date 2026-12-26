import type { ReactNode } from 'react';
import { EllipsisVerticalIcon } from '@/components/common/icons';
import { DropdownMenu } from '@/components/common/DropdownMenu';

/** The three-dot actions menu in a physio modal header (.dc-kebab, Filament appointments.css). Items are DropdownMenuItem parts. */
export function ModalKebabMenu({ label, disabled = false, children }: { label: string; disabled?: boolean; children: ReactNode }) {
  return (
    <DropdownMenu
      appearance="physio"
      align="end"
      label={label}
      trigger={
        <button
          type="button"
          aria-label={label}
          disabled={disabled}
          className="inline-flex size-9 items-center justify-center rounded-sm text-modal-close hover:bg-modal-menu-hover hover:text-modal-menu-hover-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-55"
        >
          <EllipsisVerticalIcon aria-hidden="true" size={16} />
        </button>
      }
    >
      {children}
    </DropdownMenu>
  );
}
