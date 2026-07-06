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

if (document.getElementById('appt-fullcalendar') && typeof window.__apptCalendarBoot === 'function') {
    window.__apptCalendarBoot();
}
