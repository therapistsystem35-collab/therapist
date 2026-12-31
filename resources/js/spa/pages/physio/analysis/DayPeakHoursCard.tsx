import { useMemo } from 'react';
import { AlarmClockOffIcon } from '@/components/common/icons';
import { HalfDayArc, type HalfDayArcCallout } from '@/components/common/canvas/charts/HalfDayArc';
import { EmptyState } from '@/components/common/EmptyState';
import { FeatureLock } from '@/components/common/FeatureLock';
import { InsightCard } from '@/components/common/insights/InsightCard';
import { ChartSlot } from '@/components/common/insights/InsightLayout';
import { Text } from '@/components/common/Text';
import type { Analysis, DayPeakHours, DayPeakSlot } from '@/lib/api/physio/analysis';
import { intlLocale } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

/** Day start / end callouts closer than this many half hours to the peak stay in the summary line only. */
const CALLOUT_MIN_DISTANCE = 6;
const MARKS = [0, 12, 24, 36, 48].map((edge) => ({ edge, text: `${String(edge / 2).padStart(2, '0')}:00` }));

type Translate = ReturnType<typeof useT>['t'];

function callouts(data: DayPeakHours, t: Translate): HalfDayArcCallout[] {
  const peak = data.peak ?? null;
  const far = (slot: DayPeakSlot | null | undefined): slot is DayPeakSlot => slot != null && (peak == null || Math.abs(slot.slot - peak.slot) >= CALLOUT_MIN_DISTANCE);
  const list: HalfDayArcCallout[] = [];

  if (peak) list.push({ slot: peak.slot, time: peak.start, title: t('physio.analysis_page.peak'), tone: 'accent' });
  if (far(data.first)) list.push({ slot: data.first.slot, time: data.first.start, title: t('physio.analysis_page.day_starts'), tone: 'plain' });
  if (far(data.last) && data.last.slot !== data.first?.slot) list.push({ slot: data.last.slot, time: data.last.start, title: t('physio.analysis_page.day_ends'), tone: 'plain' });

  return list;
}

/**
 * "When your day is busiest": the 24-hour day as 48 sticks on a half circle. A stick's length is the sessions
 * running at once in that half hour on an average day of the period, scaled to the busiest half hour.
 * Same plan gate as the peak hours bar chart.
 */
export function DayPeakHoursCard({ data }: { data: Analysis | undefined }) {
  const { t } = useT();
  const { locale } = useLocale();
  const series = data?.charts.dayPeakHours;
  const number = useMemo(() => new Intl.NumberFormat(intlLocale(locale), { maximumFractionDigits: 2 }), [locale]);
  const oneDecimal = useMemo(() => new Intl.NumberFormat(intlLocale(locale), { maximumFractionDigits: 1 }), [locale]);
  const max = series?.max_average ?? 0;

  const slots = useMemo(
    () =>
      (series?.slots ?? []).map((slot) => ({
        size: max > 0 ? slot.average / max : 0,
        level: slot.level,
        highlight: slot.peak,
        tooltip: t('physio.analysis_page.half_hour_slot_title', { from: slot.start, to: slot.end, value: number.format(slot.average) }),
      })),
    [series, max, t, number],
  );
  const marks = useMemo(() => (series ? callouts(series, t) : []), [series, t]);

  const peak = series?.peak ?? null;
  const band = series?.busiest ?? null;
  const days = series?.days ?? 0;
  const atOnce = (value: number) =>
    value === 1 ? t('physio.analysis_page.value_session_at_once') : t('physio.analysis_page.value_sessions_at_once', { value: oneDecimal.format(value) });
  const caption = t('physio.analysis_page.day_peak_hours_caption');

  return (
    <InsightCard
      eyebrow={t('physio.analysis_page.eyebrow_your_day')}
      title={t('physio.analysis_page.day_peak_hours')}
      tip={{ label: t('physio.analysis_page.about_day_peak_hours'), text: t('physio.analysis_page.tip_day_peak_hours') }}
    >
      {data?.charts.locked.dayPeakHours ? (
        <FeatureLock plan={data.upgrade?.session_peak_hours ?? null} height={220} />
      ) : series?.has_data && slots.length > 0 ? (
        <div className="flex flex-col items-center gap-3">
          <HalfDayArc
            slots={slots}
            band={band ? { from: band.from_slot, to: band.to_slot } : null}
            callouts={marks}
            marks={MARKS}
            title={peak ? t('physio.analysis_page.peak_at_time', { time: peak.start }) : undefined}
            subtitle={peak ? atOnce(peak.average) : undefined}
            label={caption}
            scale="brand"
          />
          <div className="flex flex-wrap justify-center gap-x-4 gap-y-1">
            {band ? (
              <Text size="caption" weight="semibold">
                {`${t('physio.analysis_page.busiest_from_to', { from: band.start, to: band.end })} · ${t('physio.analysis_page.share_of_session_time', { share: band.share })}`}
              </Text>
            ) : null}
            {series.first ? <Text tone="muted" size="caption">{`${t('physio.analysis_page.day_starts')} ${series.first.start}`}</Text> : null}
            {series.last ? <Text tone="muted" size="caption">{`${t('physio.analysis_page.day_ends')} ${series.last.end}`}</Text> : null}
            <Text tone="muted" size="caption">
              {days === 1 ? t('physio.analysis_page.averaged_over_one_day') : t('physio.analysis_page.averaged_over_days', { days: number.format(days) })}
            </Text>
          </div>
          <table className="sr-only">
            <caption>{caption}</caption>
            <thead>
              <tr>
                <th scope="col">{t('physio.analysis_page.half_hour')}</th>
                <th scope="col">{t('physio.analysis_page.sessions_at_once_average_day')}</th>
              </tr>
            </thead>
            <tbody>
              {(series.slots ?? []).map((slot) => (
                <tr key={slot.slot}>
                  <th scope="row">{`${slot.start}–${slot.end}`}</th>
                  <td>{number.format(slot.average)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <ChartSlot height={220}>
          <EmptyState
            size="compact"
            icon={AlarmClockOffIcon}
            title={t('physio.analysis_page.no_data_for_this_period')}
            description={t('physio.analysis_page.try_selecting_a_wider_date_range')}
          />
        </ChartSlot>
      )}
    </InsightCard>
  );
}
