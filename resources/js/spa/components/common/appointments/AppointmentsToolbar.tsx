import { useWriteLock } from '@/components/common/readOnly';
import { useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { Ltr } from '@/components/common/Ltr';
import { Badge } from '@/components/common/Badge';
import { FileTextIcon, InboxIcon, InfoIcon, Icon, ChevronLeftIcon, ChevronRightIcon, PlusIcon, SearchIcon, XIcon } from '@/components/common/icons';
import { Popover } from '@/components/common/Popover';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { ToolbarIconButton, ToolbarSpinner } from '@/components/common/ToolbarIconButton';
import { Button as UiButton } from '@/components/ui/button';
import type { CalendarSearchHit, CalendarView } from '@/lib/api/physio/appointments';
import { t } from '@/lib/i18n/t';

/** The toolbar's text buttons (Add Appointment, Today): 13px on a 8px radius, 44px tall below lg for touch. */
const TOOLBAR_BUTTON = 'rounded-sm text-[13px] font-medium max-lg:h-11';

export type PatientSearch = {
  term: string;
  onTerm: (term: string) => void;
  hits: CalendarSearchHit[];
  loading: boolean;
  /** The chosen patient or guest name; empty when nothing is chosen. */
  picked: string;
  onPick: (hit: CalendarSearchHit) => void;
  onClear: () => void;
};

/** The search icon, and the patient search it expands into (inline, never a modal). */
function PatientSearchControl({ search }: { search: PatientSearch }) {
  const [open, setOpen] = useState(false);
  const wrapper = useRef<HTMLDivElement>(null);
  const chosen = search.picked !== '';
  const expanded = open || chosen;
  const empty = !chosen && search.term.trim() === '';

  // Outside click collapses it, but only while there is nothing typed or chosen. A press inside the list (a portal) is not outside.
  useEffect(() => {
    if (!expanded || !empty) {
      return undefined;
    }
    const onPress = (event: PointerEvent) => {
      const target = event.target as Element | null;
      if (target !== null && (wrapper.current?.contains(target) || target.closest('[data-slot="popover-content"]') !== null)) {
        return;
      }
      setOpen(false);
    };
    document.addEventListener('pointerdown', onPress);

    return () => document.removeEventListener('pointerdown', onPress);
  }, [expanded, empty]);

  const onKeyDown = (event: KeyboardEvent) => {
    // Esc inside the open list only closes the list; on the field itself it collapses an empty search.
    if (event.key === 'Escape' && empty && (event.target as Element).closest('[data-slot="popover-content"]') === null) {
      setOpen(false);
    }
  };

  return (
    <>
      <ToolbarIconButton
        look="calendar"
        label={t('physio.appointments_page.search_patients')}
        icon={SearchIcon}
        active={chosen}
        aria-expanded={expanded}
        onClick={() => setOpen(expanded && empty ? false : true)}
      />
      {expanded ? (
        <div ref={wrapper} role="group" aria-label={t('physio.appointments_page.search_patients')} onKeyDown={onKeyDown} className="flex w-64 items-center gap-1 max-md:order-last max-md:w-full max-md:basis-full">
          <Combobox
            width="full"
            defaultOpen={!chosen}
            tinted={chosen}
            options={search.term.trim().length >= 2 ? search.hits : []}
            getKey={(hit) => hit.key}
            value={chosen ? `picked:${search.picked}` : ''}
            valueLabel={search.picked}
            onChange={search.onPick}
            onQueryChange={search.onTerm}
            loading={search.loading}
            renderValue={(hit) => hit.name}
            renderOption={(hit) => <ComboboxOption title={hit.name} meta={hit.kind === 'guest' ? t('physio.appointments_page.walk_in') : hit.phone ? <Ltr>{hit.phone}</Ltr> : hit.phone} />}
            placeholder={t('physio.appointments_page.search_patients')}
            searchPlaceholder={t('physio.appointments_page.name_or_phone')}
            emptyText={search.term.trim().length < 2 ? t('physio.appointments_page.type_at_least_2_characters') : t('physio.appointments_page.no_patients_found')}
            aria-label={t('physio.appointments_page.search_patients')}
          />
          {chosen ? <ToolbarIconButton look="calendar" label={t('physio.appointments_page.clear_patient_filter')} icon={XIcon} onClick={search.onClear} /> : null}
        </div>
      ) : null}
    </>
  );
}

/**
 * The calendar's toolbar. Start: Add Appointment, search, filters, legend. End: previous, next, Today, the period, the view switch.
 * Below md it is four bands (add and tools, the search field, navigation, views); from md the end group wraps beside or under the start.
 */
export function AppointmentsToolbar({
  onAdd,
  onExport,
  exporting = false,
  requests,
  search,
  filters,
  legend,
  onPrevious,
  onNext,
  onToday,
  period,
  busy,
  view,
  onView,
}: {
  onAdd: () => void;
  /** Queues a PDF of the visible day, week or month. */
  onExport?: () => void;
  exporting?: boolean;
  /** Online booking requests; absent while online booking is off. */
  requests?: { waiting: number; onOpen: () => void };
  search: PatientSearch;
  /** The FilterBar (its trigger is the square filter button). */
  filters: ReactNode;
  /** The legend panel's content. */
  legend: ReactNode;
  onPrevious: () => void;
  onNext: () => void;
  onToday: () => void;
  period: { label: string; full: string };
  busy: boolean;
  view: CalendarView;
  onView: (view: CalendarView) => void;
}) {
  const addLock = useWriteLock(true);

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-3">
        <div className="flex min-w-0 flex-wrap items-center gap-2 max-md:w-full">
          <div className="max-md:flex-1 max-md:[&>button]:w-full">
            <UiButton type="button" className={`${TOOLBAR_BUTTON} h-9 gap-1.5 px-4 has-[>svg]:px-4`} onClick={onAdd} {...addLock}>
              <Icon icon={PlusIcon} />
              {t('physio.appointments_page.add_appointment')}
            </UiButton>
          </div>
          {onExport !== undefined ? (
            <UiButton
              type="button"
              variant="outline"
              className={`${TOOLBAR_BUTTON} h-9 gap-1.5 px-3 has-[>svg]:px-3`}
              disabled={exporting}
              onClick={onExport}
            >
              <Icon icon={FileTextIcon} />
              {exporting ? t('physio.appointments_page.exporting_pdf') : t('physio.appointments_page.export_pdf')}
            </UiButton>
          ) : null}
          {requests !== undefined ? (
            <UiButton
              type="button"
              variant="outline"
              className={`${TOOLBAR_BUTTON} h-9 gap-1.5 px-3 has-[>svg]:px-3`}
              aria-label={requests.waiting > 0 ? t('physio.appointments_page.booking_requests_waiting', { count: requests.waiting }) : t('physio.appointments_page.booking_requests')}
              onClick={requests.onOpen}
            >
              <Icon icon={InboxIcon} />
              {t('physio.appointments_page.booking_requests')}
              {requests.waiting > 0 ? <Badge tone="danger">{requests.waiting}</Badge> : null}
            </UiButton>
          ) : null}
          <PatientSearchControl search={search} />
          <div className="lg:[&>div]:gap-2">{filters}</div>
          <Popover
            id="appointments-legend-panel"
            align="end"
            width="sm"
            label={t('physio.appointments_page.view_legends')}
            trigger={<ToolbarIconButton look="calendar" label={t('physio.appointments_page.view_legends')} icon={InfoIcon} />}
          >
            {legend}
          </Popover>
        </div>

        <div className="flex min-w-0 flex-wrap items-center gap-2 max-md:w-full max-md:justify-between">
          <div className="flex items-center gap-1.5">
            <ToolbarIconButton look="calendar-nav" label={t('physio.appointments_page.previous')} icon={ChevronLeftIcon} mirrored onClick={onPrevious} />
            <ToolbarIconButton look="calendar-nav" label={t('physio.appointments_page.next')} icon={ChevronRightIcon} mirrored onClick={onNext} />
            <UiButton type="button" variant="outline" className={`${TOOLBAR_BUTTON} h-9 border-border bg-band px-3 shadow-none hover:bg-muted dark:border-border dark:bg-band dark:hover:bg-muted`} onClick={onToday}>
              {t('physio.appointments_page.today')}
            </UiButton>
          </div>
          <span className="inline-flex min-w-0 items-center gap-2">
            <span className="whitespace-nowrap text-[13px] font-semibold text-foreground" title={period.full} aria-live="polite">{period.label}</span>
            {busy ? <ToolbarSpinner /> : null}
          </span>
          <div className="max-md:basis-full max-md:[&>[role=radiogroup]]:w-full max-md:[&_[role=radio]]:flex-1">
            <SegmentedControl
              variant="track"
              size="compact"
              label={t('physio.appointments_page.calendar_view')}
              value={view}
              onChange={(next) => onView(next as CalendarView)}
              options={[
                { value: 'month', label: t('physio.appointments_page.month') },
                { value: 'week', label: t('physio.appointments_page.week') },
                { value: 'day', label: t('physio.appointments_page.day') },
              ]}
            />
          </div>
        </div>
      </div>
    </div>
  );
}
