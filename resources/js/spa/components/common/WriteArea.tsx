import type { ReactNode } from 'react';
import { t } from '@/lib/i18n/t';
import { useReadOnly } from './readOnly';
import { Text } from './Text';

/** The short reason, shown next to a form that cannot be saved. Nothing while the plan runs. */
export function ReadOnlyReason() {
  return useReadOnly() ? <Text as="p" size="label" tone="muted">{t('physio.shell_physio_shell.read_only_reason')}</Text> : null;
}

/**
 * A form or editor region: every field and button inside is disabled by the browser once read only.
 * `contents` keeps the layout as it was. Never wrap search, filters, tabs or anything that only views.
 */
export function WriteArea({ children, reason = true }: { children: ReactNode; reason?: boolean }) {
  const readOnly = useReadOnly();

  return (
    <>
      {reason ? <ReadOnlyReason /> : null}
      <fieldset disabled={readOnly} className="contents">{children}</fieldset>
    </>
  );
}
