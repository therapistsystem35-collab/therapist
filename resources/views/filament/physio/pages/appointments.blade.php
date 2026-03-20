<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/appointments.css') }}" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.css" rel="stylesheet">

    <div class="appointments-page">
        <div class="calendar-card">
            <div class="calendar-toolbar">
                <button type="button" class="primary-btn" id="add-appointment-btn">+ Add Appointment</button>
                <input type="text" class="search-input" placeholder="Search patient..." id="search-patient">
                <select class="filter-select" id="filter-session">
                    <option value="">All Sessions</option>
                    <option value="firstvisit">First Visit</option>
                    <option value="followup">Follow-up</option>
                    <option value="rehab">Rehabilitation</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            <div class="calendar-stats">
                <div class="stat-box">
                    <p class="stat-label">Sessions This Week</p>
                    <p class="stat-value" id="sessions-this-week">0</p>
                </div>
                <div class="stat-box">
                    <p class="stat-label">Patients</p>
                    <p class="stat-value" id="patients-count">0</p>
                </div>
                <div class="stat-box">
                    <p class="stat-label">Cancelled</p>
                    <p class="stat-value" id="cancelled-count">0</p>
                </div>
            </div>

            <div class="calendar-layout">
                <div class="calendar-main">
                    <div id="calendar"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- New Appointment modal --}}
    <div class="appointment-modal-overlay" id="appointment-modal" aria-hidden="true">
        <div class="appointment-modal" role="dialog" aria-labelledby="modal-title">
            <h2 class="appointment-modal-title" id="modal-title">New Appointment</h2>
            <form id="appointment-form" class="appointment-form">
                <div class="form-group">
                    <label for="appointment-patient">Patient name <span class="required">*</span></label>
                    <input type="text" id="appointment-patient" name="patient" required placeholder="e.g. John Smith">
                </div>
                <div class="form-group">
                    <label for="appointment-date">Date <span class="required">*</span></label>
                    <input type="date" id="appointment-date" name="date" required>
                </div>
                <div class="form-group">
                    <label for="appointment-time">Time <span class="required">*</span></label>
                    <input type="time" id="appointment-time" name="time" required value="09:00">
                </div>
                <div class="form-group">
                    <label for="appointment-type">Type of visit <span class="required">*</span></label>
                    <select id="appointment-type" name="type" required>
                        <option value="firstvisit">First Visit</option>
                        <option value="followup" selected>Follow-up</option>
                        <option value="rehab">Rehabilitation</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="appointment-note">Note</label>
                    <textarea id="appointment-note" name="note" rows="3" placeholder="e.g. Follow-up on shoulder mobility..."></textarea>
                </div>
                <div class="form-actions">
                    <button type="button" class="modal-btn modal-btn-cancel" id="modal-cancel">Cancel</button>
                    <button type="submit" class="modal-btn modal-btn-save">Save</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Appointment Details modal (design only) --}}
    <div class="appointment-modal-overlay" id="details-modal" aria-hidden="true">
        <div class="appointment-modal appointment-details-modal" role="dialog" aria-labelledby="details-modal-title">
            <h2 class="appointment-modal-title" id="details-modal-title">Appointment Details</h2>
            <div class="details-form">
                <div class="form-group">
                    <label>Patient Name</label>
                    <input type="text" id="details-patient" class="details-input" readonly>
                </div>
                <div class="form-group">
                    <label>Session Type</label>
                    <select id="details-session-type" class="details-select">
                        <option value="firstvisit">First Visit</option>
                        <option value="followup">Follow-up</option>
                        <option value="rehab">Rehabilitation</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea id="details-notes" class="details-notes" rows="4" placeholder="Session notes..."></textarea>
                </div>
                <div class="form-actions form-actions-multi">
                    <button type="button" class="modal-btn modal-btn-update" id="details-update">Update</button>
                    <button type="button" class="modal-btn modal-btn-danger" id="details-cancel-appt">Cancel Appointment</button>
                    <button type="button" class="modal-btn modal-btn-cancel" id="details-close">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Event tooltip (shown on hover via JS) --}}
    <div class="event-tooltip" id="event-tooltip" aria-hidden="true"></div>

    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <script src="{{ asset('js/filament/filament/appointments.js') }}"></script>
</x-filament::page>
