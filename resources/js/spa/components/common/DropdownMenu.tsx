import type { ReactElement, ReactNode } from 'react';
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

/**
 * Menu opened from a trigger (Radix: arrow keys, typeahead, Esc, focus return).
 * Children are the item parts below. Selecting an item closes the menu.
 * `modal={false}`: a dialog opened from an item must not inherit the menu's body pointer lock.
 */
export function DropdownMenu({
  trigger,
  align = 'start',
  label,
  children,
}: {
  trigger: ReactElement;
  align?: DropdownAlign;
  label?: string;
  children: ReactNode;
}) {
  return (
    <MenuRoot modal={false}>
      <MenuTrigger asChild>{trigger}</MenuTrigger>
      <MenuContent align={align} aria-label={label} className="min-w-56 rounded-control text-control shadow-card">
        {children}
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
  return (
    <MenuItem variant={tone === 'danger' ? 'destructive' : 'default'} disabled={disabled} title={title} onSelect={onSelect}>
      {icon}
      {children}
    </MenuItem>
  );
}

/** A menu item that is the caller's link (PanelLink, ShellLink), so routing stays the link's. */
export function DropdownMenuLinkItem({ children }: { children: ReactElement }) {
  return <MenuItem asChild>{children}</MenuItem>;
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
