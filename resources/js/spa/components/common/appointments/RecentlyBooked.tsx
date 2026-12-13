import { List, ListRow } from '@/components/common/List';
import { Text } from '@/components/common/Text';

/** Requests accepted in the last days, under the waiting ones in the booking requests drawer. */
export function RecentlyBooked({ title, rows }: {
  title: string;
  rows: { name: string; typeLabel: string; dateLabel: string; timeLabel: string; locationName: string | null }[];
}) {
  if (rows.length === 0) return null;

  return (
    <section className="flex flex-col gap-2 border-t border-tl-border pt-3" data-recently-booked>
      <Text as="h3" weight="semibold">{title}</Text>
      <List>
        {rows.map((row, index) => (
          <ListRow
            key={index}
            title={`${row.name} · ${row.typeLabel}`}
            meta={[row.dateLabel, row.timeLabel, row.locationName].filter(Boolean).join(' · ')}
          />
        ))}
      </List>
    </section>
  );
}
