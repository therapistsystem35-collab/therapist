import { useCallback, useLayoutEffect, useRef, useState } from 'react';
import { cn } from '../../lib/cn';

/**
 * TruncatedNotes — React port of resources/views/components/ui/truncated-notes.blade.php.
 * Shows "Show more" only when the clamped text overflows (re-measured on resize).
 *
 *   div.mh-notes-preview > p.mh-notes-preview__text[.is-expanded] + button.mh-notes-toggle
 */
export function TruncatedNotes({ text = '' }: { text?: string }) {
  const textRef = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
  const [overflow, setOverflow] = useState(false);

  const measure = useCallback(() => {
    const el = textRef.current;
    if (!el) {
      return;
    }
    setOverflow(open ? true : el.scrollHeight > el.clientHeight + 1);
  }, [open]);

  useLayoutEffect(() => {
    measure();
    const el = textRef.current;
    if (!el || typeof ResizeObserver === 'undefined') {
      return;
    }
    const observer = new ResizeObserver(() => measure());
    observer.observe(el);
    return () => observer.disconnect();
  }, [measure, text]);

  return (
    <div className="mh-notes-preview">
      <p ref={textRef} className={cn('mh-notes-preview__text', open && 'is-expanded')}>
        {text}
      </p>
      {(overflow || open) && (
        <button type="button" className="mh-notes-toggle" onClick={() => setOpen((value) => !value)}>
          {open ? 'Show less' : 'Show more'}
        </button>
      )}
    </div>
  );
}
