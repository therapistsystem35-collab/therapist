import type { ReactNode } from 'react';
import { Switch } from '@/components/common/Switch';

/** The builder's centered column, for the tabs beside it (preview, settings), so every tab lines up with the cards. */
export function FormBuilderColumn({ children }: { children?: ReactNode }) {
  return <div className="mx-auto flex w-full max-w-3xl flex-col gap-3">{children}</div>;
}

/** A titled card in that column (the settings, the preview frame). */
export function FormBuilderPanel({ title, description, children }: { title?: ReactNode; description?: ReactNode; children?: ReactNode }) {
  return (
    <section className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
      {title !== undefined ? (
        <header className="flex flex-col gap-1 border-b border-border px-6 py-4">
          <h2 className="text-section-title font-semibold text-foreground">{title}</h2>
          {description !== undefined ? <p className="text-sm text-muted-foreground">{description}</p> : null}
        </header>
      ) : null}
      <div className="px-6 py-2">{children}</div>
    </section>
  );
}

/** One setting: what it does on the start side, its switch on the end side. */
export function FormSettingRow({
  id,
  title,
  description,
  checked,
  disabled = false,
  onChange,
}: {
  id: string;
  title: ReactNode;
  description?: ReactNode;
  checked: boolean;
  disabled?: boolean;
  onChange: (checked: boolean) => void;
}) {
  return (
    <div className="flex items-start justify-between gap-6 border-b border-border py-4 last:border-b-0">
      <label htmlFor={id} className="flex min-w-0 flex-col gap-0.5">
        <span id={`${id}-title`} className="text-sm font-medium text-foreground">{title}</span>
        {description !== undefined ? <span className="text-sm text-muted-foreground">{description}</span> : null}
      </label>
      <Switch id={id} labelledBy={`${id}-title`} checked={checked} disabled={disabled} onChange={onChange} />
    </div>
  );
}
