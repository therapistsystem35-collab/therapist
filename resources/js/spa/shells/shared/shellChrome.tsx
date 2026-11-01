import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

/**
 * Desktop open/closed state for the shell sidebar.
 * Cookie `{cookieName}` (7 days) and localStorage `{cookieName}_desktop_open` (wins on load),
 * same keys the panels already persist. Ctrl/Cmd+B toggles. Below 768px the toggle opens a drawer.
 */

type ShellChromeState = {
  open: boolean;
  openMobile: boolean;
  isMobile: boolean;
  collapsed: boolean;
  setOpenMobile: (value: boolean) => void;
  toggleSidebar: () => void;
};

const ShellChromeContext = createContext<ShellChromeState | null>(null);

export function useShellChrome(): ShellChromeState {
  const value = useContext(ShellChromeContext);
  if (!value) {
    throw new Error('useShellChrome() must be used inside <ShellChrome>.');
  }
  return value;
}

const MOBILE_QUERY = '(max-width: 767px)';

function readCookie(name: string): string | null {
  const match = document.cookie
    .split(';')
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

function initialOpen(cookieName: string): boolean {
  let open = readCookie(cookieName) !== 'false';
  try {
    const stored = window.localStorage.getItem(`${cookieName}_desktop_open`);
    if (stored === 'true' || stored === 'false') {
      open = stored === 'true';
    }
  } catch {
    // private mode / blocked storage
  }
  return open;
}

export function ShellChrome({ cookieName, children }: { cookieName: string; children: ReactNode }) {
  const [open, setOpen] = useState(() => initialOpen(cookieName));
  const [openMobile, setOpenMobile] = useState(false);
  const [isMobile, setIsMobile] = useState(() => window.matchMedia(MOBILE_QUERY).matches);
  const [persist, setPersist] = useState(false);

  useEffect(() => {
    const media = window.matchMedia(MOBILE_QUERY);
    const onChange = (event: MediaQueryListEvent) => {
      setIsMobile(event.matches);
      if (!event.matches) {
        setOpenMobile(false);
      }
    };
    media.addEventListener('change', onChange);
    return () => media.removeEventListener('change', onChange);
  }, []);

  useEffect(() => {
    if (!persist) {
      setPersist(true);
      return;
    }
    document.cookie = `${cookieName}=${open}; path=/; max-age=604800`;
    try {
      window.localStorage.setItem(`${cookieName}_desktop_open`, open ? 'true' : 'false');
    } catch {
      // private mode / blocked storage
    }
  }, [cookieName, open, persist]);

  useEffect(() => {
    if (!openMobile) {
      return;
    }
    const previous = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = previous;
    };
  }, [openMobile]);

  const toggleSidebar = useCallback(() => {
    if (window.matchMedia(MOBILE_QUERY).matches) {
      setOpenMobile((value) => !value);
    } else {
      setOpen((value) => !value);
    }
  }, []);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'b' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        toggleSidebar();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [toggleSidebar]);

  const value = useMemo<ShellChromeState>(
    () => ({
      open,
      openMobile,
      isMobile,
      collapsed: !open && !isMobile,
      setOpenMobile,
      toggleSidebar,
    }),
    [open, openMobile, isMobile, toggleSidebar],
  );

  return <ShellChromeContext.Provider value={value}>{children}</ShellChromeContext.Provider>;
}
