import { Badge } from '@/components/common/Badge';
import { CalendarCheckIcon, Icon } from '@/components/common/icons';
import { List, ListRow } from '@/components/common/List';
import { Text } from '@/components/common/Text';
import type { RecentBooking } from '@/lib/api/physio/appointments';

/** Accepted requests are read-only here, separate from the requests awaiting a decision. */
export function RecentlyBooked({ title, rows }: { title: string; rows: RecentBooking[] }) {
  if (rows.length === 0) return null;

  return (
    <section aria-label={title} className="flex flex-col gap-2.5" data-recently-booked>
      <div className="flex items-center gap-2">
        <Text as="h3" weight="semibold">{title}</Text>
        <Badge tone="success">{rows.length}</Badge>
      </div>
      <List>
        {rows.map((row, index) => (
          <ListRow
            key={index}
            leading={<span className="text-success"><Icon icon={CalendarCheckIcon} size="md" /></span>}
            title={
              <span className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 [overflow-wrap:anywhere]">
                <Text as="span" dir="auto" weight="semibold">{row.name}</Text>
                <Badge tone={row.returning ? 'neutral' : 'primary'}>{row.typeLabel}</Badge>
              </span>
            }
            meta={
              <Text as="span" size="caption" tone="muted">
                {[row.dateLabel, row.timeLabel, row.locationName].filter(Boolean).join(' · ')}
              </Text>
            }
          />
        ))}
      </List>
    </section>
  );
}
