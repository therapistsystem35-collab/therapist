import { forwardRef, type InputHTMLAttributes } from 'react';
import { Input as UiInput } from '@/components/ui/input';

type AffixInputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'dir'> & {
  /** Text drawn inside the field before the value ("1 USD ="). */
  prefix: string;
  /** Text drawn inside the field after the value ("L.L"). */
  suffix: string;
  invalid?: boolean;
};

/**
 * A number field with a prefix and a suffix inside it. The field is always left to right,
 * like the number: "1 USD = 89,500 L.L" reads the same in Arabic. The affixes are not part of the value.
 */
export const AffixInput = forwardRef<HTMLInputElement, AffixInputProps>(function AffixInput({ prefix, suffix, invalid = false, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return (
    <div dir="ltr" className="relative w-full min-w-0">
      <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 start-3.5 flex items-center text-[0.8125rem] font-semibold text-muted-foreground">{prefix}</span>
      <UiInput ref={ref} {...rest} className="ps-[4.6rem] pe-10 font-semibold tabular-nums" aria-invalid={ariaInvalid || undefined} />
      <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 end-3.5 flex items-center text-[0.8125rem] font-semibold text-muted-foreground">{suffix}</span>
    </div>
  );
});
