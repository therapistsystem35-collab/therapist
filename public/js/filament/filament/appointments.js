(function () {
    function initAppointmentsPage() {
        if (typeof FullCalendar === 'undefined') {
            return;
        }

        var calendarEl = document.getElementById('calendar');
        if (!calendarEl) {
            return;
        }

        var today = new Date();
        var labels = {
            firstvisit: 'First Visit',
            followup: 'Follow-up',
            rehab: 'Rehabilitation',
            cancelled: 'Cancelled',
        };

        function toDateString(date) {
            return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
        }

        function toDateTimeString(date) {
            return toDateString(date) + 'T' + String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0') + ':00';
        }

        function buildSampleEvent(patient, dayOffset, hour, minute, sessionType, notes) {
            var start = new Date(today);
            start.setDate(today.getDate() + dayOffset);
            start.setHours(hour, minute, 0, 0);

            var end = new Date(start.getTime() + (45 * 60 * 1000));

            return {
                title: patient,
                start: toDateTimeString(start),
                end: toDateTimeString(end),
                classNames: ['session-' + sessionType],
                extendedProps: {
                    patientName: patient,
                    sessionType: labels[sessionType],
                    notes: notes,
                },
            };
        }

        var sampleEvents = [
            buildSampleEvent('John Anderson', 0, 9, 0, 'firstvisit', 'Pain improving'),
            buildSampleEvent('Sarah Ahmed', 0, 11, 30, 'followup', 'Mobility work'),
            buildSampleEvent('Michael Brown', 1, 14, 0, 'rehab', 'Shoulder rehab'),
            buildSampleEvent('Emily Carter', 3, 10, 15, 'followup', 'Progress review'),
        ];

        var addModal = document.getElementById('appointment-modal');
        var detailsModal = document.getElementById('details-modal');
        var form = document.getElementById('appointment-form');
        var addBtn = document.getElementById('add-appointment-btn');
        var cancelBtn = document.getElementById('modal-cancel');
        var tooltip = document.getElementById('event-tooltip');
        var filterSession = document.getElementById('filter-session');
        var searchPatientInput = document.getElementById('search-patient');
        var sessionsThisWeekValue = document.getElementById('sessions-this-week');
        var patientsCountValue = document.getElementById('patients-count');
        var cancelledCountValue = document.getElementById('cancelled-count');
        var currentDetailsEvent = null;
        var calendar = null;

        function normalizeSessionType(value) {
            var normalized = String(value || '').toLowerCase().replace(/[^a-z]/g, '');

            if (normalized === 'rehabilitation') {
                return 'rehab';
            }

            if (normalized === 'followup') {
                return 'followup';
            }

            if (normalized === 'firstvisit') {
                return 'firstvisit';
            }

            if (normalized === 'cancelled') {
                return 'cancelled';
            }

            return normalized || 'followup';
        }

        function getPatientName(event) {
            return event.extendedProps.patientName || event.title || '';
        }

        function getSessionTypeKey(event) {
            return normalizeSessionType(event.extendedProps.sessionType);
        }

        function getSessionLabel(event) {
            var typeKey = getSessionTypeKey(event);
            return labels[typeKey] || event.extendedProps.sessionType || 'Session';
        }

        function getEventNotes(event) {
            return event.extendedProps.notes || '';
        }

        function truncate(text, length) {
            if (!text || text.length <= length) {
                return text || '';
            }

            return text.slice(0, length) + '...';
        }

        function getEventStatus(event) {
            var now = new Date();
            var start = event.start;
            var end = event.end || start;

            if (!start) {
                return 'upcoming';
            }

            if (end && end < now) {
                return 'completed';
            }

            if (start <= now && (!end || end >= now)) {
                return 'current';
            }

            return 'upcoming';
        }

        function applyEventStatusClasses(element, event) {
            element.classList.remove('event-status-completed', 'event-status-current', 'event-status-upcoming');
            element.classList.add('event-status-' + getEventStatus(event));
        }

        function renderDayHeader(arg) {
            var wrapper = document.createElement('div');
            wrapper.className = 'calendar-day-header';

            var dayName = document.createElement('span');
            dayName.className = 'calendar-day-name';
            dayName.textContent = arg.text.split(' ')[0];

            var dayDate = document.createElement('span');
            dayDate.className = 'calendar-day-date';
            dayDate.textContent = arg.date.toLocaleDateString([], {
                month: 'short',
                day: 'numeric',
            });

            wrapper.append(dayName, dayDate);

            return { domNodes: [wrapper] };
        }

        function startOfWeek(date) {
            var result = new Date(date);
            result.setHours(0, 0, 0, 0);
            result.setDate(result.getDate() - result.getDay());
            return result;
        }

        function endOfWeek(date) {
            var result = startOfWeek(date);
            result.setDate(result.getDate() + 7);
            return result;
        }

        function eventMatchesFilters(event) {
            var selectedType = filterSession.value;
            var searchTerm = searchPatientInput.value.trim().toLowerCase();
            var patientName = getPatientName(event).toLowerCase();
            var eventType = getSessionTypeKey(event);
            var matchesType = !selectedType || selectedType === eventType;
            var matchesSearch = !searchTerm || patientName.indexOf(searchTerm) !== -1;

            return matchesType && matchesSearch;
        }

        function getFilteredEvents() {
            return calendar.getEvents().filter(function (event) {
                return eventMatchesFilters(event);
            });
        }

        function setTooltipContent(patient, session, notes) {
            tooltip.replaceChildren();

            [
                ['Patient', patient || '—'],
                ['Session', session || '—'],
                ['Notes', notes || '—'],
            ].forEach(function (rowData) {
                var row = document.createElement('div');
                row.className = 'tooltip-row';

                var label = document.createElement('span');
                label.className = 'tooltip-label';
                label.textContent = rowData[0] + ':';

                var value = document.createElement('span');
                value.textContent = rowData[1];

                row.append(label, value);
                tooltip.appendChild(row);
            });
        }

        function updateStats() {
            var filteredEvents = getFilteredEvents();
            var weekStart = startOfWeek(today);
            var weekEnd = endOfWeek(today);
            var uniquePatients = new Set();
            var weeklySessions = 0;
            var cancelledSessions = 0;

            filteredEvents.forEach(function (event) {
                if (event.start && event.start >= weekStart && event.start < weekEnd) {
                    weeklySessions += 1;
                }

                uniquePatients.add(getPatientName(event));

                if (getSessionTypeKey(event) === 'cancelled') {
                    cancelledSessions += 1;
                }
            });

            sessionsThisWeekValue.textContent = String(weeklySessions);
            patientsCountValue.textContent = String(uniquePatients.size);
            cancelledCountValue.textContent = String(cancelledSessions);
        }

        function applyFilters() {
            var searchTerm = searchPatientInput.value.trim().toLowerCase();
            var selectedType = filterSession.value;

            calendarEl.querySelectorAll('.fc-event').forEach(function (element) {
                var patientName = (element.getAttribute('data-tooltip-patient') || '').toLowerCase();
                var sessionType = element.getAttribute('data-session-type') || '';
                var matchesType = !selectedType || selectedType === sessionType;
                var matchesSearch = !searchTerm || patientName.indexOf(searchTerm) !== -1;

                element.classList.toggle('filter-hidden', !(matchesType && matchesSearch));
            });
        }

        function syncInterface() {
            window.requestAnimationFrame(function () {
                applyFilters();
                updateStats();
            });
        }

        function openAddModal(dateStr) {
            document.getElementById('appointment-date').value = dateStr || toDateString(today);
            addModal.setAttribute('aria-hidden', 'false');
            addModal.classList.add('is-open');
        }

        function closeAddModal() {
            addModal.setAttribute('aria-hidden', 'true');
            addModal.classList.remove('is-open');
            form.reset();
            document.getElementById('appointment-time').value = '09:00';
            document.getElementById('appointment-type').value = 'followup';
            document.getElementById('appointment-note').value = '';
        }

        function openDetailsModal(event) {
            currentDetailsEvent = event;
            document.getElementById('details-patient').value = getPatientName(event);
            document.getElementById('details-session-type').value = getSessionTypeKey(event);
            document.getElementById('details-notes').value = getEventNotes(event);
            detailsModal.setAttribute('aria-hidden', 'false');
            detailsModal.classList.add('is-open');
        }

        function closeDetailsModal() {
            detailsModal.setAttribute('aria-hidden', 'true');
            detailsModal.classList.remove('is-open');
            currentDetailsEvent = null;
        }

        calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'dayGridMonth',
            allDaySlot: false,
            nowIndicator: true,
            expandRows: true,
            height: 'auto',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay',
            },
            dayMaxEvents: 1,
            moreLinkClick: 'timeGridDay',
            buttonText: {
                today: 'today',
                month: 'month',
                week: 'week',
                day: 'day',
            },
            views: {
                dayGridMonth: {
                    dayMaxEvents: 1,
                },
                timeGridWeek: {
                    eventMaxStack: 1,
                    dayHeaderContent: renderDayHeader,
                },
                timeGridDay: {
                    dayHeaderContent: renderDayHeader,
                },
            },
            events: sampleEvents,
            eventContent: function (arg) {
                var wrapper = document.createElement('div');
                wrapper.className = 'fc-event-content-custom';
                wrapper.classList.add('view-' + arg.view.type.replace(/[^a-z]/gi, '-').toLowerCase());

                var patient = document.createElement('span');
                patient.className = 'event-patient';
                patient.textContent = getPatientName(arg.event);

                var session = document.createElement('span');
                session.className = 'event-type';
                session.textContent = getSessionLabel(arg.event);

                wrapper.append(patient, session);

                if (getEventNotes(arg.event)) {
                    var note = document.createElement('span');
                    note.className = 'event-note';
                    note.textContent = 'Note: ' + truncate(getEventNotes(arg.event), 20);
                    wrapper.appendChild(note);
                }

                return { domNodes: [wrapper] };
            },
            eventDidMount: function (arg) {
                var el = arg.el;
                el.setAttribute('data-tooltip-patient', getPatientName(arg.event));
                el.setAttribute('data-tooltip-session', getSessionLabel(arg.event));
                el.setAttribute('data-tooltip-notes', getEventNotes(arg.event));
                el.setAttribute('data-session-type', getSessionTypeKey(arg.event));
                el.setAttribute('data-event-status', getEventStatus(arg.event));
                applyEventStatusClasses(el, arg.event);
                syncInterface();
            },
            dateClick: function (info) {
                calendar.changeView('timeGridDay', info.dateStr);
            },
            eventClick: function (info) {
                info.jsEvent.preventDefault();
                openDetailsModal(info.event);
            },
            datesSet: function () {
                syncInterface();
            },
            eventsSet: function () {
                syncInterface();
            },
        });

        calendar.render();

        addBtn.addEventListener('click', function () {
            openAddModal(null);
        });

        cancelBtn.addEventListener('click', closeAddModal);

        addModal.addEventListener('click', function (event) {
            if (event.target === addModal) {
                closeAddModal();
            }
        });

        document.getElementById('details-close').addEventListener('click', closeDetailsModal);

        detailsModal.addEventListener('click', function (event) {
            if (event.target === detailsModal) {
                closeDetailsModal();
            }
        });

        document.getElementById('details-update').addEventListener('click', function () {
            if (!currentDetailsEvent) {
                return;
            }

            var patient = document.getElementById('details-patient').value.trim();
            var sessionType = document.getElementById('details-session-type').value;
            var notes = document.getElementById('details-notes').value;

            currentDetailsEvent.setExtendedProp('patientName', patient);
            currentDetailsEvent.setExtendedProp('sessionType', labels[sessionType] || sessionType);
            currentDetailsEvent.setExtendedProp('notes', notes);
            currentDetailsEvent.setProp('title', patient);
            currentDetailsEvent.setProp('classNames', ['session-' + sessionType]);
            closeDetailsModal();
            syncInterface();
        });

        document.getElementById('details-cancel-appt').addEventListener('click', function () {
            if (currentDetailsEvent && window.confirm('Mark this appointment as cancelled?')) {
                currentDetailsEvent.setExtendedProp('sessionType', labels.cancelled);
                currentDetailsEvent.setProp('classNames', ['session-cancelled']);
                closeDetailsModal();
                syncInterface();
            }
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var patient = document.getElementById('appointment-patient').value.trim();
            var dateVal = document.getElementById('appointment-date').value;
            var timeVal = document.getElementById('appointment-time').value;
            var sessionType = document.getElementById('appointment-type').value || 'followup';
            var note = document.getElementById('appointment-note').value.trim();

            if (!patient || !dateVal || !timeVal) {
                return;
            }

            var startStr = dateVal + 'T' + timeVal + ':00';
            var hour = parseInt(timeVal.slice(0, 2), 10);
            var minute = parseInt(timeVal.slice(3), 10) + 45;

            if (minute >= 60) {
                hour += 1;
                minute -= 60;
            }

            var endStr = dateVal + 'T' + String(hour).padStart(2, '0') + ':' + String(minute).padStart(2, '0') + ':00';

            calendar.addEvent({
                title: patient,
                start: startStr,
                end: endStr,
                classNames: ['session-' + sessionType],
                extendedProps: {
                    patientName: patient,
                    sessionType: labels[sessionType] || 'Follow-up',
                    notes: note,
                },
            });

            closeAddModal();
            syncInterface();
        });

        filterSession.addEventListener('change', syncInterface);
        searchPatientInput.addEventListener('input', syncInterface);

        calendarEl.addEventListener('mouseover', function (event) {
            var el = event.target.closest('.fc-event');

            if (!el) {
                tooltip.classList.remove('is-visible');
                tooltip.setAttribute('aria-hidden', 'true');
                return;
            }

            var patient = el.getAttribute('data-tooltip-patient');
            var session = el.getAttribute('data-tooltip-session');
            var notes = el.getAttribute('data-tooltip-notes');
            setTooltipContent(patient, session, notes);
            tooltip.style.left = (event.clientX + 12) + 'px';
            tooltip.style.top = (event.clientY + 12) + 'px';
            tooltip.classList.add('is-visible');
            tooltip.setAttribute('aria-hidden', 'false');
        });

        calendarEl.addEventListener('mousemove', function (event) {
            if (!tooltip.classList.contains('is-visible')) {
                return;
            }

            tooltip.style.left = (event.clientX + 12) + 'px';
            tooltip.style.top = (event.clientY + 12) + 'px';
        });

        calendarEl.addEventListener('mouseout', function (event) {
            if (!event.relatedTarget || !event.relatedTarget.closest('.event-tooltip')) {
                tooltip.classList.remove('is-visible');
                tooltip.setAttribute('aria-hidden', 'true');
            }
        });

        syncInterface();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAppointmentsPage);
    } else {
        initAppointmentsPage();
    }
})();
