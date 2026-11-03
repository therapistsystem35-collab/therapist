import type { ReactNode } from 'react';

/** A stack of rows (notifications, inbox, documents). */
export function List({ children, label }: { children?: ReactNode; label?: string }) {
  return (
    <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface" aria-label={label}>
      {children}
    </ul>
  );
}

/** One row. Props: leading, title, meta, trailing, unread, onClick. */
export function ListRow({
  leading,
  title,
  meta,
  trailing,
  unread = false,
  onClick,
}: {
  leading?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  trailing?: ReactNode;
  unread?: boolean;
  onClick?: () => void;
}) {
  const body = (
    <>
      {unread ? <span className="sr-only">Unread. </span> : null}
      {leading !== undefined && leading !== null ? <span className="shrink-0 [&_svg:not([class*='size-'])]:size-5">{leading}</span> : null}
      <span className="grid min-w-0 flex-1 gap-0.5">
        <span className="flex items-center gap-2">
          {unread ? <span className="size-2 shrink-0 rounded-full bg-primary" aria-hidden="true" /> : null}
          <span className={unread ? 'truncate font-semibold' : 'truncate font-medium'}>{title}</span>
        </span>
        {meta !== undefined && meta !== null && meta !== '' ? <span className="truncate text-sm text-muted-foreground">{meta}</span> : null}
      </span>
      {trailing !== undefined && trailing !== null ? <span className="shrink-0 text-sm text-muted-foreground">{trailing}</span> : null}
    </>
  );

  return (
    <li className={unread ? 'bg-primary/5' : undefined}>
      {onClick !== undefined ? (
        <button type="button" onClick={onClick} className="flex w-full items-center gap-3 px-4 py-3 text-start focus-visible:shadow-focus">
          {body}
        </button>
      ) : (
        <div className="flex items-center gap-3 px-4 py-3">{body}</div>
      )}
    </li>
  );
}
