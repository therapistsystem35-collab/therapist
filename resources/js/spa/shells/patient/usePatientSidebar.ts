import { useCallback, useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { documentSheetOpenClass } from './classes';

const sheetOpenClasses = documentSheetOpenClass.split(' ');

/** Production sidebar-provider-data.blade.php: cookie `patient_sidebar_state` (7 days) and localStorage `…_desktop_open`, which wins. */
const COOKIE = 'patient_sidebar_state';
const STORAGE = `${COOKIE}_desktop_open`;
const PHONE = '(max-width: 767px)';

function initialOpen(): boolean {
  const cookie = document.cookie
    .split(';')
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${COOKIE}=`));
  let open = cookie === undefined ? true : decodeURIComponent(cookie.slice(COOKIE.length + 1)) !== 'false';
  try {
    const stored = window.localStorage.getItem(STORAGE);
    if (stored === 'true' || stored === 'false') {
      open = stored === 'true';
    }
  } catch {
    // blocked storage
  }
  return open;
}

function persist(open: boolean): void {
  document.cookie = `${COOKIE}=${open}; path=/; max-age=604800`;
  try {
    window.localStorage.setItem(STORAGE, open ? 'true' : 'false');
  } catch {
    // blocked storage
  }
}

export type PatientSidebar = {
  /** Desktop: expanded (true) or on the 3rem icon rail. */
  open: boolean;
  /** Phone: the off-canvas sheet. */
  openMobile: boolean;
  isMobile: boolean;
  toggle: () => void;
  closeMobile: () => void;
};

export function usePatientSidebar(): PatientSidebar {
  const [open, setOpen] = useState(initialOpen);
  const [openMobile, setOpenMobile] = useState(false);
  const [isMobile, setIsMobile] = useState(() => window.matchMedia(PHONE).matches);
  const { pathname } = useLocation();

  useEffect(() => {
    const media = window.matchMedia(PHONE);
    const onChange = (event: MediaQueryListEvent) => {
      setIsMobile(event.matches);
      if (!event.matches) {
        setOpenMobile(false);
      }
    };
    media.addEventListener('change', onChange);
    return () => media.removeEventListener('change', onChange);
  }, []);

  const toggle = useCallback(() => {
    if (isMobile) {
      setOpenMobile((value) => !value);
      return;
    }
    setOpen((value) => {
      persist(!value);
      return !value;
    });
  }, [isMobile]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'b' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        toggle();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [toggle]);

  // Navigating closes the mobile sidebar.
  const [openedOn, setOpenedOn] = useState(pathname);
  if (pathname !== openedOn) {
    setOpenedOn(pathname);
    setOpenMobile(false);
  }

  useEffect(() => {
    if (!openMobile) {
      return undefined;
    }
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpenMobile(false);
      }
    };
    document.documentElement.classList.add(...sheetOpenClasses);
    document.body.classList.add(...sheetOpenClasses);
    window.addEventListener('keydown', onKey);
    return () => {
      document.documentElement.classList.remove(...sheetOpenClasses);
      document.body.classList.remove(...sheetOpenClasses);
      window.removeEventListener('keydown', onKey);
    };
  }, [openMobile]);

  return { open, openMobile, isMobile, toggle, closeMobile: () => setOpenMobile(false) };
}
