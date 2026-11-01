import { forwardRef, type TextareaHTMLAttributes } from 'react';
import { controlClass } from '../ui/control';

type TextareaProps = Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'className' | 'style' | 'rows'> & {
  invalid?: boolean;
  rows?: 3 | 6;
};

/** Multiline field. Same border, radius, and focus as Input. Rows are 3 or 6. */
export const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea({ invalid = false, rows = 3, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return (
    <textarea
      ref={ref}
      rows={rows}
      className={`${controlClass} h-auto py-2`}
      {...rest}
      aria-invalid={ariaInvalid || undefined}
    />
  );
});
