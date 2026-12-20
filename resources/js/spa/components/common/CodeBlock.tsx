import type { ReactNode } from 'react';

/** Preformatted text (a stack trace, a payload) under a small caption: wraps, scrolls past 20rem, on a soft panel. */
export function CodeBlock({ label, children }: { label: ReactNode; children?: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-label text-muted-foreground">{label}</span>
      <pre className="max-h-80 overflow-auto whitespace-pre-wrap break-words rounded-md border border-border bg-muted/40 p-3 text-xs">{children}</pre>
    </div>
  );
}
