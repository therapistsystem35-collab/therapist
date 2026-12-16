import { createContext, useContext, useRef, type ReactElement, type ReactNode, type RefObject } from 'react';
import { useWriteLock } from '@/components/common/readOnly';
import { cn } from '@/lib/cn';
import { CheckIcon, Icon } from './icons';
import {
  DropdownMenu as MenuRoot,
  DropdownMenuContent as MenuContent,
  DropdownMenuItem as MenuItem,
  DropdownMenuLabel as MenuLabel,
  DropdownMenuRadioGroup as MenuRadioGroup,
  DropdownMenuRadioItem as MenuRadioItem,
  DropdownMenuSeparator as MenuSeparator,
  DropdownMenuTrigger as MenuTrigger,
} from '@/components/ui/dropdown-menu';

export type DropdownAlign = 'start' | 'center' | 'end';

/** `physio` is the Filament record menu (.dc-kebab-menu): roomier rows, 13px medium text. */
/** `theme` is the Physio top-bar theme select's menu (--shell-theme-* sizes, swatch + check rows). */
/** `account` is the Physio avatar menu: a roomier rounded panel, small caps section labels, tinted selected rows ending in a check. */
export type DropdownAppearance = 'default' | 'physio' | 'theme' | 'account';

const AppearanceContext = createContext<DropdownAppearance>('default');

/** Set by a menu with `restoreFocus`: the trigger an item hands focus back to before it runs. Null otherwise. */
const TriggerContext = createContext<RefObject<HTMLButtonElement | null> | null>(null);

// 44px rows below 1024px (touch); from 1024px the Filament rows as before.
const PHYSIO_ITEM =
  'gap-2 rounded-[0.375rem] px-[0.7rem] py-[0.55rem] text-[13px] font-medium text-control-foreground focus:bg-secondary max-lg:min-h-11 [&_svg]:size-3.5';
const THEME_MENU = 'w-(--shell-theme-menu-w) min-w-0 rounded-(--shell-theme-menu-radius) p-(--shell-theme-menu-pad) shadow-overlay';
// The kit's own indicator (first span) is hidden: the row ends in a check.
const ACCOUNT_MENU = 'w-60 min-w-0 rounded-xl p-1.5 shadow-overlay';
const ACCOUNT_LABEL = 'flex items-center gap-2 px-2.5 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground [&_svg]:size-3.5';
const ACCOUNT_ITEM =
  'group/item min-h-10 gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium text-foreground focus:bg-primary/8 focus:text-foreground focus-visible:shadow-focus data-[state=checked]:bg-primary/10 data-[state=checked]:font-semibold data-[state=checked]:text-primary-ink [&>span:first-child]:hidden';
const ACCOUNT_ACTION = 'min-h-10 gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium text-foreground focus:bg-primary/8 [&_svg]:size-4 [&_svg]:text-muted-foreground';
const THEME_ITEM =
  'group/item min-h-(--shell-theme-item-min-h) gap-2 rounded-sm px-(--shell-theme-item-pad-x) py-(--shell-theme-item-pad-y) text-(length:--shell-theme-item-font) font-semibold text-muted-foreground focus:bg-primary/10 focus:text-foreground focus-visible:shadow-focus data-[state=checked]:bg-primary/11 data-[state=checked]:text-primary-ink [&>span:first-child]:hidden';
// The kit item's destructive styles sit behind data-[variant=destructive]:, so the physio red is set on that same variant.
const PHYSIO_DANGER_ITEM =
  'text-physio-danger focus:bg-physio-danger-soft focus:text-physio-danger data-[variant=destructive]:text-physio-danger data-[variant=destructive]:focus:bg-physio-danger-soft data-[variant=destructive]:focus:text-physio-danger dark:data-[variant=destructive]:focus:bg-physio-danger-soft data-[variant=destructive]:*:[svg]:text-physio-danger!';

/**
 * Menu opened from a trigger (Radix: arrow keys, typeahead, Esc, focus return).
 * Children are the item parts below. Selecting an item closes the menu.
 * `modal={false}`: a dialog opened from an item must not inherit the menu's body pointer lock.
 * `restoreFocus`: selecting an item first moves focus to the trigger, so a dialog the item opens remembers the trigger and
 * gives focus back to it on close (otherwise the item is gone by then and focus falls to the page). Default off (unchanged).
 */
export function DropdownMenu({
  trigger,
  align = 'start',
  label,
  appearance = 'default',
  restoreFocus = false,
  children,
}: {
  trigger: ReactElement;
  align?: DropdownAlign;
  label?: string;
  appearance?: DropdownAppearance;
  restoreFocus?: boolean;
  children: ReactNode;
}) {
  const triggerRef = useRef<HTMLButtonElement | null>(null);

  return (
    <MenuRoot modal={false}>
      <MenuTrigger asChild ref={triggerRef}>{trigger}</MenuTrigger>
      <MenuContent
        align={align}
        aria-label={label}
        className={appearance === 'theme' ? THEME_MENU : appearance === 'account' ? ACCOUNT_MENU : appearance === 'physio' ? 'min-w-[11.5rem] rounded-md text-sm shadow-card' : 'min-w-56 rounded-md text-sm shadow-card'}
      >
        <AppearanceContext.Provider value={appearance}>
          <TriggerContext.Provider value={restoreFocus ? triggerRef : null}>{children}</TriggerContext.Provider>
        </AppearanceContext.Provider>
      </MenuContent>
    </MenuRoot>
  );
}

/** One action. `tone="danger"` for destructive actions. */
export function DropdownMenuItem({
  icon,
  tone = 'default',
  disabled = false,
  title,
  writes = false,
  onSelect,
  children,
}: {
  icon?: ReactNode;
  tone?: 'default' | 'danger';
  disabled?: boolean;
  title?: string;
  /** It changes data: disabled once the account is read only. */
  writes?: boolean;
  onSelect?: () => void;
  children: ReactNode;
}) {
  const lock = useWriteLock(writes, disabled, title);
  const appearance = useContext(AppearanceContext);
  const physio = appearance === 'physio';
  const trigger = useContext(TriggerContext);

  return (
    <MenuItem
      variant={tone === 'danger' ? 'destructive' : 'default'}
      {...lock}
      onSelect={() => {
        trigger?.current?.focus();
        onSelect?.();
      }}
      className={cn(physio && PHYSIO_ITEM, physio && tone === 'danger' && PHYSIO_DANGER_ITEM, appearance === 'account' && ACCOUNT_ACTION)}
    >
      {icon}
      {children}
    </MenuItem>
  );
}

/** A menu item that is the caller's link (PanelLink, ShellLink), so routing stays the link's. */
export function DropdownMenuLinkItem({ children }: { children: ReactElement }) {
  const physio = useContext(AppearanceContext) === 'physio';

  return (
    <MenuItem asChild className={cn(physio && PHYSIO_ITEM)}>
      {children}
    </MenuItem>
  );
}

/** Single choice inside a menu (theme). Picking an option closes the menu. */
export function DropdownMenuRadioGroup<T extends string>({
  label,
  value,
  options,
  onChange,
}: {
  label?: ReactNode;
  value: T;
  options: ReadonlyArray<{ value: T; label: ReactNode; leading?: ReactNode }>;
  onChange: (value: T) => void;
}) {
  const appearance = useContext(AppearanceContext);
  const account = appearance === 'account';
  const theme = appearance === 'theme' || account;

  return (
    <>
      {label ? <MenuLabel className={account ? ACCOUNT_LABEL : 'text-label text-muted-foreground'}>{label}</MenuLabel> : null}
      <MenuRadioGroup value={value} onValueChange={(next) => onChange(next as T)}>
        {options.map((option) => (
          <MenuRadioItem key={option.value} value={option.value} className={cn(account ? ACCOUNT_ITEM : theme && THEME_ITEM, 'focus-visible:shadow-focus')}>
            {option.leading}
            {theme ? <span className="flex-1">{option.label}</span> : option.label}
            {theme ? <span className={cn('invisible group-data-[state=checked]/item:visible', account && 'text-primary')}><Icon icon={CheckIcon} /></span> : null}
          </MenuRadioItem>
        ))}
      </MenuRadioGroup>
    </>
  );
}

export function DropdownMenuSeparator() {
  return <MenuSeparator />;
}
