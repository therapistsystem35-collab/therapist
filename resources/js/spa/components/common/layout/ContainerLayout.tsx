import type { ReactNode } from 'react';

/**
 * Like `Grid`, but the columns follow the width of the box it sits in, not the screen: 1 column, 2 from a 26rem box,
 * and with `columns={3}` 3 from a 40rem box. Use it inside a card or a split column whose width does not track the viewport.
 */
export function ContainerGrid({ columns = 2, children }: { columns?: 2 | 3; children?: ReactNode }) {
  return (
    <div className="@container min-w-0">
      <div className={`grid grid-cols-1 gap-4 @[26rem]:grid-cols-2 ${columns === 3 ? '@[40rem]:grid-cols-3' : ''}`}>{children}</div>
    </div>
  );
}

/**
 * A title row whose `actions` stack under the content in a narrow box and sit beside it, at the end, from a 34rem box.
 * Container-based, so it is right inside a split card column too.
 */
export function ContainerBar({ actions, children }: { actions?: ReactNode; children?: ReactNode }) {
  return (
    <div className="@container min-w-0">
      <div className="flex flex-col gap-3 @[34rem]:flex-row @[34rem]:items-center @[34rem]:justify-between">
        <div className="min-w-0">{children}</div>
        {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
      </div>
    </div>
  );
}
