import type { ReactNode } from 'react';

/** Settings block: title and help beside the fields, or `stacked` above them when the block has the whole width to itself. */
export function SettingsSection({
  title,
  description,
  children,
  stacked = false,
  bare = false,
}: {
  title: ReactNode;
  description?: ReactNode;
  children?: ReactNode;
  stacked?: boolean;
  /** Skip the section rule — use inside `SettingsSectionPair`. */
  bare?: boolean;
}) {
  const showDescription = description !== undefined && description !== null && description !== '';
  const frame = bare
    ? 'grid gap-5'
    : stacked
      ? 'grid gap-5 border-b border-border pb-8 last:border-b-0 last:pb-0'
      : 'grid gap-4 border-b border-border py-6 md:grid-cols-3 md:gap-6';

  return (
    <section className={frame}>
      <div className="grid content-start gap-1">
        <h2 className="text-section-title font-semibold">{title}</h2>
        {showDescription ? <p className="text-sm text-muted-foreground">{description}</p> : null}
      </div>
      <div className={stacked || bare ? 'grid content-start gap-4' : 'grid content-start gap-4 md:col-span-2'}>{children}</div>
    </section>
  );
}

/** Two settings blocks on one row from `md`, sharing one bottom rule. */
export function SettingsSectionPair({ children }: { children?: ReactNode }) {
  return <div className="grid items-start gap-6 border-b border-border pb-8 last:border-b-0 last:pb-0 md:grid-cols-2">{children}</div>;
}
