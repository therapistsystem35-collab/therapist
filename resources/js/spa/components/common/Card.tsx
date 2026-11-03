import type { ReactNode } from 'react';

/** Surface card. Title, subtitle, body, and actions. */
export function Card({
  title,
  subtitle,
  actions,
  children,
}: {
  title?: ReactNode;
  subtitle?: ReactNode;
  actions?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <section className="rounded-card border border-border bg-surface shadow-card">
      {(title !== undefined || subtitle !== undefined) && (
        <div className="border-b border-border px-4 py-3">
          {title !== undefined && <h2 className="text-base font-semibold text-foreground">{title}</h2>}
          {subtitle !== undefined && <p className="mt-1 text-control text-muted-foreground">{subtitle}</p>}
        </div>
      )}
      {children !== undefined && children !== null && children !== false ? <div className="px-4 py-3">{children}</div> : null}
      {actions !== undefined && <div className="flex flex-wrap items-center gap-2 border-t border-border px-4 py-3">{actions}</div>}
    </section>
  );
}
