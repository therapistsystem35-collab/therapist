import { createContext, useContext, type ReactElement, type ReactNode } from 'react';
import { cn } from '@/lib/cn';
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
export type DropdownAppearance = 'default' | 'physio';

const AppearanceContext = createContext<DropdownAppearance>('default');

// 44px rows below 1024px (touch); from 1024px the Filament rows as before.
const PHYSIO_ITEM =
  'gap-2 rounded-[0.375rem] px-[0.7rem] py-[0.55rem] text-[13px] font-medium text-control-foreground focus:bg-secondary max-lg:min-h-11 [&_svg]:size-3.5';
// The kit item's destructive styles sit behind data-[variant=destructive]:, so the physio red is set on that same variant.
const PHYSIO_DANGER_ITEM =
  'text-physio-danger focus:bg-physio-danger-soft focus:text-physio-danger data-[variant=destructive]:text-physio-danger data-[variant=destructive]:focus:bg-physio-danger-soft data-[variant=destructive]:focus:text-physio-danger dark:data-[variant=destructive]:focus:bg-physio-danger-soft data-[variant=destructive]:*:[svg]:text-physio-danger!';

/**
 * Menu opened from a trigger (Radix: arrow keys, typeahead, Esc, focus return).
 * Children are the item parts below. Selecting an item closes the menu.
 * `modal={false}`: a dialog opened from an item must not inherit the menu's body pointer lock.
 */
export function DropdownMenu({
  trigger,
  align = 'start',
  label,
  appearance = 'default',
  children,
}: {
  trigger: ReactElement;
  align?: DropdownAlign;
  label?: string;
  appearance?: DropdownAppearance;
  children: ReactNode;
}) {
  return (
    <MenuRoot modal={false}>
      <MenuTrigger asChild>{trigger}</MenuTrigger>
      <MenuContent
        align={align}
        aria-label={label}
        className={appearance === 'physio' ? 'min-w-[11.5rem] rounded-md text-sm shadow-card' : 'min-w-56 rounded-md text-sm shadow-card'}
      >
        <AppearanceContext.Provider value={appearance}>{children}</AppearanceContext.Provider>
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
  onSelect,
  children,
}: {
  icon?: ReactNode;
  tone?: 'default' | 'danger';
  disabled?: boolean;
  title?: string;
  onSelect?: () => void;
  children: ReactNode;
}) {
  const physio = useContext(AppearanceContext) === 'physio';

  return (
    <MenuItem
      variant={tone === 'danger' ? 'destructive' : 'default'}
      disabled={disabled}
      title={title}
      onSelect={onSelect}
      className={cn(physio && PHYSIO_ITEM, physio && tone === 'danger' && PHYSIO_DANGER_ITEM)}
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
  label?: string;
  value: T;
  options: ReadonlyArray<{ value: T; label: ReactNode; leading?: ReactNode }>;
  onChange: (value: T) => void;
}) {
  return (
    <>
      {label ? <MenuLabel className="text-label text-muted-foreground">{label}</MenuLabel> : null}
      <MenuRadioGroup value={value} onValueChange={(next) => onChange(next as T)}>
        {options.map((option) => (
          <MenuRadioItem key={option.value} value={option.value}>
            {option.leading}
            {option.label}
          </MenuRadioItem>
        ))}
      </MenuRadioGroup>
    </>
  );
}

export function DropdownMenuSeparator() {
  return <MenuSeparator />;
}
