import type { ReactNode } from 'react';

export interface ActivityFeedItem {
  /** A status badge, first in the row. */
  badge: ReactNode;
  text: ReactNode;
  /** A quieter note after the text. */
  meta?: ReactNode;
  time: ReactNode;
}

/** A short list of recent events: badge, what happened (and a quiet note), when. Rows are divided by a rule; the list owns its edges. */
export function ActivityFeed({ items }: { items: ActivityFeedItem[] }) {
  return (
    <ul className="flex flex-col">
      {items.map((item, index) => (
        <li key={index} className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b py-2.5 text-sm first:pt-0 last:border-b-0 last:pb-0">
          {item.badge}
          <span className="min-w-0 flex-1 basis-60 font-medium text-foreground">
            {item.text}
            {item.meta ? <span className="ms-2 font-normal text-muted-foreground">{item.meta}</span> : null}
          </span>
          <span className="text-xs text-muted-foreground">{item.time}</span>
        </li>
      ))}
    </ul>
  );
}
