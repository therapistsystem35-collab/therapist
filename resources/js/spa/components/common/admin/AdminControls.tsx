import type { ComponentProps, ReactNode } from 'react';
import { Checkbox } from '@/components/common/Checkbox';
import { Switch } from '@/components/common/Switch';

/** A toggle or checkbox always has a name: a visible `label`, or an `ariaLabel` for one that sits in a table cell. */
type Named = { label: ReactNode; ariaLabel?: string } | { label?: undefined; ariaLabel: string };

type SwitchProps = Omit<ComponentProps<typeof Switch>, 'label' | 'ariaLabel' | 'labelledBy'>;
type CheckboxProps = Omit<ComponentProps<typeof Checkbox>, 'label' | 'aria-label' | 'aria-labelledby'>;

/** The admin Switch: the 44px hit area comes from styles/admin.css; the type requires a name. */
export function AdminSwitch({ label, ariaLabel, ...rest }: SwitchProps & Named) {
  return <Switch {...rest} label={label} ariaLabel={ariaLabel} />;
}

/** The admin Checkbox: the 20px box and 44px hit area come from styles/admin.css; the type requires a name. */
export function AdminCheckbox({ label, ariaLabel, ...rest }: CheckboxProps & Named) {
  return <Checkbox {...rest} label={label} aria-label={ariaLabel} />;
}
