import { useCompactAdmin } from '@/lib/kit/adminKit';
import { useCallback, useEffect, useState, type ComponentProps, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';
import { cn } from '@/lib/cn';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
  Sidebar as SidebarRoot,
  SidebarContent as SidebarContentPrimitive,
  SidebarFooter as SidebarFooterPrimitive,
  SidebarGroup as SidebarGroupPrimitive,
  SidebarGroupLabel as SidebarGroupLabelPrimitive,
  SidebarHeader as SidebarHeaderPrimitive,
  SidebarInset as SidebarInsetPrimitive,
  SidebarMenu as SidebarMenuPrimitive,
  SidebarMenuBadge as SidebarMenuBadgePrimitive,
  SidebarMenuButton as SidebarMenuButtonPrimitive,
  SidebarMenuItem as SidebarMenuItemPrimitive,
  SidebarProvider as SidebarProviderPrimitive,
  SidebarTrigger as SidebarTriggerPrimitive,
  useSidebar,
} from '@/components/ui/sidebar';
import { ChevronRightIcon } from '../icons';
import { useCollapsiblePersist } from '../useCollapsiblePersist';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { useMediaQuery } from '@/lib/hooks/useMediaQuery';
import { ADMIN_COLORED_NAV_ROW, ADMIN_CONTENT, ADMIN_TRIGGER, INSET_FRAME, NAV_ROW, PHYSIO_CONTENT } from './sidebarLooks';

export { useSidebar };

/** True only for the desktop icon rail. The mobile sheet always shows the full panel. */
export function useSidebarCollapsed(): boolean {
  const { state, isMobile } = useSidebar();
  return state === 'collapsed' && !isMobile;
}

/*
 * Panel shell sidebar on shadcn `sidebar`.
 * Open/closed persists per panel: cookie `{cookieName}` (7 days) and localStorage
 * `{cookieName}_desktop_open`, which wins on load. ui/sidebar writes no cookie of its own.
 */

function readCookie(name: string): string | null {
  const match = document.cookie
    .split(';')
    .map((part) => part.trim())
    .find((part) => part.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

const TABLET_QUERY = '(min-width: 768px) and (max-width: 1023px)';

/** The stored choice wins (localStorage over cookie). With none, `tabletCollapsed` starts the rail closed on a tablet. */
function initialOpen(cookieName: string, tabletCollapsed: boolean): boolean {
  const cookie = readCookie(cookieName);
  let open = cookie !== 'false';
  let stored: string | null = null;
  try {
    stored = window.localStorage.getItem(`${cookieName}_desktop_open`);
    if (stored === 'true' || stored === 'false') {
      open = stored === 'true';
    }
  } catch {
    // private mode / blocked storage
  }
  const hasChoice = cookie !== null || stored === 'true' || stored === 'false';
  if (!hasChoice && tabletCollapsed && window.matchMedia(TABLET_QUERY).matches) {
    return false;
  }
  return open;
}

function persistOpen(cookieName: string, open: boolean): void {
  document.cookie = `${cookieName}=${open}; path=/; max-age=604800`;
  try {
    window.localStorage.setItem(`${cookieName}_desktop_open`, open ? 'true' : 'false');
  } catch {
    // private mode / blocked storage
  }
}

/** The mobile sheet closes when the route changes. */
function CloseMobileOnNavigate() {
  const { pathname } = useLocation();
  const { setOpenMobile } = useSidebar();

  useEffect(() => {
    setOpenMobile(false);
  }, [pathname, setOpenMobile]);

  return null;
}

export type SidebarVariant = 'sidebar' | 'inset';

/** The portal whose rail this is. Admin and Physio share the shell; a few looks belong to one of them. */
export type SidebarPanel = 'admin' | 'physio';

/** Shell root. `[data-shell]` and its `data-theme` are what the theme bootstraps look up. */
export function SidebarProvider({
  cookieName,
  theme,
  variant = 'sidebar',
  tabletCollapsed = false,
  tabletRail = false,
  children,
}: {
  cookieName: string;
  theme?: string;
  /** `inset` paints the frame with the sidebar surface so the page card can float inside it. */
  variant?: SidebarVariant;
  /** With nothing stored, start the rail collapsed at 768-1023px. A stored choice always wins. */
  tabletCollapsed?: boolean;
  /**
   * At 768-1023px the sidebar is always the icon rail, whatever was stored (Admin). A toggle there opens it for the
   * moment and is not saved, so the desktop choice is back from 1024px. Default off (unchanged).
   */
  tabletRail?: boolean;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(() => initialOpen(cookieName, tabletCollapsed));
  const compact = useCompactAdmin();
  const onTablet = useMediaQuery(TABLET_QUERY) && tabletRail;
  const [tabletOpen, setTabletOpen] = useState(false);
  const onOpenChange = useCallback(
    (value: boolean) => {
      setOpen(value);
      persistOpen(cookieName, value);
    },
    [cookieName],
  );

  return (
    <SidebarProviderPrimitive
      open={onTablet ? tabletOpen : open}
      onOpenChange={onTablet ? setTabletOpen : onOpenChange}
      data-shell=""
      data-theme={theme}
      data-shell-variant={variant}
      className={
        variant === 'inset'
          ? INSET_FRAME
          : compact ? 'h-svh min-h-0 overflow-hidden bg-background text-foreground [--shell-sidebar-w:14.5rem]' : 'h-svh min-h-0 overflow-hidden bg-background text-foreground'
      }
    >
      <CloseMobileOnNavigate />
      {children}
    </SidebarProviderPrimitive>
  );
}

/** Left rail: --shell-sidebar-w open, --shell-sidebar-w-icon when collapsed, a --shell-sidebar-w-mobile sheet below 768px. */
export function Sidebar({ variant = 'sidebar', children }: { variant?: SidebarVariant; children?: ReactNode }) {
  const { dir } = useLocale();
  return (
    <SidebarRoot side={dir === 'rtl' ? 'right' : 'left'} collapsible="icon" variant={variant} data-shell-sidebar="" className="border-sidebar-border">
      {children}
    </SidebarRoot>
  );
}

export function SidebarHeader({ children }: { children?: ReactNode }) {
  return <SidebarHeaderPrimitive className="gap-0 p-0">{children}</SidebarHeaderPrimitive>;
}

export function SidebarContent({ panel, children }: { panel?: SidebarPanel; children?: ReactNode }) {
  return (
    <SidebarContentPrimitive className={cn('gap-(--shell-group-gap) overscroll-contain pt-(--shell-content-pad-top) pb-1', panel === 'admin' && ADMIN_CONTENT, panel === 'physio' && PHYSIO_CONTENT)}>
      {children}
    </SidebarContentPrimitive>
  );
}

/** Admin: the footer keeps its height; the nav above it scrolls instead. */
export function SidebarFooter({ panel, children }: { panel?: SidebarPanel; children?: ReactNode }) {
  return <SidebarFooterPrimitive className={cn('gap-0 p-0', panel === 'admin' && 'shrink-0')}>{children}</SidebarFooterPrimitive>;
}

/** The page column next to the rail. With `variant="inset"` it becomes the floating rounded card. */
export function SidebarInset({ patientFlow = false, children }: { patientFlow?: boolean; children?: ReactNode }) {
  return (
    <SidebarInsetPrimitive
      data-shell-main=""
      {...(patientFlow ? { 'data-physio-patient-flow': '' } : {})}
      className="min-h-0 min-w-0 overflow-hidden bg-background"
    >
      {children}
    </SidebarInsetPrimitive>
  );
}

export function SidebarGroup({ children }: { children?: ReactNode }) {
  return <SidebarGroupPrimitive className="py-(--shell-group-pad-y)">{children}</SidebarGroupPrimitive>;
}

export function SidebarGroupLabel({ children }: { children?: ReactNode }) {
  return <SidebarGroupLabelPrimitive>{children}</SidebarGroupLabelPrimitive>;
}

/**
 * A group whose items fold away. `persistKey` remembers it; `forceOpen` (the current page is inside) wins.
 * On the collapsed rail render a plain SidebarGroup instead, so every item stays visible.
 */
export function SidebarCollapsibleGroup({
  label,
  persistKey,
  defaultOpen = false,
  forceOpen = false,
  children,
}: {
  label: string;
  persistKey?: string | null;
  defaultOpen?: boolean;
  forceOpen?: boolean;
  children?: ReactNode;
}) {
  const [open, setOpen] = useCollapsiblePersist({ defaultOpen, persistKey, forceOpen });

  return (
    <Collapsible open={open} onOpenChange={setOpen} className="group/collapsible">
      <SidebarGroupPrimitive className="py-(--shell-group-pad-y)">
        <SidebarGroupLabelPrimitive asChild>
          <CollapsibleTrigger className="w-full text-start hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <span className="truncate">{label}</span>
            <ChevronRightIcon aria-hidden="true" className="ms-auto transition-transform duration-200 ease-out rtl:-scale-x-100 group-data-[state=open]/collapsible:rotate-90 rtl:group-data-[state=open]/collapsible:-rotate-90!" />
          </CollapsibleTrigger>
        </SidebarGroupLabelPrimitive>
        <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
          {children}
        </CollapsibleContent>
      </SidebarGroupPrimitive>
    </Collapsible>
  );
}

export function SidebarMenu({ children }: { children?: ReactNode }) {
  return <SidebarMenuPrimitive className="gap-(--shell-nav-row-gap)">{children}</SidebarMenuPrimitive>;
}

export function SidebarMenuItem({ children }: { children?: ReactNode }) {
  return <SidebarMenuItemPrimitive>{children}</SidebarMenuItemPrimitive>;
}

type SidebarMenuButtonProps = Omit<ComponentProps<typeof SidebarMenuButtonPrimitive>, 'className' | 'style' | 'variant' | 'size' | 'tooltip'> & {
  tooltip?: string;
  panel?: SidebarPanel;
};

/** Red count pill at the end of a nav row (Physio notifications). Render it as a sibling of the row's link, inside the SidebarMenuItem. */
export function SidebarMenuBadge({ children }: { children?: ReactNode }) {
  return <SidebarMenuBadgePrimitive className="bg-physio-danger text-white">{children}</SidebarMenuBadgePrimitive>;
}

/**
 * Nav row. `asChild` wraps a link. `tooltip` shows on the collapsed rail only.
 * Active is the sidebar-primary pill; hover is the lighter sidebar-accent.
 */
export function SidebarMenuButton({ panel, ...props }: SidebarMenuButtonProps) {
  return <SidebarMenuButtonPrimitive {...props} className={cn(NAV_ROW, panel === 'admin' && ADMIN_COLORED_NAV_ROW)} />;
}

/**
 * Opens the sheet on phones, collapses the rail on desktop. Ctrl/Cmd+B does the same.
 * `inSidebar` is the copy that sits on the rail itself: it takes the sidebar's colors, not the page's.
 */
export function SidebarTrigger({ inSidebar = false, panel }: { inSidebar?: boolean; panel?: SidebarPanel }) {
  const { t } = useT();
  return (
    <SidebarTriggerPrimitive
      aria-label={t('kit.toggle_sidebar')}
      className={cn(inSidebar && 'size-(--shell-toggle-size) shrink-0 text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground', panel === 'admin' && ADMIN_TRIGGER) || undefined}
    />
  );
}
