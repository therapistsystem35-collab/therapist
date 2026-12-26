import { forwardRef, useId, type InputHTMLAttributes, type ReactNode } from 'react';
import { Input as UiInput } from '@/components/ui/input';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'list'> & {
  invalid?: boolean;
  /** Type-ahead values. The field stays free text. */
  suggestions?: readonly string[];
  /** A control drawn inside the field at its end (show password). The text stops short of it, and the field keeps its full width. */
  end?: ReactNode;
  /** How many icon buttons `end` holds, so the text stops short of all of them. */
  endWidth?: 1 | 2;
};

/** Text field, on shadcn's Input. `invalid` sets aria-invalid, which draws the error border. */
export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ invalid = false, suggestions, end, endWidth = 1, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';
  const listId = useId();

  if (end !== undefined) {
    return (
      <div className="relative w-full min-w-0">
        <UiInput ref={ref} {...rest} className={endWidth === 2 ? 'pe-20' : 'pe-10'} aria-invalid={ariaInvalid || undefined} />
        <div data-slot="input-end" className="absolute inset-y-0 end-0 flex items-center">{end}</div>
      </div>
    );
  }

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
