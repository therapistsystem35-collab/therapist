import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { BookingCard, BookingError } from '@/components/common/booking-settings/BookingCard';
import { BookingInlineSwitch } from '@/components/common/booking-settings/BookingControls';
import { BookingAddHours, BookingDay, BookingLocation, BookingRange, BookingTimezone, BookingWeek } from '@/components/common/booking-settings/BookingHours';
import { BookingInfo } from '@/components/common/booking-settings/BookingInfo';
import { BOOKING_BTN, BOOKING_BTN_QUIET, BOOKING_BTN_SMALL } from '@/components/common/booking-settings/classes';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ChevronDownIcon, Icon, MapPinIcon, ZapIcon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';
import type { BookingHourRange } from '../../../../lib/api/physio/settings';
import { copyToAllDays, MAX_RANGES_PER_DAY, nextFreeRange, rangeProblem, setDay, setLocation, setWeek, weekdayPreset, WEEKDAY_ORDER, type BookingDraft } from './logic';

const problemKey = { both: 'range_both', order: 'range_order', overlap: 'range_overlap' } as const;

/** "Where and when": each place with its offered switch, Quick fill and, when offered, its week of hours. */
export function WhereWhenCard({ draft, timezone, onEdit }: { draft: BookingDraft; timezone: string | undefined; onEdit: (change: (current: BookingDraft) => BookingDraft) => void }) {
  const [, setParams] = useSearchParams();
  const [dayErrors, setDayErrors] = useState<Record<string, string>>({});
  const dayName = (day: string) => t(`physio.settings_booking_tab.day_${day}`);

  const clearError = (key: string) => setDayErrors((current) => Object.fromEntries(Object.entries(current).filter(([name]) => name !== key)));

  function addRange(locationId: string, day: string) {
    const key = `${locationId}-${day}`;
    const ranges = draft.hours[locationId]?.[day] ?? [];
    if (ranges.length >= MAX_RANGES_PER_DAY) {
      setDayErrors((current) => ({ ...current, [key]: t('physio.settings_booking_tab.error_max_ranges', { day: dayName(day), max: MAX_RANGES_PER_DAY }) }));
      return;
    }
    const next = nextFreeRange(ranges);
    if (next === null) {
      setDayErrors((current) => ({ ...current, [key]: t('physio.settings_booking_tab.error_no_room', { day: dayName(day) }) }));
      return;
    }
    clearError(key);
    onEdit((current) => setDay(current, locationId, day, [...ranges, next]));
  }

  const changeRange = (locationId: string, day: string, index: number, patch: Partial<BookingHourRange>) =>
    onEdit((current) => setDay(current, locationId, day, (current.hours[locationId]?.[day] ?? []).map((range, at) => (at === index ? { ...range, ...patch } : range))));

  return (
    <BookingCard
      id="booking-where-and-when"
      title={t('physio.settings_booking_tab.where_title')}
      tip={<BookingInfo label={t('physio.settings_booking_tab.info_label', { label: t('physio.settings_booking_tab.where_title') })}>{t('physio.settings_booking_tab.where_info')}</BookingInfo>}
      headerActions={timezone ? <BookingTimezone zone={timezone} title={t('physio.settings_booking_tab.timezone_title')} srLabel={t('physio.settings_booking_tab.timezone_sr')} /> : undefined}
    >
      {draft.locations.length === 0 ? (
        <EmptyState
          size="compact"
          icon={MapPinIcon}
          title={t('physio.settings_booking_tab.no_locations_title')}
          description={t('physio.settings_booking_tab.no_locations_lead')}
          action={<Button onClick={() => setParams((current) => new URLSearchParams({ ...Object.fromEntries(current), section: 'practice' }), { replace: true })}>{t('physio.settings_booking_tab.go_practice')}</Button>}
        />
      ) : (
        draft.locations.map((location) => (
          <BookingLocation
            key={location.id}
            id={location.id}
            name={location.name}
            address={location.address}
            offered={location.offered}
            actions={
              <>
                {location.offered ? (
                  <DropdownMenu
                    appearance="physio"
                    trigger={
                      <Button variant="secondary" icon={<Icon icon={ZapIcon} />} className={`${BOOKING_BTN} ${BOOKING_BTN_QUIET} ${BOOKING_BTN_SMALL} [&_svg]:size-[1.0625rem] [&_svg:last-child]:size-3.5`}>
                        {t('physio.settings_booking_tab.quick_fill')}
                        <Icon icon={ChevronDownIcon} />
                      </Button>
                    }
                  >
                    <DropdownMenuItem
                      onSelect={() => {
                        const week = copyToAllDays(draft.hours[location.id]);
                        if (week !== null) onEdit((current) => setWeek(current, location.id, week));
                      }}
                    >
                      {t('physio.booking_block.copy_all_days')}
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => onEdit((current) => setWeek(current, location.id, weekdayPreset()))}>{t('physio.booking_block.weekday_preset')}</DropdownMenuItem>
                  </DropdownMenu>
                ) : null}
                <BookingInlineSwitch
                  id={`booking-offered-${location.id}`}
                  label={t('physio.settings_booking_tab.offered_online')}
                  infoLabel={t('physio.settings_booking_tab.offered_info_label', { name: location.name })}
                  hint={t('physio.settings_booking_tab.offered_info')}
                  checked={location.offered}
                  onChange={(offered) => onEdit((current) => ({ ...current, locations: setLocation(current.locations, location.id, { offered }) }))}
                />
              </>
            }
          >
            {location.offered ? (
              <BookingWeek>
                {WEEKDAY_ORDER.map((day) => {
                  const ranges = draft.hours[location.id]?.[day] ?? [];
                  const key = `${location.id}-${day}`;

                  return (
                    <BookingDay
                      key={day}
                      id={`booking-day-${key}`}
                      name={dayName(day)}
                      open={ranges.length > 0}
                      openLabel={t('physio.settings_booking_tab.day_open')}
                      closedLabel={t('physio.settings_booking_tab.day_closed')}
                      onToggle={() => {
                        clearError(key);
                        onEdit((current) => setDay(current, location.id, day, ranges.length > 0 ? [] : [{ start: '09:00', end: '17:00' }]));
                      }}
                    >
                      {ranges.map((range, index) => {
                        const problem = rangeProblem(ranges, index);

                        return (
                          <BookingRange
                            key={index}
                            startLabel={t('physio.settings_booking_tab.start_time_label', { day: dayName(day) })}
                            endLabel={t('physio.settings_booking_tab.end_time_label', { day: dayName(day) })}
                            start={range.start}
                            end={range.end}
                            onStart={(start) => changeRange(location.id, day, index, { start })}
                            onEnd={(end) => changeRange(location.id, day, index, { end })}
                            removeLabel={
                              ranges.length > 1
                                ? t('physio.settings_booking_tab.remove_hours_range', { day: dayName(day), number: index + 1 })
                                : t('physio.settings_booking_tab.remove_hours', { day: dayName(day) })
                            }
                            onRemove={() => onEdit((current) => setDay(current, location.id, day, ranges.filter((_, at) => at !== index)))}
                            problem={problem === null ? undefined : t(`physio.settings_booking_tab.${problemKey[problem]}`)}
                          />
                        );
                      })}
                      <BookingAddHours label={t('physio.settings_booking_tab.add_hours')} ariaLabel={t('physio.settings_booking_tab.add_hours_label', { day: dayName(day) })} onClick={() => addRange(location.id, day)} />
                      {dayErrors[key] !== undefined ? <BookingError>{dayErrors[key]}</BookingError> : null}
                    </BookingDay>
                  );
                })}
              </BookingWeek>
            ) : null}
          </BookingLocation>
        ))
      )}
    </BookingCard>
  );
}
