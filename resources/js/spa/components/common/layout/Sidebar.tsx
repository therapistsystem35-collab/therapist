import { useCallback, useEffect, useState, type ComponentProps, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';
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
  SidebarMenuButton as SidebarMenuButtonPrimitive,
  SidebarMenuItem as SidebarMenuItemPrimitive,
  SidebarProvider as SidebarProviderPrimitive,
  SidebarTrigger as SidebarTriggerPrimitive,
  useSidebar,
} from '@/components/ui/sidebar';
import { ChevronRightIcon } from '../icons';
import { useCollapsiblePersist } from '../useCollapsiblePersist';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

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

/** Shell root. `[data-shell]` and its `data-theme` are what the theme bootstraps look up. */
export function SidebarProvider({
  cookieName,
  theme,
  variant = 'sidebar',
  children,
}: {
  cookieName: string;
  theme?: string;
  /** `inset` paints the frame with the sidebar surface so the page card can float inside it. */
  variant?: SidebarVariant;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(() => initialOpen(cookieName));
  const onOpenChange = useCallback(
    (value: boolean) => {
      setOpen(value);
      persistOpen(cookieName, value);
    },
    [cookieName],
  );

  return (
    <SidebarProviderPrimitive
      open={open}
      onOpenChange={onOpenChange}
      data-shell=""
      data-theme={theme}
      data-shell-variant={variant}
      className={
        variant === 'inset'
          ? 'h-svh min-h-0 overflow-hidden bg-sidebar text-foreground'
          : 'h-svh min-h-0 overflow-hidden bg-background text-foreground'
      }
    >
      <CloseMobileOnNavigate />
      {children}
    </SidebarProviderPrimitive>
  );
}

/** Left rail: 16rem open, 3rem icon rail when collapsed, an 18rem sheet below 768px. */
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

export function SidebarContent({ children }: { children?: ReactNode }) {
  return <SidebarContentPrimitive className="gap-0 overscroll-contain py-1">{children}</SidebarContentPrimitive>;
}

export function SidebarFooter({ children }: { children?: ReactNode }) {
  return <SidebarFooterPrimitive className="gap-0 p-0">{children}</SidebarFooterPrimitive>;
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
  return <SidebarGroupPrimitive className="py-1">{children}</SidebarGroupPrimitive>;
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
      <SidebarGroupPrimitive className="py-1">
        <SidebarGroupLabelPrimitive asChild>
          <CollapsibleTrigger className="w-full text-start hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <span className="truncate">{label}</span>
            <ChevronRightIcon aria-hidden="true" className="ms-auto transition-transform rtl:-scale-x-100 group-data-[state=open]/collapsible:rotate-90" />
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
  return <SidebarMenuPrimitive className="gap-0.5">{children}</SidebarMenuPrimitive>;
}

export function SidebarMenuItem({ children }: { children?: ReactNode }) {
  return <SidebarMenuItemPrimitive>{children}</SidebarMenuItemPrimitive>;
}

type SidebarMenuButtonProps = Omit<ComponentProps<typeof SidebarMenuButtonPrimitive>, 'className' | 'style' | 'variant' | 'size' | 'tooltip'> & {
  tooltip?: string;
};

/**
 * Nav row. `asChild` wraps a link. `tooltip` shows on the collapsed rail only.
 * Active is the sidebar-primary pill; hover is the lighter sidebar-accent.
 */
export function SidebarMenuButton(props: SidebarMenuButtonProps) {
  return (
    <SidebarMenuButtonPrimitive
      {...props}
      className="data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground"
    />
  );
}

/**
 * Opens the sheet on phones, collapses the rail on desktop. Ctrl/Cmd+B does the same.
 * `inSidebar` is the copy that sits on the rail itself: it takes the sidebar's colors, not the page's.
 */
export function SidebarTrigger({ inSidebar = false }: { inSidebar?: boolean }) {
  const { t } = useT();
  return (
    <SidebarTriggerPrimitive
      aria-label={t('kit.toggle_sidebar')}
      className={inSidebar ? 'shrink-0 text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground' : undefined}
    />
  );
}
