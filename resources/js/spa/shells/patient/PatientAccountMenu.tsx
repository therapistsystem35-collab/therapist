import { useEffect, useRef, useState } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import type { ShellData } from '../../lib/shell/types';
import { LogoutForm } from '../shared/LogoutForm';
import { ShellLink } from '../shared/ShellLink';
import { PatientAvatar } from './PatientAvatar';
import { accountMenuItemClass, accountMenuLinkClass, accountMenuPanelClass, accountMenuTriggerClass } from './classes';

/** The avatar button and its two-row menu (production x-laralcn.dropdown-menu): Profile & appearance, Sign out. */
export function PatientAccountMenu({ shell }: { shell: ShellData }) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const root = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) {
      return undefined;
    }
    const onPointer = (event: PointerEvent) => {
      if (root.current && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        trigger.current?.focus();
      }
    };
    document.addEventListener('pointerdown', onPointer);
    window.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('pointerdown', onPointer);
      window.removeEventListener('keydown', onKey);
    };
  }, [open]);

  return (
    <div className="relative z-30 flex shrink-0 items-center" ref={root}>
      <button
        ref={trigger}
        type="button"
        className={accountMenuTriggerClass}
        aria-label={t('patient.shell.account_menu')}
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        <PatientAvatar src={shell.user.avatar_url} name={shell.user.name} alt={shell.user.name} />
      </button>
      {open ? (
        <div className={accountMenuPanelClass} role="menu">
          {shell.urls.settings ? (
            <ShellLink href={shell.urls.settings} className={accountMenuLinkClass} role="menuitem" onClick={() => setOpen(false)}>
              {t('patient.shell.profile_appearance')}
            </ShellLink>
          ) : null}
          <LogoutForm action={shell.urls.logout}>
            <button type="submit" className={accountMenuItemClass} role="menuitem">
              {t('patient.shell.sign_out')}
            </button>
          </LogoutForm>
        </div>
      ) : null}
    </div>
  );
}
