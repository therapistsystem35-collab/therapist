import { forwardRef, type TextareaHTMLAttributes } from 'react';
import { Textarea as UiTextarea } from '@/components/ui/textarea';

type TextareaProps = Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'className' | 'style' | 'rows'> & {
  invalid?: boolean;
  rows?: 3 | 6 | 10;
};

/** Multiline field, on shadcn's Textarea. Rows are 3, 6 or 10; the height follows rows, not the content. */
export const Textarea = forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea({ invalid = false, rows = 3, ...rest }, ref) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <UiTextarea ref={ref} rows={rows} className="field-sizing-fixed" {...rest} aria-invalid={ariaInvalid || undefined} />;
});
