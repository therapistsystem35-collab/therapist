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
  /**
   * `field` draws the label text like a kit field Label (size, weight, colour), for options that sit under a
   * Field label so they are not larger than the label above them.
   */
  labelSize?: 'default' | 'field';
};

const SIZE = {
  sm: undefined,
  md: 'size-5 rounded-[5px] border-2 border-border shadow-none data-[state=checked]:border-primary [&_[data-slot=checkbox-indicator]_svg]:size-3.5',
} as const;

const LABEL_TEXT = {
  default: 'text-sm text-foreground',
  field: 'text-label font-medium text-foreground',
} as const;

/**
 * Checkbox. The box is a Radix button, not a native input; inside a <form> Radix adds a hidden
 * input so `name`, `value` and `required` still submit. A label string is optional.
 */
export function Checkbox({ label, id, invalid = false, size = 'sm', labelSize = 'default', onCheckedChange, ...rest }: CheckboxProps) {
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
    <label className={cn('inline-flex items-center gap-2', LABEL_TEXT[labelSize])} htmlFor={id}>
      {box}
      {label}
    </label>
  );
}
