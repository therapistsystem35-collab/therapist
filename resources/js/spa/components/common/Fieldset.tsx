import type { ReactNode } from 'react';

/** Disables every control inside while a form saves, without adding a box of its own. */
export function Fieldset({ disabled = false, children }: { disabled?: boolean; children?: ReactNode }) {
  return (
    <fieldset disabled={disabled} className="contents">
      {children}
    </fieldset>
  );
}
