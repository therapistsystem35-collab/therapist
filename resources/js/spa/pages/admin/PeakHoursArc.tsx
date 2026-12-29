import { useMemo } from 'react';
import { HalfDayArc, type HalfDayArcCallout } from '@/components/common/canvas/charts/HalfDayArc';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import type { PeakHours, PeakSlot } from '../../lib/api/admin/analytics';
import { formatCount } from './analyticsFormat';

/** Day start / end callouts closer than this many half hours to the peak stay in the summary line only. */
const CALLOUT_MIN_DISTANCE = 6;
/** Hour labels at the quarters of the day: the slot that starts there, or the last slot's end at the right end. */
const MARK_QUARTERS = [0, 1, 2, 3, 4];

function atOnce(value: number): string {
  const text = formatCount(value, value > 0 && value < 10 ? 1 : 0);
  return value === 1 ? t('admin.analytics.value_session_at_once', { value: text }) : t('admin.analytics.value_sessions_at_once', { value: text });
}

function hourMarks(slots: PeakSlot[]): Array<{ edge: number; text: string }> {
  return MARK_QUARTERS.map((quarter) => {
    const edge = Math.round((quarter * slots.length) / 4);
    return { edge, text: edge >= slots.length ? (slots[slots.length - 1]?.end ?? '') : (slots[edge]?.start ?? '') };
  });
}

function callouts(data: PeakHours): HalfDayArcCallout[] {
  const list: HalfDayArcCallout[] = [];
  const far = (slot: PeakSlot | null): slot is PeakSlot => slot != null && (data.peak == null || Math.abs(slot.slot - data.peak.slot) >= CALLOUT_MIN_DISTANCE);

  if (data.peak) list.push({ slot: data.peak.slot, time: data.peak.start, title: t('admin.analytics.peak'), tone: 'accent' });
  if (far(data.first)) list.push({ slot: data.first.slot, time: data.first.start, title: t('admin.analytics.day_starts'), tone: 'plain' });
  if (far(data.last) && data.last.slot !== data.first?.slot) list.push({ slot: data.last.slot, time: data.last.start, title: t('admin.analytics.day_ends'), tone: 'plain' });

  return list;
}

/**
 * Peak hours: 48 sticks on a half circle, one per half hour of the practice day. A stick's length is the
 * sessions running at once in that half hour on an average day, scaled to the busiest half hour.
 */
export function PeakHoursArc({ data }: { data: PeakHours }) {
  const caption = t('admin.analytics.peak_hours_caption');
  const band = data.busiest;

  const slots = useMemo(
    () =>
      data.slots.map((slot) => ({
        size: data.max_average > 0 ? slot.average / data.max_average : 0,
        level: slot.level,
        highlight: slot.peak,
        tooltip: t('admin.analytics.peak_slot_title', { from: slot.start, to: slot.end, value: formatCount(slot.average, 2) }),
      })),
    [data],
  );
  const marks = useMemo(() => callouts(data), [data]);
  const hours = useMemo(() => hourMarks(data.slots), [data.slots]);

  return (
    <div className="flex flex-col items-center gap-3">
      <HalfDayArc
        slots={slots}
        band={band ? { from: band.from_slot, to: band.to_slot } : null}
        callouts={marks}
        marks={hours}
        title={data.peak ? t('admin.analytics.peak_at_time', { time: data.peak.start }) : undefined}
        subtitle={data.peak ? atOnce(data.peak.average) : undefined}
        label={caption}
      />

      <div className="flex flex-wrap justify-center gap-x-4 gap-y-1">
        {band ? (
          <Text size="caption" weight="semibold">
            {`${t('admin.analytics.busiest_from_to', { from: band.start, to: band.end })} · ${t('admin.analytics.share_of_session_time', { share: band.share })}`}
          </Text>
        ) : null}
        {data.first ? <Text tone="muted" size="caption">{`${t('admin.analytics.day_starts')} ${data.first.start}`}</Text> : null}
        {data.last ? <Text tone="muted" size="caption">{`${t('admin.analytics.day_ends')} ${data.last.end}`}</Text> : null}
        <Text tone="muted" size="caption">{data.days === 1 ? t('admin.analytics.averaged_over_one_day') : t('admin.analytics.averaged_over_days', { days: formatCount(data.days) })}</Text>
      </div>

      <table className="sr-only">
        <caption>{caption}</caption>
        <thead>
          <tr>
            <th scope="col">{t('admin.analytics.half_hour')}</th>
            <th scope="col">{t('admin.analytics.sessions_at_once_average_day')}</th>
          </tr>
        </thead>
        <tbody>
          {data.slots.map((slot) => (
            <tr key={slot.slot}>
              <th scope="row">{`${slot.start}–${slot.end}`}</th>
              <td>{formatCount(slot.average, 2)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
