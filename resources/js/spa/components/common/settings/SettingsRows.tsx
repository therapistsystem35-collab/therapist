import { useId, type ReactNode } from 'react';
import { Switch } from '@/components/common/Switch';

/**
 * The switch row of a settings card (Filament's `toggle-row`): a title and a muted line at the start, the switch at the end.
 * The switch is named by the title and described by the line.
 */
export function SettingsSwitchRow({ title, description, checked, disabled = false, onChange }: { title: ReactNode; description?: ReactNode; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
  const titleId = useId();

  return (
    <div className="flex items-center justify-between gap-4">
      <div className="grid min-w-0 gap-0.5">
        <p id={titleId} className="text-sm font-semibold text-foreground">{title}</p>
        {description !== undefined && description !== null ? <p className="text-label text-muted-foreground">{description}</p> : null}
      </div>
      <Switch labelledBy={titleId} checked={checked} disabled={disabled} onChange={onChange} />
    </div>
  );
}

/** One fact of a "How it works" card: a small uppercase primary label, then what it means. */
export function SettingsFact({ label, children }: { label: ReactNode; children: ReactNode }) {
  return (
    <li className="grid gap-0.5 text-sm text-foreground">
      <span className="text-[11px] font-semibold tracking-[0.05em] text-primary-ink uppercase">{label}</span>
      <span>{children}</span>
    </li>
  );
}

/** The facts of a "How it works" card, one under the other. */
export function SettingsFacts({ children }: { children: ReactNode }) {
  return <ul className="grid gap-3">{children}</ul>;
}
