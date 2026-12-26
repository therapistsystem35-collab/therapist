import { useId, type ReactNode } from 'react';
import { Switch } from '@/components/common/Switch';

/**
 * The switch row of a settings card (Filament's `toggle-row`): a title and a muted line at the start, the switch at the end.
 * The switch is named by the title and described by the line.
 */
export function SettingsSwitchRow({ title, description, checked, disabled = false, onChange }: { title: ReactNode; description?: ReactNode; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
  const titleId = useId();
  const descriptionId = useId();

  return (
    <div className="flex items-start justify-between gap-4">
      <div className="grid min-w-0 gap-1.5">
        <p id={titleId} className="text-sm leading-normal font-medium text-foreground">{title}</p>
        {description !== undefined && description !== null ? <p id={descriptionId} className="max-w-[60ch] text-xs leading-normal text-muted-foreground">{description}</p> : null}
      </div>
      <span className="mt-0.5 flex"><Switch variant="settings" labelledBy={titleId} describedBy={description == null ? undefined : descriptionId} checked={checked} disabled={disabled} onChange={onChange} /></span>
    </div>
  );
}

/** One fact of a "How it works" card: a small uppercase primary label, then what it means. */
export function SettingsFact({ label, children }: { label: ReactNode; children: ReactNode }) {
  return (
    <li className="grid gap-[0.1rem] text-sm leading-normal text-foreground">
      <span className="text-xs leading-normal font-bold tracking-[0.04em] text-primary uppercase dark:text-primary-ink">{label}</span>
      <span>{children}</span>
    </li>
  );
}

/** The facts of a "How it works" card, one under the other. */
export function SettingsFacts({ children }: { children: ReactNode }) {
  return <ul className="grid gap-[0.85rem]">{children}</ul>;
}
