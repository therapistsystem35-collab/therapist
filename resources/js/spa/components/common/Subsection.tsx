import type { ReactNode } from 'react';

/**
 * A titled block inside a card, with an optional action on the right. `divided` draws a 1px rule above it
 * ("Personal details" / "Contact information" in a settings card); the first one in its parent has no rule.
 */
export function Subsection({ title, actions, divided = false, children }: { title: ReactNode; actions?: ReactNode; divided?: boolean; children?: ReactNode }) {
  return (
    <section className={divided ? 'flex flex-col gap-2 border-t border-border pt-[0.7rem] first:border-t-0 first:pt-0' : 'flex flex-col gap-2'}>
      <div className="flex items-center justify-between gap-2">
        <h3 className={divided ? 'text-small font-semibold text-foreground' : 'text-sm font-semibold text-foreground'}>{title}</h3>
        {actions}
      </div>
      {children}
    </section>
  );
}
