import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type AnchorHTMLAttributes,
  type ButtonHTMLAttributes,
  type HTMLAttributes,
  type ReactNode,
} from 'react';
import { cn } from '../../lib/cn';

/**
 * Sidebar — React port of resources/views/components/laralcn/sidebar/* and the shared provider state
 * resources/views/filament/shared/laralcn/sidebar-provider-data.blade.php (Admin, Physio, Patient shells).
 *
 * Same markup and classes as the expanded Blade. State (Alpine x-data today):
 *   open        desktop expanded / collapsed — cookie `{cookieName}` (7 days, read server-side by Filament)
 *               + localStorage `{cookieName}_desktop_open` (wins on load)
 *   openMobile  mobile drawer (< 768px), locks body scroll with `laralcn-sidebar-mobile-open`
 *   Ctrl/⌘ + B  toggles (desktop: open, mobile: drawer)
 */

// —— Provider ————————————————————————————————————————————————————————

interface SidebarState {
  open: boolean;
  openMobile: boolean;
  isMobile: boolean;
  state: 'expanded' | 'collapsed';
  setOpenMobile: (value: boolean) => void;
  toggleSidebar: () => void;
}

const SidebarContext = createContext<SidebarState | null>(null);

export function useSidebar(): SidebarState {
  const ctx = useContext(SidebarContext);
  if (!ctx) {
    throw new Error('useSidebar() must be used inside <SidebarProvider>.');
  }
  return ctx;
}

const MOBILE_QUERY = '(max-width: 767px)';
const TABLET_QUERY = '(min-width: 768px) and (max-width: 1023px)';

function readCookie(name: string): string | null {
  const match = document.cookie.split(';').map((part) => part.trim()).find((part) => part.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

function initialOpen(cookieName: string, tabletCollapseDefault: boolean): boolean {
  // Server side (shell-open): cookie, default true. Then Alpine init(): localStorage wins.
  let open = readCookie(cookieName) !== 'false';
  try {
    const stored = window.localStorage.getItem(`${cookieName}_desktop_open`);
    if (stored === 'true' || stored === 'false') {
      open = stored === 'true';
    } else if (tabletCollapseDefault && window.matchMedia(TABLET_QUERY).matches) {
      open = false;
    }
  } catch {
    // private mode / blocked storage
  }
  return open;
}

export interface SidebarProviderProps {
  /** admin_sidebar_state | sidebar_state (Physio) | patient_sidebar_state */
  cookieName: string;
  tabletCollapseDefault?: boolean;
  children: ReactNode;
}

export function SidebarProvider({ cookieName, tabletCollapseDefault = false, children }: SidebarProviderProps) {
  const [open, setOpen] = useState(() => initialOpen(cookieName, tabletCollapseDefault));
  const [openMobile, setOpenMobile] = useState(false);
  const [isMobile, setIsMobile] = useState(() => window.matchMedia(MOBILE_QUERY).matches);
  const lockScrollY = useRef(0);
  const firstOpen = useRef(true);

  useEffect(() => {
    const mq = window.matchMedia(MOBILE_QUERY);
    const onChange = (event: MediaQueryListEvent) => {
      setIsMobile(event.matches);
      if (!event.matches) {
        setOpenMobile(false);
      }
    };
    mq.addEventListener('change', onChange);
    return () => mq.removeEventListener('change', onChange);
  }, []);

  // $watch('open'): only on change, like Alpine (the initial value is not written back).
  useEffect(() => {
    if (firstOpen.current) {
      firstOpen.current = false;
      return;
    }
    document.cookie = `${cookieName}=${open}; path=/; max-age=604800`;
    try {
      window.localStorage.setItem(`${cookieName}_desktop_open`, open ? 'true' : 'false');
    } catch {
      // private mode / blocked storage
    }
  }, [cookieName, open]);

  // $watch('openMobile'): lockBodyScroll / unlockBodyScroll.
  useEffect(() => {
    if (!openMobile) {
      return;
    }
    lockScrollY.current = window.scrollY || window.pageYOffset || 0;
    document.documentElement.classList.add('laralcn-sidebar-mobile-open');
    document.body.classList.add('laralcn-sidebar-mobile-open');
    document.body.style.top = `-${lockScrollY.current}px`;
    return () => {
      document.documentElement.classList.remove('laralcn-sidebar-mobile-open');
      document.body.classList.remove('laralcn-sidebar-mobile-open');
      document.body.style.top = '';
      window.scrollTo(0, lockScrollY.current || 0);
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

  const value = useMemo<SidebarState>(
    () => ({ open, openMobile, isMobile, state: open ? 'expanded' : 'collapsed', setOpenMobile, toggleSidebar }),
    [open, openMobile, isMobile, toggleSidebar],
  );

  return <SidebarContext.Provider value={value}>{children}</SidebarContext.Provider>;
}

// —— <x-laralcn.sidebar side="left" collapsible="icon"> ——————————————————————

export function Sidebar({ children }: { children: ReactNode }) {
  const { state, isMobile, openMobile, setOpenMobile } = useSidebar();
  const width = state === 'expanded' ? 'var(--sidebar-width)' : 'var(--sidebar-width-icon)';

  return (
    <>
      {/* Desktop sidebar */}
      <div
        className="group peer hidden text-sidebar-foreground md:block"
        data-state={state}
        data-collapsible={state === 'collapsed' ? 'icon' : ''}
        data-side="left"
        data-variant="sidebar"
      >
        {/* gap handler */}
        <div className="relative bg-transparent transition-[width] duration-200 ease-linear" style={{ width }} />
        {/* fixed panel */}
        <div
          className="laralcn-sidebar-panel fixed inset-y-0 z-10 hidden transition-[left,right,width,transform] duration-200 ease-linear md:flex left-0"
          style={{ width }}
        >
          <div
            data-sidebar="sidebar"
            className="laralcn-sidebar-panel__inner flex h-full min-h-0 w-full flex-col overflow-hidden bg-sidebar border-r border-sidebar-border"
          >
            {children}
          </div>
        </div>
      </div>

      {/* Mobile sidebar (off-canvas sheet) */}
      {isMobile && <MobileSheet open={openMobile} onClose={() => setOpenMobile(false)}>{children}</MobileSheet>}
    </>
  );
}

/** Alpine x-show + x-transition (enter/leave 300 ms) for the mobile drawer. */
function MobileSheet({ open, onClose, children }: { open: boolean; onClose: () => void; children: ReactNode }) {
  const [mounted, setMounted] = useState(open);
  const [shown, setShown] = useState(false);

  useEffect(() => {
    if (open) {
      setMounted(true);
      const frame = requestAnimationFrame(() => requestAnimationFrame(() => setShown(true)));
      return () => cancelAnimationFrame(frame);
    }
    setShown(false);
    const timer = window.setTimeout(() => setMounted(false), 300);
    return () => window.clearTimeout(timer);
  }, [open]);

  useEffect(() => {
    if (!open) {
      return;
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [open, onClose]);

  if (!mounted) {
    return null;
  }

  return (
    <div className="laralcn-sidebar-mobile">
      <div
        className={cn('laralcn-sidebar-mobile__overlay fixed inset-0 z-50 bg-black/50 transition-opacity duration-150', shown ? 'opacity-100' : 'opacity-0')}
        onClick={onClose}
      />
      <div
        className={cn(
          'laralcn-sidebar-mobile__panel fixed z-50 flex flex-col bg-sidebar text-sidebar-foreground left-0 transition ease-in-out duration-300',
          shown ? 'translate-x-0' : '-translate-x-full',
        )}
        role="dialog"
        aria-modal="true"
        data-sidebar="sidebar"
        data-mobile="true"
      >
        <div className="laralcn-sidebar-mobile__inner flex h-full min-h-0 w-full flex-col overflow-hidden">{children}</div>
      </div>
    </div>
  );
}

// —— Sub-components (sidebar/*.blade.php) —————————————————————————————————

type DivProps = HTMLAttributes<HTMLDivElement>;

export function SidebarHeader({ className, ...rest }: DivProps) {
  return <div data-sidebar="header" className={cn('flex shrink-0 flex-col gap-2 p-2', className)} {...rest} />;
}

export function SidebarContent({ className, ...rest }: DivProps) {
  return (
    <div
      data-sidebar="content"
      className={cn('flex min-h-0 flex-1 flex-col gap-2 overflow-auto group-data-[collapsible=icon]:overflow-hidden', className)}
      {...rest}
    />
  );
}

export function SidebarFooter({ className, ...rest }: DivProps) {
  return <div data-sidebar="footer" className={cn('flex shrink-0 flex-col gap-2 p-2', className)} {...rest} />;
}

export function SidebarGroup({ className, ...rest }: DivProps) {
  return <div data-sidebar="group" className={cn('relative flex w-full min-w-0 flex-col p-2', className)} {...rest} />;
}

export function SidebarGroupLabel({ className, ...rest }: DivProps) {
  return (
    <div
      data-sidebar="group-label"
      className={cn(
        'flex h-8 shrink-0 items-center rounded-md px-2 text-xs font-medium text-sidebar-foreground/70 outline-none ring-sidebar-ring transition-[margin,opacity] duration-200 ease-linear focus-visible:ring-2 [&>svg]:size-4 [&>svg]:shrink-0 group-data-[collapsible=icon]:-mt-8 group-data-[collapsible=icon]:opacity-0',
        className,
      )}
      {...rest}
    />
  );
}

export function SidebarMenu({ className, ...rest }: HTMLAttributes<HTMLUListElement>) {
  return <ul data-sidebar="menu" className={cn('flex w-full min-w-0 flex-col gap-1', className)} {...rest} />;
}

export function SidebarMenuItem({ className, ...rest }: HTMLAttributes<HTMLLIElement>) {
  return <li data-sidebar="menu-item" className={cn('group/menu-item relative', className)} {...rest} />;
}

const MENU_BUTTON_BASE =
  'peer/menu-button flex w-full items-center gap-2 overflow-hidden rounded-md p-2 text-left text-sm outline-none ring-sidebar-ring transition-[width,height,padding] hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 active:bg-sidebar-accent active:text-sidebar-accent-foreground disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 data-[active=true]:bg-sidebar-accent data-[active=true]:font-medium data-[active=true]:text-sidebar-accent-foreground group-data-[collapsible=icon]:size-8! group-data-[collapsible=icon]:p-2 [&>span:last-child]:truncate [&>svg]:size-4 [&>svg]:shrink-0';

const MENU_BUTTON_SIZES = {
  sm: 'h-7 text-xs',
  lg: 'h-12 text-sm group-data-[collapsible=icon]:p-0!',
  default: 'h-8 text-sm',
} as const;

export type MenuButtonSize = keyof typeof MENU_BUTTON_SIZES;

function menuButtonClass(size: MenuButtonSize, className?: string): string {
  return cn(MENU_BUTTON_BASE, '', MENU_BUTTON_SIZES[size], className);
}

/** The tooltip is a CSS-only sibling of the button (shown when collapsed to icons + hovered). */
function MenuTooltip({ children }: { children: ReactNode }) {
  return (
    <span
      role="tooltip"
      className="pointer-events-none absolute left-full top-1/2 z-50 ml-2 hidden w-fit -translate-y-1/2 whitespace-nowrap rounded-md bg-primary px-3 py-1.5 text-xs text-primary-foreground group-data-[collapsible=icon]:peer-hover/menu-button:block"
    >
      {children}
    </span>
  );
}

export interface SidebarMenuLinkProps extends AnchorHTMLAttributes<HTMLAnchorElement> {
  size?: MenuButtonSize;
  isActive?: boolean;
  tooltip?: ReactNode;
  /** Renders the anchor (lets callers swap in a router <Link>); receives the final props. */
  renderLink?: (props: AnchorHTMLAttributes<HTMLAnchorElement> & Record<string, unknown>) => ReactNode;
}

/** menu-button with href (<a>). */
export function SidebarMenuLink({ size = 'default', isActive = false, tooltip, className, renderLink, ...rest }: SidebarMenuLinkProps) {
  const props = {
    'data-sidebar': 'menu-button',
    'data-size': size,
    'data-active': isActive ? 'true' : 'false',
    className: menuButtonClass(size, className),
    ...rest,
  };

  return (
    <>
      {renderLink ? renderLink(props) : <a {...props} />}
      {tooltip ? <MenuTooltip>{tooltip}</MenuTooltip> : null}
    </>
  );
}

export interface SidebarMenuButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  size?: MenuButtonSize;
  isActive?: boolean;
  tooltip?: ReactNode;
}

/** menu-button without href (<button type=button>). */
export function SidebarMenuButton({ size = 'default', isActive = false, tooltip, className, ...rest }: SidebarMenuButtonProps) {
  return (
    <>
      <button
        data-sidebar="menu-button"
        data-size={size}
        data-active={isActive ? 'true' : 'false'}
        type="button"
        className={menuButtonClass(size, className)}
        {...rest}
      />
      {tooltip ? <MenuTooltip>{tooltip}</MenuTooltip> : null}
    </>
  );
}

export function SidebarMenuBadge({ color, className, style, ...rest }: DivProps & { color?: 'danger' }) {
  const colorClasses =
    color === 'danger'
      ? 'text-white peer-hover/menu-button:text-white peer-data-[active=true]/menu-button:text-white'
      : 'text-sidebar-foreground peer-hover/menu-button:text-sidebar-accent-foreground peer-data-[active=true]/menu-button:text-sidebar-accent-foreground';

  return (
    <div
      data-sidebar="menu-badge"
      className={cn(
        'pointer-events-none absolute right-1 flex h-5 min-w-5 select-none items-center justify-center rounded-md px-1 text-xs font-medium tabular-nums peer-data-[size=sm]/menu-button:top-1 peer-data-[size=default]/menu-button:top-1.5 peer-data-[size=lg]/menu-button:top-2.5 group-data-[collapsible=icon]:hidden',
        colorClasses,
        className,
      )}
      style={color === 'danger' ? { background: 'var(--admin-danger, var(--physio-danger, #dc2626))', color: '#ffffff', ...style } : style}
      {...rest}
    />
  );
}

export function SidebarRail({ className }: { className?: string }) {
  const { toggleSidebar } = useSidebar();
  return (
    <button
      type="button"
      aria-label="Toggle Sidebar"
      tabIndex={-1}
      title="Toggle Sidebar"
      onClick={toggleSidebar}
      className={cn(
        'absolute inset-y-0 z-20 hidden w-4 -translate-x-1/2 cursor-w-resize transition-all ease-linear after:absolute after:inset-y-0 after:left-1/2 after:w-[2px] hover:after:bg-sidebar-border group-data-[side=left]:-right-4 group-data-[side=right]:left-0 sm:flex',
        className,
      )}
    />
  );
}

export function SidebarTrigger({ className }: { className?: string }) {
  const { toggleSidebar } = useSidebar();
  return (
    <button
      type="button"
      aria-label="Toggle Sidebar"
      onClick={toggleSidebar}
      className={cn(
        'inline-flex size-7 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium outline-none transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-ring/50 focus-visible:ring-[3px] disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0',
        className,
      )}
    >
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect width="18" height="18" x="3" y="3" rx="2" />
        <path d="M9 3v18" />
      </svg>
      <span className="sr-only">Toggle Sidebar</span>
    </button>
  );
}
