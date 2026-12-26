import { createContext, useContext } from 'react';
import { t } from '@/lib/i18n/t';

/**
 * The one source of the therapist's read only state (plan and grace over). The Physio shell provides it
 * (ReadOnlyProvider); kit controls marked `writes`, write areas, drag and drop and shortcuts all read it
 * here. False everywhere else. No data imports: the kit button is in the public bundles too.
 */
export const ReadOnlyContext = createContext(false);

export function useReadOnly(): boolean {
  return useContext(ReadOnlyContext);
}

/** What a control that changes data passes on: disabled with the reason as its tooltip once read only. */
export function useWriteLock(writes: boolean, disabled = false, title?: string): { disabled: boolean; title?: string } {
  const locked = useReadOnly() && writes;

  return locked ? { disabled: true, title: t('physio.shell_physio_shell.read_only_reason') } : { disabled, ...(title === undefined ? {} : { title }) };
}
