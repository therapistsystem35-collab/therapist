import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';

window.FullCalendarLib = {
    Calendar,
    dayGridPlugin,
    timeGridPlugin,
    interactionPlugin,
};

window.dispatchEvent(new CustomEvent('fullcalendar-lib-ready'));

/** @type {import('@fullcalendar/core').Calendar | null} */
let calendar = null;

/** @type {object | null} */
let installedWire = null;

function getLib() {
    return window.FullCalendarLib || null;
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

    if (viewType === 'timeGridDay') {
        dayName.textContent = date.toLocaleDateString(undefined, { weekday: 'long' }).toUpperCase();
    } else {
        dayName.textContent = date.toLocaleDateString(undefined, { weekday: 'short' }).toUpperCase();
    }

    const dayDate = document.createElement('span');
    dayDate.className = 'appt-fc-day-header__date';
    dayDate.textContent = date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

    wrapper.append(dayName, dayDate);

    return { domNodes: [wrapper] };
}

function computeTimeGridHeight() {
    const card = document.querySelector('.appointments-page .cal-card');
    const root = document.getElementById('appt-fullcalendar');

    if (!card || !root) {
        return 520;
    }

    const toolbar = card.querySelector('.cal-toolbar-sticky');
    const toolbarH = toolbar ? toolbar.offsetHeight : 0;
    const top = card.getBoundingClientRect().top;
    const available = window.innerHeight - top - 24;

    return Math.max(520, available - toolbarH);
}

function applyScrollMode(view) {
    const isTimeGrid = isTimeGridView(view);
    const root = document.getElementById('appt-fullcalendar');

    if (!root) {
        return;
    }

    if (!isTimeGrid) {
        root.style.height = '';

        if (calendar) {
            calendar.setOption('height', 'auto');
            calendar.setOption('expandRows', true);
            calendar.updateSize();
        }

        return;
    }

    const height = computeTimeGridHeight();
    root.style.height = `${height}px`;

    if (calendar) {
        calendar.setOption('height', height);
        calendar.setOption('expandRows', false);
        calendar.updateSize();
    }
}

function refreshTimeGridLayout(view) {
    applyScrollMode(view);
    requestAnimationFrame(() => {
        applyScrollMode(view);

        if (calendar) {
            calendar.updateSize();
        }
    });
}

function scheduleLayoutRefresh(view) {
    refreshTimeGridLayout(view);
    setTimeout(() => refreshTimeGridLayout(view), 50);
    setTimeout(() => refreshTimeGridLayout(view), 250);
}

window.__apptApplyScrollMode = applyScrollMode;

if (!window.__apptResizeBound) {
    window.__apptResizeBound = true;
    let resizeRaf = null;

    window.addEventListener('resize', () => {
        if (resizeRaf !== null) {
            return;
        }

        resizeRaf = requestAnimationFrame(() => {
            resizeRaf = null;

            if (!document.getElementById('appt-fullcalendar')) {
                return;
            }

            let view = 'day';
            const configEl = document.getElementById('appt-calendar-config');

            if (configEl && configEl.textContent) {
                try {
                    const cfg = JSON.parse(configEl.textContent);

                    if (cfg && cfg.calendarView) {
                        view = cfg.calendarView;
                    }
                } catch {
                    // keep default view
                }
            }

            if (typeof window.__apptApplyScrollMode === 'function') {
                window.__apptApplyScrollMode(view);
            }
        });
    });
}

/**
 * @param {object} $wire Livewire component proxy from @script or Livewire.find()
 */
function buildCalendar($wire) {
    const lib = getLib();

    if (!lib) {
        return;
    }

    const config = readConfig();
    const view = config.calendarView || 'day';
    const isTimeGrid = isTimeGridView(view);
    const mountEl = document.getElementById('appt-fullcalendar');

    if (!mountEl) {
        return;
    }

    destroyCalendar();

    const fcHeight = isTimeGrid ? computeTimeGridHeight() : 'auto';

    if (isTimeGrid) {
        mountEl.style.height = `${fcHeight}px`;
    } else {
        mountEl.style.height = '';
    }

    calendar = new lib.Calendar(mountEl, {
        plugins: [lib.dayGridPlugin, lib.timeGridPlugin, lib.interactionPlugin],
        initialView: config.initialView || 'timeGridDay',
        initialDate: config.initialDate || undefined,
        headerToolbar: false,
        firstDay: 0,
        nowIndicator: true,
        allDaySlot: false,
        dayHeaderContent: renderApptDayHeader,
        height: fcHeight,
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
        dateClick: (info) => {
            const dateStr = info.dateStr.slice(0, 10);

            $wire.openSlideoverForDate(dateStr).then(() => {
                window.dispatchEvent(new CustomEvent('open-appointment-modal'));
            });
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            const appointmentId = info.event.extendedProps.appointment_id;

            if (!appointmentId) {
                return;
            }

            $wire.openDetail(appointmentId).then(() => {
                window.dispatchEvent(new CustomEvent('open-appointment-detail'));
            });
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
                if (ok === false) {
                    info.revert();

                    return;
                }

                refetchEvents();
            });
        },
    });

    calendar.render();
    window.__apptCalendar = calendar;
    scheduleLayoutRefresh(view);
}

function refetchEvents() {
    if (calendar) {
        calendar.refetchEvents();
    }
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
        adjusted.setHours(oldStart.getHours(), oldStart.getMinutes(), 0, 0);

        return adjusted;
    }

    return start;
}

/**
 * @param {Date} start
 * @returns {{ newDate: string, newTime: string }}
 */
function formatDropDateTime(start) {
    const newDate = `${start.getFullYear()}-${String(start.getMonth() + 1).padStart(2, '0')}-${String(start.getDate()).padStart(2, '0')}`;
    const newTime = `${String(start.getHours()).padStart(2, '0')}:${String(start.getMinutes()).padStart(2, '0')}`;

    return { newDate, newTime };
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
        const viewMap = {
            dayGridMonth: 'month',
            timeGridWeek: 'week',
            timeGridDay: 'day',
        };
        applyScrollMode(viewMap[payload.view] || 'day');
    }
}

function initCalendar($wire) {
    if (!document.getElementById('appt-fullcalendar')) {
        return;
    }

    function boot() {
        if (!document.getElementById('appt-fullcalendar')) {
            return false;
        }

        if (getLib()) {
            buildCalendar($wire);

            return true;
        }

        return false;
    }

    if (boot()) {
        scheduleLayoutRefresh(readConfig().calendarView || 'day');

        return;
    }

    const onLibReady = () => {
        boot();
    };

    window.addEventListener('fullcalendar-lib-ready', onLibReady);

    let attempts = 0;
    const poll = setInterval(() => {
        if (boot()) {
            clearInterval(poll);
            window.removeEventListener('fullcalendar-lib-ready', onLibReady);
            scheduleLayoutRefresh(readConfig().calendarView || 'day');
        } else if (++attempts >= 100) {
            clearInterval(poll);
            window.removeEventListener('fullcalendar-lib-ready', onLibReady);
        }
    }, 50);
}

function bindWireEvents($wire) {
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
window.__apptCalendarInstall = function apptCalendarInstall($wire) {
    if (!$wire || !document.getElementById('appt-fullcalendar')) {
        return;
    }

    if (installedWire === $wire && window.__apptCalendar) {
        return;
    }

    installedWire = $wire;
    window.__apptCalendarBoot = () => initCalendar($wire);

    bindWireEvents($wire);
    initCalendar($wire);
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

if (!window.__apptNavHandlerBound) {
    window.__apptNavHandlerBound = true;
    document.addEventListener('livewire:navigated', onAppointmentsNavigated);
}

if (document.getElementById('appt-fullcalendar')) {
    const $wire = findAppointmentsWire();

    if ($wire && typeof window.__apptCalendarInstall === 'function') {
        window.__apptCalendarInstall($wire);
    }
}
