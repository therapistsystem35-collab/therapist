import type { ReactNode } from 'react';
import { Card } from '@/components/common/Card';
import { PanelLink } from '@/lib/navigation/PanelLink';

/**
 * A card that is one link (`to`), with one action beside it at the top end. The action is a sibling of the link, never inside it,
 * so a button is never nested in an anchor; the card reserves its space. `labelledBy` and `describedBy` name the link from the
 * card's own title and description.
 */
export function LinkedCard({
  to,
  labelledBy,
  describedBy,
  action,
  children,
}: {
  to: string;
  labelledBy: string;
  describedBy?: string;
  action: ReactNode;
  children?: ReactNode;
}) {
  return (
    <div className="relative">
      <PanelLink to={to} aria-labelledby={labelledBy} aria-describedby={describedBy} className="block rounded-lg outline-none focus-visible:shadow-focus">
        <Card>{children}</Card>
      </PanelLink>
      <div className="absolute end-3 top-3">{action}</div>
    </div>
  );
}

/** The space the action takes in the card's first row (a 36px square), so the row does not shift. */
export function LinkedCardActionSpace() {
  return <span aria-hidden="true" className="size-9 shrink-0" />;
}
