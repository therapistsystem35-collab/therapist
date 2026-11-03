import { Children, Fragment, isValidElement, type ReactNode } from 'react';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemMedia, ItemSeparator, ItemTitle } from '@/components/ui/item';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

/** A stack of rows (notifications, inbox, documents). */
export function List({ children, label }: { children?: ReactNode; label?: string }) {
  const rows = Children.toArray(children);

  return (
    <ItemGroup className="overflow-hidden rounded-lg border bg-card" aria-label={label}>
      {rows.map((row, index) => (
        <Fragment key={isValidElement(row) && row.key !== null ? row.key : index}>
          {index > 0 && <ItemSeparator />}
          {row}
        </Fragment>
      ))}
    </ItemGroup>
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
      </ItemContent>
      {trailing !== undefined && trailing !== null ? <ItemActions className="text-muted-foreground">{trailing}</ItemActions> : null}
    </>
  );
  const rowClass = cn('rounded-none', unread && 'bg-primary/5');

  return (
    <div role="listitem">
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
    </div>
  );
}
