import { createContext, useContext, useMemo, useState, type MouseEvent, type ReactNode } from 'react';
import { useNavigate } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { t } from '@/lib/i18n/t';
import type { ShellPlanLock } from '../../lib/shell/types';

type PlanLockContextValue = {
  open: (lock: ShellPlanLock) => void;
};

const PlanLockContext = createContext<PlanLockContextValue | null>(null);

/**
 * One upsell dialog for plan-locked Physio nav items (sidebar and mobile More). Mounted once in
 * the Physio shell; locked nav clicks call `usePlanLock().open(lock)` instead of navigating.
 * Ctrl/middle click and no-JS still follow the link to the page's own lock screen.
 */
export function PlanLockProvider({ children }: { children: ReactNode }) {
  const navigate = useNavigate();
  const [lock, setLock] = useState<ShellPlanLock | null>(null);

  const value = useMemo<PlanLockContextValue>(() => ({
    open: (next) => setLock(next),
  }), []);

  return (
    <PlanLockContext.Provider value={value}>
      {children}
      <ConfirmModal
        open={lock !== null}
        onClose={() => setLock(null)}
        title={lock?.title ?? ''}
        subtitle={lock?.chip}
        body={lock?.body}
        confirmLabel={t('physio.reminders_page.upgrade')}
        cancelLabel={t('kit.not_now')}
        onConfirm={() => {
          const url = lock?.upgrade_url;
          setLock(null);
          if (url) navigate(url);
        }}
      />
    </PlanLockContext.Provider>
  );
}

export function usePlanLock(): PlanLockContextValue {
  const value = useContext(PlanLockContext);
  if (value === null) {
    return { open: () => undefined };
  }
  return value;
}

/** Plain left-click opens the upsell; modified clicks still navigate to the page lock screen. */
export function interceptPlanLockClick(
  lock: ShellPlanLock | null | undefined,
  open: (lock: ShellPlanLock) => void,
): ((event: MouseEvent) => void) | undefined {
  if (!lock) {
    return undefined;
  }

  return (event: MouseEvent) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button === 1) {
      return;
    }
    event.preventDefault();
    open(lock);
  };
}
