import { forwardRef, type TextareaHTMLAttributes } from 'react';
import { cn } from '../../lib/cn';

/** Textarea — `textarea.tm-input` (height, padding, and resize already in form-modal.css). */
export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement> & { invalid?: boolean }>(
  function Textarea({ invalid = false, className, ...rest }, ref) {
    return <textarea ref={ref} className={cn('tm-input', (invalid || rest['aria-invalid'] === 'true' || rest['aria-invalid'] === true) && 'is-invalid', className)} {...rest} />;
  },
);
