import { Children, Fragment, isValidElement, type ReactNode } from 'react';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemMedia, ItemSeparator, ItemTitle } from '@/components/ui/item';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * A stack of rows (notifications, inbox, documents). `frame="flush"` drops the list's own border and radius, for a
 * list that already sits in a card (DataTable frame="flush" on a phone). Default `card` (unchanged).
 */
export function List({ children, label, frame = 'card' }: { children?: ReactNode; label?: string; frame?: 'card' | 'flush' }) {
  const rows = Children.toArray(children);

  return (
    <ItemGroup className={frame === 'flush' ? 'bg-card' : 'overflow-hidden rounded-lg border bg-card'} aria-label={label}>
      {rows.map((row, index) => (
        <Fragment key={isValidElement(row) && row.key !== null ? row.key : index}>
          {index > 0 && <ItemSeparator />}
          {row}
        </Fragment>
      ))}
    </ItemGroup>
  );
}

/**
 * One row. Props: leading, title, meta, status, trailing, actions, unread, onClick.
 * `status` is the row's status badge, on its own line under the meta (the admin phone lists: every row shows its status).
 * `trailing` is read-only content inside the row (a date, a badge). `actions` are controls (Pin, a menu):
 * they sit beside the row, never inside its button, so a clickable row keeps one tab stop and valid HTML.
 */
export function ListRow({
  leading,
  title,
  meta,
  status,
  trailing,
  actions,
  unread = false,
  onClick,
}: {
  leading?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  status?: ReactNode;
  trailing?: ReactNode;
  actions?: ReactNode;
  unread?: boolean;
  onClick?: () => void;
}) {
  const { t } = useT();
  const body = (
    <>
      {unread ? <span className="sr-only">{t('kit.unread')} </span> : null}
      {leading !== undefined && leading !== null ? <ItemMedia className="[&_svg:not([class*='size-'])]:size-5">{leading}</ItemMedia> : null}
      <ItemContent className="min-w-0">
        <ItemTitle className={unread ? 'font-semibold' : undefined}>
          {unread ? <span className="size-2 shrink-0 rounded-full bg-primary" aria-hidden="true" /> : null}
          {title}
        </ItemTitle>
        {meta !== undefined && meta !== null && meta !== '' ? <ItemDescription>{meta}</ItemDescription> : null}
        {status !== undefined && status !== null && status !== false ? <div data-slot="list-row-status" className="mt-1 flex flex-wrap items-center gap-1.5">{status}</div> : null}
      </ItemContent>
      {trailing !== undefined && trailing !== null ? <ItemActions className="text-muted-foreground">{trailing}</ItemActions> : null}
    </>
  );
  const hasActions = actions !== undefined && actions !== null;
  const rowClass = cn('rounded-none', hasActions && 'min-w-0 flex-1');

  return (
    <div role="listitem" className={cn(hasActions && 'flex items-center', unread && 'bg-primary/5')}>
      {onClick !== undefined ? (
        <Item asChild size="sm" className={cn(rowClass, 'w-full text-start hover:bg-accent/50')}>
          <button type="button" onClick={onClick}>
            {body}
          </button>
        </Item>
      ) : (
        <Item size="sm" className={rowClass}>
          {body}
        </Item>
      )}
      {hasActions ? <div className="flex shrink-0 items-center gap-2 pe-3">{actions}</div> : null}
    </div>
  );
}
