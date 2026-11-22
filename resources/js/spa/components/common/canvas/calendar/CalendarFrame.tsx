import type { ReactNode, Ref } from 'react';

/**
 * A calendar page's frame: the toolbar on the page background, then the card holding the grid.
 * `fill` (lg and up): the frame takes the page's remaining height and the card stretches to it; put the grid in a `CalendarFrameGrid`.
 */
export function CalendarFrame({ toolbar, children, fill = false }: { toolbar: ReactNode; children: ReactNode; fill?: boolean }) {
  return (
    <div className={`flex flex-col gap-3${fill ? ' lg:flex-1' : ''}`}>
      {toolbar}
      <section className={`overflow-hidden rounded-lg border border-border bg-card${fill ? ' lg:flex lg:flex-1 lg:flex-col' : ''}`}>{children}</section>
    </div>
  );
}

/** The grid region inside the card. In a `fill` frame it takes the height left under the card's other content, never under 480px. */
export function CalendarFrameGrid({
  id,
  hidden,
  fill = false,
  frameRef,
  children,
}: {
  id?: string;
  hidden?: boolean;
  fill?: boolean;
  frameRef?: Ref<HTMLDivElement>;
  children: ReactNode;
}) {
  return (
    <div
      id={id}
      ref={frameRef}
      hidden={hidden}
      className={fill ? 'lg:relative lg:min-h-[480px] lg:flex-1' : undefined}
    >
      {children}
    </div>
  );
}
