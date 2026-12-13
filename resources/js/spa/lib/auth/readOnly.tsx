import { createContext, useContext, type ReactNode } from 'react';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { useMe } from './useMe';

/**
 * The one source of the therapist's read only state (plan and grace over). The Physio shell provides it from
 * /api/me; kit controls marked `writes`, write areas, drag and drop and shortcuts all read it here. False
 * everywhere else, so public pages and the other panels need nothing.
 */
export const ReadOnlyContext = createContext(false);

export function ReadOnlyProvider({ children }: { children: ReactNode }) {
  const { data } = useMe();

  return <ReadOnlyContext.Provider value={data?.subscription?.locked_out === true}>{children}</ReadOnlyContext.Provider>;
}

export function useReadOnly(): boolean {
  return useContext(ReadOnlyContext);
}

/** What a control that changes data passes on: disabled with the reason as its tooltip once read only. */
export function useWriteLock(writes: boolean, disabled = false, title?: string): { disabled: boolean; title?: string } {
  const locked = useReadOnly() && writes;

  return locked ? { disabled: true, title: t('physio.shell_physio_shell.read_only_reason') } : { disabled, ...(title === undefined ? {} : { title }) };
}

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
