import type { ComponentProps, ReactNode } from 'react';
import { Checkbox as CheckboxPrimitive } from '@/components/ui/checkbox';

type CheckboxProps = Omit<
  ComponentProps<typeof CheckboxPrimitive>,
  'className' | 'style' | 'asChild' | 'checked' | 'defaultChecked' | 'onCheckedChange' | 'onChange'
> & {
  checked?: boolean;
  defaultChecked?: boolean;
  onCheckedChange?: (checked: boolean) => void;
  invalid?: boolean;
  label?: ReactNode;
};

/**
 * Checkbox. The box is a Radix button, not a native input; inside a <form> Radix adds a hidden
 * input so `name`, `value` and `required` still submit. A label string is optional.
 */
export function Checkbox({ label, id, invalid = false, onCheckedChange, ...rest }: CheckboxProps) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';
  const box = (
    <CheckboxPrimitive
      id={id}
      {...rest}
      aria-invalid={ariaInvalid || undefined}
      onCheckedChange={onCheckedChange === undefined ? undefined : (state) => onCheckedChange(state === true)}
    />
  );

  if (label === undefined) {
    return box;
  }

  return (
    <label className="inline-flex items-center gap-2 text-sm text-foreground" htmlFor={id}>
      {box}
      {label}
    </label>
  );
}
