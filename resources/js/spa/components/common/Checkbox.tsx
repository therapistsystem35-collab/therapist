import type { ComponentProps, ReactNode } from 'react';
import { Checkbox as CheckboxPrimitive } from '@/components/ui/checkbox';
import { cn } from '@/lib/cn';

type CheckboxProps = Omit<
  ComponentProps<typeof CheckboxPrimitive>,
  'className' | 'style' | 'asChild' | 'checked' | 'defaultChecked' | 'onCheckedChange' | 'onChange'
> & {
  checked?: boolean;
  defaultChecked?: boolean;
  onCheckedChange?: (checked: boolean) => void;
  invalid?: boolean;
  label?: ReactNode;
  /** `md` is the denser hit target used on list rows (notifications). */
  size?: 'sm' | 'md';
};

const SIZE = {
  sm: undefined,
  md: 'size-5 rounded-[5px] border-2 border-border shadow-none data-[state=checked]:border-primary [&_[data-slot=checkbox-indicator]_svg]:size-3.5',
} as const;

/**
 * Checkbox. The box is a Radix button, not a native input; inside a <form> Radix adds a hidden
 * input so `name`, `value` and `required` still submit. A label string is optional.
 */
export function Checkbox({ label, id, invalid = false, size = 'sm', onCheckedChange, ...rest }: CheckboxProps) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';
  const box = (
    <CheckboxPrimitive
      id={id}
      {...rest}
      className={cn(SIZE[size])}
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
