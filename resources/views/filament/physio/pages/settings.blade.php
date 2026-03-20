<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/settings.css') }}" rel="stylesheet">

    <div class="settings-page">
        <div class="settings-header">
            <p>Manage your account, scheduling preferences, and system settings.</p>
        </div>

        <div class="settings-tabs">
            <button type="button" class="tab active" data-tab="profile">Profile</button>
            <button type="button" class="tab" data-tab="clinic">Clinic</button>
            <button type="button" class="tab" data-tab="appointments">Appointments</button>
            <button type="button" class="tab" data-tab="hours">Working Hours</button>
            <button type="button" class="tab" data-tab="notifications">Notifications</button>
            <button type="button" class="tab" data-tab="security">Security</button>
        </div>

        <div class="settings-content">
            <div class="settings-card settings-section" data-tab-section="profile">
                <h2>Profile</h2>
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" placeholder="Dr. Jane Smith">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" placeholder="jane@example.com">
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" placeholder="+1 (555) 123-4567">
                    </div>
                    <div class="form-group">
                        <label>Profile Photo</label>
                        <input type="file">
                    </div>
                </div>
                <button type="button" class="save-btn">Save Changes</button>
            </div>

            <div class="settings-card settings-section" data-tab-section="clinic" style="display:none;">
                <h2>Clinic Information</h2>
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Clinic Name</label>
                        <input type="text" placeholder="TheraCare Clinic">
                    </div>
                    <div class="form-group">
                        <label>Clinic Address</label>
                        <input type="text" placeholder="123 Wellness Street, City">
                    </div>
                    <div class="form-group">
                        <label>Clinic Phone</label>
                        <input type="text" placeholder="+1 (555) 987-6543">
                    </div>
                    <div class="form-group">
                        <label>Clinic Email</label>
                        <input type="email" placeholder="contact@clinic.com">
                    </div>
                    <div class="form-group">
                        <label>Clinic Logo</label>
                        <input type="file">
                    </div>
                </div>
                <button type="button" class="save-btn">Save Changes</button>
            </div>

            <div class="settings-card settings-section" data-tab-section="appointments" style="display:none;">
                <h2>Appointment Settings</h2>
                <div class="settings-grid small-cols">
                    <div class="form-group">
                        <label>Default Session Duration</label>
                        <select>
                            <option>30 minutes</option>
                            <option>45 minutes</option>
                            <option>60 minutes</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Buffer Between Sessions</label>
                        <select>
                            <option>5 minutes</option>
                            <option>10 minutes</option>
                            <option>15 minutes</option>
                        </select>
                    </div>
                    <div class="form-group toggle-group">
                        <div>
                            <label>Allow Overlapping Sessions</label>
                            <p class="field-help">Control whether multiple sessions can be scheduled at the same time.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox">
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
                <button type="button" class="save-btn">Save Changes</button>
            </div>

            <div class="settings-card settings-section" data-tab-section="hours" style="display:none;">
                <h2>Working Hours</h2>
                <div class="working-hours-table">
                    @php
                        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                    @endphp
                    @foreach ($days as $day)
                        <div class="working-row">
                            <div class="day-label">{{ $day }}</div>
                            <div class="day-controls">
                                <label class="switch small">
                                    <input type="checkbox" checked>
                                    <span class="slider"></span>
                                </label>
                                <input type="time" value="09:00">
                                <span class="dash">to</span>
                                <input type="time" value="17:00">
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="save-btn">Save Changes</button>
            </div>

            <div class="settings-card settings-section" data-tab-section="notifications" style="display:none;">
                <h2>Notification Settings</h2>
                <div class="toggle-list">
                    <div class="toggle-row">
                        <div>
                            <p class="toggle-title">Notify when appointment added</p>
                            <p class="field-help">Receive an alert when a new appointment is scheduled.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div class="toggle-row">
                        <div>
                            <p class="toggle-title">Notify when appointment cancelled</p>
                            <p class="field-help">Stay informed when patients cancel sessions.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div class="toggle-row">
                        <div>
                            <p class="toggle-title">Notify for upcoming sessions</p>
                            <p class="field-help">Send reminders ahead of scheduled sessions.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
                <button type="button" class="save-btn">Save Changes</button>
            </div>

            <div class="settings-card settings-section" data-tab-section="security" style="display:none;">
                <h2>Security</h2>
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" placeholder="Enter current password">
                    </div>
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" placeholder="Enter new password">
                    </div>
                    <div class="form-group">
                        <label>Confirm Password</label>
                        <input type="password" placeholder="Re-enter new password">
                    </div>
                </div>
                <button type="button" class="save-btn">Change Password</button>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/filament/filament/settings.js') }}"></script>
</x-filament::page>
