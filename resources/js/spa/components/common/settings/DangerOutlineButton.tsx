import type { ButtonHTMLAttributes } from 'react';
import { Button as UiButton } from '@/components/ui/button';

/**
 * The red outlined button of a destructive row action (Filament's `pcd-btn--danger-outline`: "Log out" on a device row).
 * The quiet counterpart of the solid `danger` button; the section size, 44px tall below 1024px.
 */
export function DangerOutlineButton({ type = 'button', children, ...rest }: Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'>) {
  return (
    <UiButton
      type={type}
      variant="outline"
      size="section"
      data-tone="danger-outline"
      className="border-destructive/40 text-destructive hover:border-destructive/60 hover:bg-destructive/5 hover:text-destructive"
      {...rest}
    >
      {children}
    </UiButton>
  );
}
