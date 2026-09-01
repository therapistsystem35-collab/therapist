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

/**
 * @param {object} $wire Livewire component proxy from @script or Livewire.find()
 */
async function buildCalendar($wire, generation) {
    const lib = await loadFullCalendarLib();

    if (generation !== installGeneration) {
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

    calendar = new lib.Calendar(mountEl, {
        plugins: [lib.dayGridPlugin, lib.timeGridPlugin, lib.interactionPlugin],
        initialView: config.initialView || 'timeGridDay',
        initialDate: config.initialDate || undefined,
        headerToolbar: false,
        firstDay: 0,
        nowIndicator: true,
        allDaySlot: false,
        dayHeaderContent: renderApptDayHeader,
        height: 'parent',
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

            window.dispatchEvent(new CustomEvent('open-appointment-modal', {
                detail: { date: dateStr },
            }));
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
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
}

function unbindCalendarNavHandlers() {
    document.removeEventListener('livewire:navigated', onAppointmentsNavigated);
    document.removeEventListener('livewire:navigating', onAppointmentsNavigating);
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
drainPendingWire();

if (document.getElementById('appt-fullcalendar')) {
    const $wire = findAppointmentsWire();

    if ($wire) {
        window.__apptCalendarInstall($wire);
    } else if (window.__apptCalendarPendingWire) {
        drainPendingWire();
    }
}
