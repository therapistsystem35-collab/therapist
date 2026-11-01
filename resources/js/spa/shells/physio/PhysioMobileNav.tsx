import { Button } from '../../components/ui/Button';
import { useEffect, useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { filamentPath, isActivePath, pathMatches } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { LogoutForm } from '../shared/LogoutForm';
import { RawSvg } from '../shared/RawSvg';
import { ShellLink } from '../shared/ShellLink';

/**
 * filament/physio/laralcn/mobile-nav.blade.php: bottom bar (Home, Patients, Appointments, More) and the
 * native <dialog> "More" sheet with every other visible nav item + Sign out.
 */
const PRIMARY: Record<string, { label: string; icon: string }> = {
  '/physio-dashboard': { label: 'Home', icon: 'home' },
  '/physio-dashboard/patients': { label: 'Patients', icon: 'users' },
  '/physio-dashboard/appointments': { label: 'Appointments', icon: 'calendar-days' },
};

/** Heroicons (outline) for the primary labels, rendered as <x-filament::icon> markup. */
const ICON_PATHS: Record<string, string> = {
  home: 'm2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
  users:
    'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
  'calendar-days':
    'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z',
  'ellipsis-horizontal':
    'M6.75 12a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0ZM12.75 12a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0ZM18.75 12a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z',
  'x-mark': 'M6 18 18 6M6 6l12 12',
  'arrow-right-start-on-rectangle':
    'M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9',
};

function FilamentIcon({ name, className }: { name: string; className?: string }) {
  return (
    <svg className={`fi-icon fi-size-md ${className ?? ''}`.trim()} xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
      <path strokeLinecap="round" strokeLinejoin="round" d={ICON_PATHS[name]} />
    </svg>
  );
}

export function PhysioMobileNav({ shell }: { shell: ShellData }) {
  const currentPath = filamentPath(useLocation().pathname);
  const dialogRef = useRef<HTMLDialogElement>(null);
  const [moreOpen, setMoreOpen] = useState(false);

  const items = shell.navigation.flatMap((group) => group.items).filter((item): item is ShellNavItem & { url: string } => !item.ghost && item.url !== null);
  const isActive = (item: ShellNavItem & { url: string }) =>
    isActivePath(item.active_paths, currentPath) || (item.url !== shell.urls.dashboard && pathMatches(`${item.url}/*`, currentPath));

  const primary = Object.keys(PRIMARY)
    .map((url) => items.find((item) => item.url === url))
    .filter((item): item is ShellNavItem & { url: string } => item !== undefined);
  const more = items.filter((item) => PRIMARY[item.url] === undefined);
  const moreActive = more.some(isActive);

  const closeMore = () => dialogRef.current?.close();

  useEffect(() => {
    const onResize = () => {
      if (window.innerWidth >= 768) closeMore();
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  // Close on navigation (x-on:livewire:navigating).
  useEffect(() => {
    closeMore();
  }, [currentPath]);

  return (
    <div className="physio-mobile-navigation">
      <nav className="physio-mobile-nav" aria-label="Mobile navigation">
        {primary.map((item) => (
          <ShellLink key={item.url} href={item.url} className="physio-mobile-nav__item" aria-current={isActive(item) ? 'page' : undefined}>
            <FilamentIcon name={PRIMARY[item.url]!.icon} className="physio-mobile-nav__icon" />
            <span>{PRIMARY[item.url]!.label}</span>
          </ShellLink>
        ))}
        <Button variant={moreActive ? 'primary' : 'secondary'}
          type="button"
          aria-pressed={moreActive}
          aria-haspopup="dialog"
          aria-controls="physio-mobile-more"
          aria-expanded={moreOpen}
          onClick={() => {
            dialogRef.current?.showModal();
            setMoreOpen(true);
          }}
        >
          <FilamentIcon name="ellipsis-horizontal" className="physio-mobile-nav__icon" />
          <span>More</span>
        </Button>
      </nav>

      <dialog
        id="physio-mobile-more"
        ref={dialogRef}
        className="physio-mobile-more"
        aria-labelledby="physio-mobile-more-title"
        onClose={() => setMoreOpen(false)}
        onClick={(event) => {
          const el = event.currentTarget;
          if (event.target !== el) return;
          const r = el.getBoundingClientRect();
          if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) el.close();
        }}
      >
        <header className="physio-mobile-more__header">
          <h2 id="physio-mobile-more-title">More</h2>
          <Button variant="secondary" type="button" aria-label="Close More menu" autoFocus onClick={closeMore}>
            <FilamentIcon name="x-mark" className="physio-mobile-nav__icon" />
          </Button>
        </header>
        <nav className="physio-mobile-more__links" aria-label="More destinations">
          {more.map((item) => (
            <ShellLink
              key={item.url}
              href={item.url}
              className="physio-mobile-more__link"
              aria-current={isActive(item) ? 'page' : undefined}
              target={item.new_tab ? '_blank' : undefined}
              rel={item.new_tab ? 'noopener noreferrer' : undefined}
            >
              {item.icon_svg ? <RawSvg svg={item.icon_svg} className="physio-mobile-nav__icon" /> : <FilamentIcon name="ellipsis-horizontal" className="physio-mobile-nav__icon" />}
              <span>{item.label}</span>
            </ShellLink>
          ))}
        </nav>
        <LogoutForm action={shell.urls.logout} className="physio-mobile-more__footer">
          <Button variant="secondary" type="submit">
            <FilamentIcon name="arrow-right-start-on-rectangle" className="physio-mobile-nav__icon" />
            <span>Sign out</span>
          </Button>
        </LogoutForm>
      </dialog>
    </div>
  );
}
