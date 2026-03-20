<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/notifications.css') }}" rel="stylesheet">

    <div class="notifications-page">
        <div class="notifications-header">
            <div>
                <p>Stay updated with appointment changes, patient activity, and system alerts.</p>
            </div>
            <div class="notification-actions">
                <button type="button" class="mark-all-btn">Mark all as read</button>
            </div>
        </div>

        <div class="notification-filters">
            <button type="button" class="filter active" data-filter="all">All</button>
            <button type="button" class="filter" data-filter="unread">Unread</button>
            <button type="button" class="filter" data-filter="appointments">Appointments</button>
            <button type="button" class="filter" data-filter="patients">Patients</button>
            <button type="button" class="filter" data-filter="system">System</button>
        </div>

        <div class="notification-groups">
            <div class="notification-group" data-group="today">
                <h3>Today</h3>
                <div class="notification-list">
                    <div class="notification-item unread" data-type="appointments" data-read="false">
                        <div class="notification-icon">📅</div>
                        <div class="notification-content">
                            <p class="notification-text">John Anderson booked an appointment.</p>
                            <p class="notification-time">10 minutes ago</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>

                    <div class="notification-item unread" data-type="appointments" data-read="false">
                        <div class="notification-icon">📅</div>
                        <div class="notification-content">
                            <p class="notification-text">Appointment with Sarah Lee was cancelled.</p>
                            <p class="notification-time">25 minutes ago</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>

                    <div class="notification-item" data-type="patients" data-read="true">
                        <div class="notification-icon">👤</div>
                        <div class="notification-content">
                            <p class="notification-text">Patient record for Michael Chen was updated.</p>
                            <p class="notification-time">1 hour ago</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="notification-group" data-group="yesterday">
                <h3>Yesterday</h3>
                <div class="notification-list">
                    <div class="notification-item" data-type="patients" data-read="true">
                        <div class="notification-icon">👤</div>
                        <div class="notification-content">
                            <p class="notification-text">New patient Emily Watson was added.</p>
                            <p class="notification-time">Yesterday · 3:15 PM</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>

                    <div class="notification-item" data-type="billing" data-read="true">
                        <div class="notification-icon">💳</div>
                        <div class="notification-content">
                            <p class="notification-text">Subscription payment was successful.</p>
                            <p class="notification-time">Yesterday · 9:00 AM</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>

                    <div class="notification-item" data-type="system" data-read="true">
                        <div class="notification-icon">⚙</div>
                        <div class="notification-content">
                            <p class="notification-text">System maintenance completed successfully.</p>
                            <p class="notification-time">Yesterday · 7:30 AM</p>
                        </div>
                        <div class="notification-actions">
                            <button type="button" class="view-btn">View</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="empty-notifications" id="emptyState" style="display: none;">
            <h3>You're all caught up!</h3>
            <p>No new notifications.</p>
        </div>
    </div>

    <script src="{{ asset('js/filament/filament/notifications.js') }}"></script>
</x-filament::page>

