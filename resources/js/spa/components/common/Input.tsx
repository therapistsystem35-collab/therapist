import { forwardRef, useId, type InputHTMLAttributes } from 'react';
import { Input as UiInput } from '@/components/ui/input';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'list'> & {
  invalid?: boolean;
  /** Type-ahead values. The field stays free text. */
  suggestions?: readonly string[];
};

/** Text field, on shadcn's Input. `invalid` sets aria-invalid, which draws the error border. */
export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ invalid = false, suggestions, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';
  const listId = useId();

  if (suggestions === undefined || suggestions.length === 0) {
    return <UiInput ref={ref} {...rest} aria-invalid={ariaInvalid || undefined} />;
  }

  return (
    <>
      <UiInput ref={ref} {...rest} list={listId} autoComplete="off" aria-invalid={ariaInvalid || undefined} />
      <datalist id={listId}>
        {suggestions.map((value) => <option key={value} value={value} />)}
      </datalist>
    </>
  );
});
