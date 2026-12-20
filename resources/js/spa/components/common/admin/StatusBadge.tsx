import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Icon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { ADMIN_STATUS, isNoneValue, resolveStatus, type AdminStatusKey } from '@/lib/admin/statusTone';

/**
 * The admin status pill: a fixed colour, icon and label per status (ADMIN_STATUS). Pass a status key, or a
 * server value ("Pending activation", "csp.violation") that resolves to one. `label` replaces the text for
 * values with a count ("3 days left") while the colour and icon stay the status's. A value the map does not
 * know shows as a neutral pill with its own text, so nothing is dropped.
 */
export function StatusBadge({ status, label }: { status: AdminStatusKey | (string & {}); label?: ReactNode }) {
  const { t } = useT();
  const key = resolveStatus(status);

  if (key === null) {
    return <Badge tone="neutral">{label ?? status}</Badge>;
  }

  const entry = ADMIN_STATUS[key];

  return (
    <Badge tone={entry.tone}>
      <Icon icon={entry.icon} />
      {label ?? t(entry.labelKey)}
    </Badge>
  );
}

/** The absence of a value ("No subscription", "None"): muted text, not a pill. */
export function NoneText({ children }: { children?: ReactNode }) {
  const { t } = useT();

  return <span className="text-sm text-muted-foreground">{children ?? t('admin.ui.none')}</span>;
}

/** A status pill, or muted text when the value is an absence (`isNoneValue`). */
export function StatusOrNone({ status, label }: { status: string | null | undefined; label?: ReactNode }) {
  return isNoneValue(status) ? <NoneText>{label}</NoneText> : <StatusBadge status={status as string} label={label} />;
}
