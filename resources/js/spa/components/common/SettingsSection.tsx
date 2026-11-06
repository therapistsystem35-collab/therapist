import type { ReactNode } from 'react';

/** Settings block: title and help beside the fields. */
export function SettingsSection({ title, description, children }: { title: ReactNode; description?: ReactNode; children?: ReactNode }) {
  const showDescription = description !== undefined && description !== null && description !== '';

  return (
    <section className="grid gap-4 border-b border-border py-6 md:grid-cols-3 md:gap-6">
      <div className="grid content-start gap-1">
        <h2 className="text-section-title font-semibold">{title}</h2>
        {showDescription ? <p className="text-sm text-muted-foreground">{description}</p> : null}
      </div>
      <div className="grid content-start gap-4 md:col-span-2">{children}</div>
    </section>
  );
}
