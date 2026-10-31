/** @type {import('@fullcalendar/core').Calendar | null} */
let calendar = null;

/** @type {object | null} */
let installedWire = null;

/** @type {object | null} */
let wireEventsBoundFor = null;

/** @type {Promise<object> | null} */
let fullCalendarLibPromise = null;

/** @type {boolean} */
let installInFlight = false;

/** @type {number} */
let installGeneration = 0;

/** Cleanup for the phone-only Month presentation (never owns an event source). */
let disposeMonthAgenda = null;
let disposeWeekAgenda = null;

/**
 * What a drag or resize answers while the page asks "Save anyway?" for a time online booking counts as
 * full (Appointments::CALENDAR_MOVE_NEEDS_CONFIRM). The event stays where it was dropped; the page then
 * saves it or refetches the stored times.
 */
const CALENDAR_MOVE_NEEDS_CONFIRM = 'confirm';

/**
 * Words this script draws itself, in the panel language (Appointments::getCalendarLabels()).
 * English stays as the fallback when the config block is missing.
 */
let calendarLabels = {
    onlineBooked: 'Online booked',
    requestStatus: 'Booking request, waiting for you',
    requestOpen: 'Open the booking requests',
};

/** Last time the tab coming back into view refetched, so quick tab flips do not stack requests. */
let lastVisibleRefetch = 0;
const VISIBLE_REFETCH_MIN_MS = 5000;

function getLib() {
    return window.FullCalendarLib || null;
}

async function loadFullCalendarLib() {
    if (window.FullCalendarLib) {
        return window.FullCalendarLib;
    }

    if (!fullCalendarLibPromise) {
        fullCalendarLibPromise = Promise.all([
            import('@fullcalendar/core'),
            import('@fullcalendar/daygrid'),
            import('@fullcalendar/timegrid'),
            import('@fullcalendar/interaction'),
        ]).then(([core, dayGrid, timeGrid, interaction]) => {
            window.FullCalendarLib = {
                Calendar: core.Calendar,
                dayGridPlugin: dayGrid.default,
                timeGridPlugin: timeGrid.default,
                interactionPlugin: interaction.default,
            };
            window.dispatchEvent(new CustomEvent('fullcalendar-lib-ready'));

            return window.FullCalendarLib;
        });
    }

    return fullCalendarLibPromise;
}

function readConfig() {
    const el = document.getElementById('appt-calendar-config');

    if (!el || !el.textContent) {
        return {};
    }

    try {
        return JSON.parse(el.textContent);
    } catch {
        return {};
    }
}

function destroyCalendar() {
    disposeMonthAgenda?.();
    disposeMonthAgenda = null;
    disposeWeekAgenda?.();
    disposeWeekAgenda = null;

    if (calendar) {
        calendar.destroy();
        calendar = null;
        window.__apptCalendar = null;
    }
}

function isTimeGridView(view) {
    return view === 'week' || view === 'day';
}

/**
 * Shared column header markup for month, week, and day views.
 *
 * @param {{ date: Date, text: string, view: { type: string } }} arg
 * @returns {{ domNodes: HTMLElement[] }}
 */
function renderApptDayHeader(arg) {
    const wrapper = document.createElement('div');
    wrapper.className = 'appt-fc-day-header';

    const viewType = arg.view?.type ?? '';
    const date = arg.date;

    const dayName = document.createElement('span');
    dayName.className = 'appt-fc-day-header__name';

    if (viewType === 'dayGridMonth') {
        dayName.textContent = arg.text.toUpperCase();
        wrapper.appendChild(dayName);

        return { domNodes: [wrapper] };
    }

    // Calendar dates are UTC-coerced wall clocks; read them back in UTC.
    if (viewType === 'timeGridDay') {
        dayName.textContent = date.toLocaleDateString(undefined, { weekday: 'long', timeZone: 'UTC' }).toUpperCase();
    } else {
        dayName.textContent = date.toLocaleDateString(undefined, { weekday: 'short', timeZone: 'UTC' }).toUpperCase();
    }

    const dayDate = document.createElement('span');
    dayDate.className = 'appt-fc-day-header__date';
    dayDate.textContent = date.toLocaleDateString(undefined, {
        timeZone: 'UTC',
        month: 'short',
        day: 'numeric',
    });

    wrapper.append(dayName, dayDate);

    return { domNodes: [wrapper] };
}

function agendaElement(tag, className, text) {
    const el = document.createElement(tag);
    el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
}

// Shared appointment rows keep Month and Week detail actions and labels identical.
function renderAgendaEvent(instance, event) {
    const element = agendaElement;
    const detail = event.extendedProps.detail;
    const pending = Boolean(event.extendedProps.pending_request);
    const item = element('li', 'appt-month-agenda__item');
    const row = element(detail || pending ? 'button' : 'div', 'appt-month-agenda__event');
    if (detail) {
        row.type = 'button';
        row.dataset.apptAgendaKey = String(event.extendedProps.appointment_id);
        row.addEventListener('click', () => {
            window.dispatchEvent(new CustomEvent('open-appointment-detail', { detail }));
        });
    } else if (pending) {
        // A waiting request is not an appointment: the row opens the requests sheet, like the calendar chip.
        row.type = 'button';
        row.classList.add('appt-month-agenda__event--pending');
        row.dataset.apptAgendaKey = `request-${event.extendedProps.request_id}`;
        row.setAttribute('aria-label', `${event.title}, ${calendarLabels.requestStatus}. ${calendarLabels.requestOpen}`);
        row.addEventListener('click', () => {
            window.Livewire?.dispatch('open-booking-requests');
        });
    }
    const agendaTimeText = instance.formatDate(event.start, {
        hour: 'numeric', minute: '2-digit', meridiem: 'short',
    }) + ((detail?.durationMinutes ?? event.extendedProps.duration_minutes) ? ` · ${detail?.durationMinutes ?? event.extendedProps.duration_minutes} min` : '');
    const agendaTimeEl = element('span', 'appt-month-agenda__time', agendaTimeText);
    row.append(
        agendaTimeEl,
        element('span', 'appt-month-agenda__patient', detail?.patientName || event.title || 'Appointment'),
        element('span', 'appt-month-agenda__location', detail?.locationLabel || ''),
        element('span', 'appt-month-agenda__status', pending ? calendarLabels.requestStatus : (detail?.statusLabel || event.extendedProps.status || 'Status unavailable')),
    );
    if (detail?.isOnlineBooked) {
        row.append(element('span', 'appt-month-agenda__continuation appt-month-agenda__badge', calendarLabels.onlineBooked));
    }
    if (event.extendedProps.continues_next_day) {
        row.append(element('span', 'appt-month-agenda__continuation', 'Continues into the next day'));
    }
    item.appendChild(row);
    return item;
}

/**
 * Add a phone Month presentation to the existing calendar. Read getEvents()
 * only: selecting a date, rendering counts and resizing must never refetch.
 * The server clips overnight events to their starting day; retain that grouping.
 */
function installMonthAgenda(instance, mountEl, feedState) {
    const agenda = document.getElementById('appt-month-agenda');

    if (!agenda) {
        return { refresh() {}, selectDate() { return false; }, destroy() {} };
    }

    const phone = window.matchMedia('(max-width: 767px)');
    const card = mountEl.closest('.cal-card');
    // All phone views use the page scroller. Desktop keeps the original
    // parent-sized calendar and its internal time scroller.
    const desktopHeight = 'parent';
    let active = false;
    let selectedDate = '';
    let monthStart = '';
    let anchorDate = '';
    let frame = null;
    let disposed = false;
    let focusHeading = false;

    const dateKey = (date) => formatDropDateTime(date).newDate;
    // The calendar runs on UTC-coerced wall clocks: build keys' dates in UTC too.
    const dateFromKey = (key) => {
        const [year, month, day] = key.split('-').map(Number);
        return new Date(Date.UTC(year, month - 1, day, 12));
    };
    const dateLabel = (key) => instance.formatDate(dateFromKey(key), {
        weekday: 'long', month: 'long', day: 'numeric', year: 'numeric',
    });
    const element = (tag, className, text) => {
        const el = document.createElement(tag);
        el.className = className;
        if (text !== undefined) el.textContent = text;
        return el;
    };

    function render() {
        frame = null;
        if (disposed) return;

        const showAdjacentDates = !phone.matches;
        if (instance.getOption('showNonCurrentDates') !== showAdjacentDates
            || instance.getOption('fixedWeekCount') !== showAdjacentDates) {
            instance.batchRendering(() => {
                instance.setOption('showNonCurrentDates', showAdjacentDates);
                instance.setOption('fixedWeekCount', showAdjacentDates);
            });
        }

        const height = phone.matches ? 'auto' : desktopHeight;
        if (instance.getOption('height') !== height) {
            instance.setOption('height', height);
        }

        const enabled = phone.matches && instance.view.type === 'dayGridMonth';
        if (enabled !== active) {
            active = enabled;
            mountEl.classList.toggle('appt-fc-root--month-agenda', active);
            card?.classList.toggle('appt-month-card', active);
            if (!active) {
                mountEl.querySelectorAll('.appt-month-count').forEach((el) => el.remove());
            }
        }
        agenda.hidden = !active;

        if (!active) {
            mountEl.querySelectorAll('.appt-month-count').forEach((el) => el.remove());
            agenda.replaceChildren();
            return;
        }

        const view = instance.view;
        const rangeStart = dateKey(view.currentStart);
        const rangeEnd = dateKey(view.currentEnd);
        const currentStart = dateKey(view.currentStart);
        const anchor = dateKey(instance.getDate());
        if (monthStart !== currentStart || anchorDate !== anchor || selectedDate < rangeStart || selectedDate >= rangeEnd) {
            monthStart = currentStart;
            anchorDate = anchor;
            selectedDate = anchor >= rangeStart && anchor < rangeEnd ? anchor : currentStart;
        }

        const grouped = new Map();
        if (!feedState.loading && !feedState.failed) {
            instance.getEvents().filter((event) => event.start).sort((a, b) => (
                a.start - b.start || a.title.localeCompare(b.title)
            )).forEach((event) => {
                const key = dateKey(event.start);
                // Lazy fetching can retain other dates; never expose those here.
                if (key < rangeStart || key >= rangeEnd) return;
                if (!grouped.has(key)) grouped.set(key, []);
                grouped.get(key).push(event);
            });
        }

        let gridChanged = false;
        // FullCalendar can reuse a cell when its date becomes an adjacent-month
        // placeholder. Remove our injected button even if data-date was removed.
        mountEl.querySelectorAll('.appt-month-count').forEach((button) => {
            const key = button.dataset.apptDate;
            if (key < rangeStart || key >= rangeEnd) {
                button.remove();
                gridChanged = true;
            }
        });
        mountEl.querySelectorAll('.fc-daygrid-day[data-date]').forEach((cell) => {
            const key = cell.dataset.date;
            const host = cell.querySelector('.fc-daygrid-day-frame');
            if (!host || key < rangeStart || key >= rangeEnd) return;

            let button = host.querySelector('.appt-month-count');
            if (!button) {
                // FullCalendar excludes .fc-more-link from dateClick hit handling.
                // Use that affordance for the count so it cannot also book a visit.
                button = element('button', 'appt-month-count fc-more-link');
                button.type = 'button';
                button.setAttribute('aria-controls', agenda.id);
                button.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    selectedDate = event.currentTarget.dataset.apptDate;
                    focusHeading = true;
                    refresh();
                });
                host.appendChild(button);
                gridChanged = true;
            }
            button.dataset.apptDate = key;
            const count = (grouped.get(key) || []).length;
            const unavailable = feedState.loading || feedState.failed;
            button.replaceChildren(
                element('span', 'appt-month-count__date', String(dateFromKey(key).getUTCDate())),
                element('span', 'appt-month-count__value', unavailable ? '—' : String(count)),
                element('span', 'appt-month-count__label', 'appts'),
            );
            button.setAttribute('aria-label', unavailable
                ? `Show agenda for ${dateLabel(key)}; appointments ${feedState.loading ? 'loading' : 'unavailable'}`
                : `${count} ${count === 1 ? 'appointment' : 'appointments'} on ${dateLabel(key)}. Show agenda`);
            button.setAttribute('aria-pressed', String(key === selectedDate));
        });
        // The extra count row changes day-cell height outside FullCalendar's
        // virtual DOM. Recompute hit positions before native dateClick runs.
        if (gridChanged) instance.updateSize();

        const activeKey = agenda.contains(document.activeElement)
            ? document.activeElement.dataset.apptAgendaKey : null;
        const heading = element('h2', 'appt-month-agenda__title', dateLabel(selectedDate));
        heading.id = 'appt-month-agenda-title';
        heading.tabIndex = -1;
        const header = element('div', 'appt-month-agenda__header');
        header.append(heading);

        const events = grouped.get(selectedDate) || [];
        const message = element('p', 'appt-month-agenda__message', feedState.loading
            ? 'Loading appointments…'
            : feedState.failed ? 'Appointments could not be loaded. Change a filter or reload to try again.'
                : events.length ? `${events.length} ${events.length === 1 ? 'appointment' : 'appointments'}`
                    : 'No appointments for this day with the current filters.');
        message.setAttribute('role', 'status');
        agenda.setAttribute('aria-busy', String(feedState.loading));
        const list = element('ul', 'appt-month-agenda__list');
        events.forEach((event) => {
            list.appendChild(renderAgendaEvent(instance, event));
        });
        agenda.replaceChildren(header, message, list);
        if (focusHeading) {
            focusHeading = false;
            heading.focus({ preventScroll: true });
            heading.scrollIntoView({ block: 'nearest' });
        } else if (activeKey) {
            const replacement = [...agenda.querySelectorAll('[data-appt-agenda-key]')]
                .find((el) => el.dataset.apptAgendaKey === activeKey);
            (replacement || heading).focus({ preventScroll: true });
        }
    }

    function refresh() {
        if (!disposed && frame === null) frame = requestAnimationFrame(render);
    }

    phone.addEventListener('change', refresh);
    refresh();

    return {
        refresh,
        selectDate(key) {
            if (!phone.matches || instance.view.type !== 'dayGridMonth') return false;
            if (key < dateKey(instance.view.currentStart) || key >= dateKey(instance.view.currentEnd)) return true;
            selectedDate = key;
            focusHeading = true;
            refresh();
            return true;
        },
        destroy() {
            disposed = true;
            if (frame !== null) cancelAnimationFrame(frame);
            phone.removeEventListener('change', refresh);
            mountEl.querySelectorAll('.appt-month-count').forEach((el) => el.remove());
            mountEl.classList.remove('appt-fc-root--month-agenda');
            card?.classList.remove('appt-month-card');
            agenda.hidden = true;
            agenda.replaceChildren();
        },
    };
}

/** Phone-only alternate presentation of the current FullCalendar week cache. */
function installWeekAgenda(instance, mountEl, feedState) {
    const controls = document.getElementById('appt-week-presentation');
    const agenda = document.getElementById('appt-week-agenda');
    if (!controls || !agenda) return { refresh() {}, destroy() {} };

    const compactViewport = window.matchMedia('(max-width: 1023px)');
    let layout = 'agenda';
    let frame = null;
    let disposed = false;
    const element = agendaElement;
    const dateKey = (date) => formatDropDateTime(date).newDate;

    function render() {
        frame = null;
        if (disposed) return;
        const enabled = compactViewport.matches && instance.view.type === 'timeGridWeek';
        const showAgenda = enabled && layout === 'agenda';
        const wasHidden = mountEl.classList.contains('appt-fc-root--week-agenda');
        controls.hidden = !enabled;
        agenda.hidden = !showAgenda;
        mountEl.classList.toggle('appt-fc-root--week-agenda', showAgenda);
        if (wasHidden && !showAgenda) instance.updateSize();
        controls.querySelectorAll('[data-week-layout]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.weekLayout === layout));
        });
        controls.querySelector('[data-week-hint]').textContent = layout === 'agenda'
            ? 'Appointments grouped by day. Tap an appointment for details.'
            : 'Swipe sideways to see all days. Tap an appointment for details.';
        if (!showAgenda) return;

        const activeKey = agenda.contains(document.activeElement)
            ? document.activeElement.dataset.apptAgendaKey : null;
        agenda.setAttribute('aria-busy', String(feedState.loading));
        if (feedState.loading || feedState.failed) {
            const message = element('p', 'appt-month-agenda__message', feedState.loading
                ? 'Loading appointments…'
                : 'Appointments could not be loaded. Change a filter or reload to try again.');
            message.setAttribute('role', 'status');
            agenda.replaceChildren(message);
            return;
        }

        const start = instance.view.activeStart;
        const end = instance.view.activeEnd;
        const grouped = new Map();
        instance.getEvents().filter((event) => event.start && event.start >= start && event.start < end)
            .sort((a, b) => a.start - b.start || a.title.localeCompare(b.title))
            .forEach((event) => {
                const key = dateKey(event.start);
                if (!grouped.has(key)) grouped.set(key, []);
                grouped.get(key).push(event);
            });
        const days = [];
        // UTC-coerced dates have no DST, so day steps stay exact.
        for (const day = new Date(start); day < end; day.setUTCDate(day.getUTCDate() + 1)) {
            const key = dateKey(day);
            const events = grouped.get(key) || [];
            const section = element('section', 'appt-week-agenda__day');
            const heading = element('h2', 'appt-month-agenda__title', instance.formatDate(day, {
                weekday: 'long', month: 'short', day: 'numeric',
            }));
            heading.id = `appt-week-day-${key}`;
            section.setAttribute('aria-labelledby', heading.id);
            const header = element('div', 'appt-week-agenda__header');
            header.append(heading, element('span', 'appt-week-agenda__count', `${events.length} ${events.length === 1 ? 'appointment' : 'appointments'}`));
            section.appendChild(header);
            if (events.length) {
                const list = element('ul', 'appt-month-agenda__list');
                events.forEach((event) => list.appendChild(renderAgendaEvent(instance, event)));
                section.appendChild(list);
            } else {
                section.appendChild(element('p', 'appt-week-agenda__empty', 'No appointments with the current filters.'));
            }
            days.push(section);
        }
        agenda.replaceChildren(...days);
        if (activeKey) {
            const replacement = [...agenda.querySelectorAll('[data-appt-agenda-key]')]
                .find((el) => el.dataset.apptAgendaKey === activeKey);
            if (replacement) replacement.focus({ preventScroll: true });
            else controls.querySelector('[data-week-layout="agenda"]').focus({ preventScroll: true });
        }
    }
    function refresh() {
        if (!disposed && frame === null) frame = requestAnimationFrame(render);
    }
    function changeLayout(event) {
        const button = event.target.closest('[data-week-layout]');
        if (!button || !controls.contains(button)) return;
        layout = button.dataset.weekLayout;
        refresh();
    }
    controls.addEventListener('click', changeLayout);
    compactViewport.addEventListener('change', refresh);
    refresh();
    return {
        refresh,
        destroy() {
            disposed = true;
            if (frame !== null) cancelAnimationFrame(frame);
            compactViewport.removeEventListener('change', refresh);
            controls.removeEventListener('click', changeLayout);
            mountEl.classList.remove('appt-fc-root--week-agenda');
            controls.hidden = true;
            agenda.hidden = true;
            agenda.replaceChildren();
        },
    };
}

/**
 * @param {object} $wire Livewire component proxy from @script or Livewire.find()
 */
async function buildCalendar($wire, generation) {
    const lib = await loadFullCalendarLib();

    if (generation !== installGeneration) {
        return;
    }

    const config = readConfig();
    calendarLabels = { ...calendarLabels, ...(config.labels || {}) };
    const view = config.calendarView || 'day';
    const nowIndicatorClock = practiceNowClock(config.now);
    const isTimeGrid = isTimeGridView(view);
    const mountEl = document.getElementById('appt-fullcalendar');

    if (!mountEl) {
        return;
    }

    destroyCalendar();

    // The week and day badge is CSS content; its words follow the panel language.
    mountEl.style.setProperty('--appt-online-label', JSON.stringify(calendarLabels.onlineBooked));

    const feedState = { loading: false, failed: false };
    let monthAgenda = null;
    let weekAgenda = null;
    const refreshAgendas = () => { monthAgenda?.refresh(); weekAgenda?.refresh(); };

    calendar = new lib.Calendar(mountEl, {
        plugins: [lib.dayGridPlugin, lib.timeGridPlugin, lib.interactionPlugin],
        initialView: config.initialView || 'timeGridDay',
        initialDate: config.initialDate || undefined,
        // 'UTC' is a wall-clock coercion: the server sends offset-less stored
        // wall clocks, so the grid shows exactly what the detail modal shows,
        // whatever zone the browser is in.
        timeZone: 'UTC',
        now: nowIndicatorClock,
        headerToolbar: false,
        firstDay: 0,
        showNonCurrentDates: !window.matchMedia('(max-width: 767px)').matches,
        fixedWeekCount: !window.matchMedia('(max-width: 767px)').matches,
        nowIndicator: true,
        allDaySlot: false,
        dayHeaderContent: renderApptDayHeader,
        height: window.matchMedia('(max-width: 767px)').matches ? 'auto' : 'parent',
        expandRows: !isTimeGrid,
        slotEventOverlap: true,
        slotMinTime: '06:00:00',
        slotMaxTime: '24:00:00',
        scrollTime: '08:00:00',
        eventTimeFormat: {
            hour: 'numeric',
            minute: '2-digit',
            omitZeroMinute: true,
            meridiem: 'short',
        },
        slotLabelFormat: {
            hour: 'numeric',
            minute: '2-digit',
            omitZeroMinute: true,
            meridiem: 'short',
        },
        eventBackgroundColor: 'transparent',
        eventBorderColor: 'transparent',
        eventTextColor: 'inherit',
        dayMaxEvents: window.matchMedia('(max-width: 480px)').matches ? 1 : 3,
        editable: true,
        eventStartEditable: true,
        eventDurationEditable: true,
        eventAllow: () => true,
        events: (info) => $wire.getCalendarEvents(info.startStr, info.endStr),
        eventsSet: () => refreshAgendas(),
        datesSet: () => refreshAgendas(),
        // FullCalendar can replace the day cells during view/size changes.
        // Reinstall the phone date buttons after those cells actually mount.
        dayCellDidMount: () => refreshAgendas(),
        loading: (loading) => {
            feedState.loading = loading;
            if (loading) feedState.failed = false;
            refreshAgendas();
        },
        eventSourceFailure: () => {
            feedState.failed = true;
            refreshAgendas();
        },
        dateClick: (info) => {
            const dateStr = info.dateStr.slice(0, 10);
            if (monthAgenda?.selectDate(dateStr)) return;

            window.dispatchEvent(new CustomEvent('open-appointment-modal', {
                detail: { date: dateStr },
            }));
        },
        eventDidMount: (info) => {
            const detail = info.event.extendedProps.detail;
            const timeLabel = detail?.timeLabel;

            // A waiting request says what it is: not an appointment, and a click opens the sheet.
            if (info.event.extendedProps.pending_request) {
                const label = `${info.event.title}, ${calendarLabels.requestStatus}. ${calendarLabels.requestOpen}`;
                info.el.title = label;
                info.el.setAttribute('aria-label', label);

                return;
            }

            // The badge is CSS and may be cut in a narrow column, so the full "Online booked" lives here too.
            const parts = [timeLabel, info.event.title, detail?.isOnlineBooked ? calendarLabels.onlineBooked : null].filter(Boolean);
            if (timeLabel || detail?.isOnlineBooked) {
                info.el.title = parts.join(', ');
            }
            if (detail?.isOnlineBooked) {
                info.el.setAttribute('aria-label', parts.join(', '));
            }
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();

            // A pending booking request is not an appointment: open the requests sheet instead.
            if (info.event.extendedProps.pending_request) {
                window.Livewire?.dispatch('open-booking-requests');

                return;
            }

            const detail = info.event.extendedProps.detail;

            if (!detail) {
                return;
            }

            window.dispatchEvent(new CustomEvent('open-appointment-detail', { detail }));
        },
        eventDrop: (info) => {
            const id = info.event.extendedProps.appointment_id;
            const start = resolveEventStartAfterChange(info);

            if (!id || !start) {
                info.revert();

                return;
            }

            const { newDate, newTime } = formatDropDateTime(start);

            $wire.rescheduleFromCalendar(id, newDate, newTime).then((ok) => {
                if (ok === CALENDAR_MOVE_NEEDS_CONFIRM) {
                    return;
                }

                if (ok === false) {
                    info.revert();

                    return;
                }

                refetchEvents();
            });
        },
        eventResize: (info) => {
            const id = info.event.extendedProps.appointment_id;
            const start = resolveEventStartAfterChange(info);
            const end = info.event.end;
            const props = info.event.extendedProps ?? {};

            if (!id || !start || !end) {
                info.revert();

                return;
            }

            let newDuration = Math.round((end - start) / 60000);

            if (props.continues_next_day && props.duration_minutes) {
                const oldEnd = info.oldEvent?.end;

                if (oldEnd) {
                    const endDeltaMinutes = Math.round((end - oldEnd) / 60000);
                    newDuration = Math.max(1, Number(props.duration_minutes) + endDeltaMinutes);
                } else {
                    newDuration = Number(props.duration_minutes);
                }
            }

            if (newDuration < 1) {
                info.revert();

                return;
            }

            const { newDate, newTime } = formatDropDateTime(start);

            $wire.resizeFromCalendar(id, newDate, newTime, newDuration).then((ok) => {
                if (ok === CALENDAR_MOVE_NEEDS_CONFIRM) {
                    return;
                }

                if (ok === false) {
                    info.revert();

                    return;
                }

                refetchEvents();
            });
        },
    });

    monthAgenda = installMonthAgenda(calendar, mountEl, feedState);
    disposeMonthAgenda = () => monthAgenda.destroy();
    weekAgenda = installWeekAgenda(calendar, mountEl, feedState);
    disposeWeekAgenda = () => weekAgenda.destroy();
    calendar.render();

    if (generation !== installGeneration) {
        destroyCalendar();

        return;
    }

    window.__apptCalendar = calendar;
    window.dispatchEvent(new CustomEvent('appt-calendar-ready'));
}

function refetchEvents() {
    if (calendar) {
        calendar.refetchEvents();
    }
}

/**
 * Back on the tab after a while: read the events again. A request or a direct booking made in another
 * tab (or on the patient's phone) would otherwise wait for the next requests poll, or a reload, before
 * it shows on the calendar.
 */
function onCalendarVisibilityChange() {
    if (document.hidden || !calendar) {
        return;
    }

    const now = Date.now();
    if (now - lastVisibleRefetch < VISIBLE_REFETCH_MIN_MS) {
        return;
    }

    lastVisibleRefetch = now;
    refetchEvents();
}

/**
 * Month view drops only change the day — preserve the original clock time.
 *
 * @param {import('@fullcalendar/core').EventDropArg | import('@fullcalendar/core').EventResizeDoneArg} info
 * @returns {Date | null}
 */
function resolveEventStartAfterChange(info) {
    const start = info.event.start;

    if (!start) {
        return null;
    }

    const oldStart = info.oldEvent?.start;
    const viewType = info.view?.type ?? calendar?.view?.type;

    if (viewType === 'dayGridMonth' && oldStart) {
        const adjusted = new Date(start);
        adjusted.setUTCHours(oldStart.getUTCHours(), oldStart.getUTCMinutes(), 0, 0);

        return adjusted;
    }

    return start;
}

/**
 * Dates are UTC-coerced wall clocks, so the UTC fields ARE the appointment's
 * stored wall clock — never the browser's local clock.
 *
 * @param {Date} start
 * @returns {{ newDate: string, newTime: string }}
 */
function formatDropDateTime(start) {
    const newDate = `${start.getUTCFullYear()}-${String(start.getUTCMonth() + 1).padStart(2, '0')}-${String(start.getUTCDate()).padStart(2, '0')}`;
    const newTime = `${String(start.getUTCHours()).padStart(2, '0')}:${String(start.getUTCMinutes()).padStart(2, '0')}`;

    return { newDate, newTime };
}

/**
 * Practice-zone "now" for the now-indicator. The server sends an offset-less
 * wall clock; it keeps ticking from the moment the calendar was built.
 *
 * @param {string | undefined} serverNow
 * @returns {(() => Date) | undefined}
 */
function practiceNowClock(serverNow) {
    const serverNowMs = serverNow ? Date.parse(`${serverNow}Z`) : Number.NaN;

    if (Number.isNaN(serverNowMs)) {
        return undefined;
    }

    const builtAt = Date.now();

    return () => new Date(serverNowMs + (Date.now() - builtAt));
}

function syncNavigation(payload) {
    if (!calendar || !payload) {
        return;
    }

    if (payload.date) {
        calendar.gotoDate(payload.date);
    }

    if (payload.view) {
        calendar.changeView(payload.view);
    }
}

async function initCalendar($wire) {
    const generation = ++installGeneration;

    if (!document.getElementById('appt-fullcalendar')) {
        return;
    }

    window.dispatchEvent(new CustomEvent('appt-calendar-booting'));

    await buildCalendar($wire, generation);
}

function bindWireEvents($wire) {
    // Mid-navigate body swaps can surface a proxy before Livewire wires `.on`.
    if (! $wire || typeof $wire.on !== 'function') {
        return;
    }

    if (wireEventsBoundFor === $wire) {
        return;
    }

    wireEventsBoundFor = $wire;

    $wire.on('appointments-updated', () => {
        setTimeout(refetchEvents, 30);
    });

    $wire.on('appointments-calendar-sync', (...args) => {
        let payload = args[0];

        if (payload && payload.detail) {
            payload = payload.detail;
        }

        if (Array.isArray(payload)) {
            payload = payload[0] || {};
        }

        setTimeout(() => {
            syncNavigation(payload || {});
        }, 30);
    });
}

function findAppointmentsWire() {
    const mountEl = document.getElementById('appt-fullcalendar');

    if (!mountEl) {
        return null;
    }

    const componentEl = mountEl.closest('[wire\\:id]');

    if (!componentEl) {
        return null;
    }

    const wireId = componentEl.getAttribute('wire:id');

    if (!wireId || !window.Livewire) {
        return null;
    }

    const component = window.Livewire.find(wireId);

    return component ? component.$wire : null;
}

/**
 * Full calendar install — survives Filament SPA partial @script delivery.
 *
 * @param {object} $wire Livewire proxy from @script or Livewire.find()
 */
function apptCalendarInstall($wire) {
    if (!$wire || !document.getElementById('appt-fullcalendar')) {
        return;
    }

    // Prefer a fully wired component when the Vite chunk re-runs mid-swap.
    if (typeof $wire.on !== 'function') {
        const resolved = findAppointmentsWire();
        if (resolved && typeof resolved.on === 'function') {
            $wire = resolved;
        } else {
            window.__apptCalendarPendingWire = $wire;
            return;
        }
    }

    bindCalendarNavHandlers();

    if (installedWire === $wire && calendar) {
        return;
    }

    if (installInFlight && installedWire === $wire) {
        return;
    }

    installedWire = $wire;
    installInFlight = true;
    window.__apptCalendarBoot = () => initCalendar($wire);

    bindWireEvents($wire);
    initCalendar($wire).finally(() => {
        if (installedWire === $wire) {
            installInFlight = false;
        }
    });
}

function drainPendingWire() {
    const pending = window.__apptCalendarPendingWire;

    if (!pending) {
        return;
    }

    window.__apptCalendarPendingWire = null;
    apptCalendarInstall(pending);
}

window.__apptCalendarInstall = function ($wire) {
    if (window.__apptCalendarModuleReady) {
        apptCalendarInstall($wire);
    } else {
        window.__apptCalendarPendingWire = $wire;
    }
};

window.__apptCalendarBoot = () => {
    const $wire = findAppointmentsWire();

    if ($wire) {
        initCalendar($wire);
    }
};

function onAppointmentsNavigated() {
    if (!document.getElementById('appt-fullcalendar')) {
        return;
    }

    const $wire = findAppointmentsWire();

    if (!$wire) {
        return;
    }

    if (typeof window.__apptCalendarInstall === 'function') {
        window.__apptCalendarInstall($wire);
    }
}

function bindCalendarNavHandlers() {
    if (window.__physioCalendarInit) {
        return;
    }

    window.__physioCalendarInit = true;
    document.addEventListener('livewire:navigated', onAppointmentsNavigated);
    document.addEventListener('livewire:navigating', onAppointmentsNavigating);
    document.addEventListener('visibilitychange', onCalendarVisibilityChange);
}

function unbindCalendarNavHandlers() {
    document.removeEventListener('livewire:navigated', onAppointmentsNavigated);
    document.removeEventListener('livewire:navigating', onAppointmentsNavigating);
    document.removeEventListener('visibilitychange', onCalendarVisibilityChange);
    window.__physioCalendarInit = false;
}

function onAppointmentsNavigating() {
    installGeneration += 1;
    installInFlight = false;
    destroyCalendar();
    installedWire = null;
    wireEventsBoundFor = null;
    unbindCalendarNavHandlers();
}

bindCalendarNavHandlers();

window.__apptCalendarModuleReady = true;

const bootWhenLivewireReady = () => {
    if (! document.getElementById('appt-fullcalendar')) {
        drainPendingWire();

        return;
    }

    const $wire = findAppointmentsWire();

    if ($wire && typeof $wire.on === 'function') {
        window.__apptCalendarInstall($wire);
    } else if (window.__apptCalendarPendingWire) {
        drainPendingWire();
    }
};

if (window.Livewire) {
    bootWhenLivewireReady();
} else {
    document.addEventListener('livewire:init', bootWhenLivewireReady, { once: true });
}
