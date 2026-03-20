<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/settings.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card settings-page">
            <header class="settings-page__header">
                <div>
                    <h1 class="settings-page__title">Settings</h1>
                    <p class="settings-page__subtitle">
                        System-level configuration for pricing, storage, security, and notifications.
                    </p>
                </div>
            </header>

            <section class="settings-page__grid" aria-label="Settings sections">
                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">General Settings</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="system-name">System name</label>
                                <input id="system-name" class="settings-page__input" type="text" value="Therapist Management System" />
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="time-zone">Time zone</label>
                                <select id="time-zone" class="settings-page__select">
                                    <option>UTC</option>
                                    <option>America/New_York</option>
                                    <option>Europe/London</option>
                                    <option>Asia/Singapore</option>
                                </select>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="session-timeout">Session timeout</label>
                                <select id="session-timeout" class="settings-page__select">
                                    <option>15 minutes</option>
                                    <option selected>30 minutes</option>
                                    <option>60 minutes</option>
                                </select>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Maintenance mode</label>
                                <label class="settings-page__toggle" for="maintenance-mode">
                                    <input id="maintenance-mode" type="checkbox" />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enable</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>

                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Branding</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label">Logo placeholder</label>
                                <div class="settings-page__logo-placeholder" aria-label="Logo placeholder">
                                    <span class="settings-page__logo-placeholder-text">Upload logo</span>
                                </div>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="brand-primary">Primary color</label>
                                <input id="brand-primary" class="settings-page__input" type="text" value="#3e6ab3" />
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="signature-email">Email signature</label>
                                <input id="signature-email" class="settings-page__input" type="text" value="— Therapist Management Team" />
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>

                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">File Upload Limits</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="max-upload-size">Max upload size</label>
                                <select id="max-upload-size" class="settings-page__select">
                                    <option selected>20 MB</option>
                                    <option>50 MB</option>
                                    <option>100 MB</option>
                                </select>
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label" for="allowed-file-types">Allowed file types</label>
                                <input id="allowed-file-types" class="settings-page__input" type="text" value="pdf, jpg, png, docx" />
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="max-total-storage">Max total storage per therapist</label>
                                <select id="max-total-storage" class="settings-page__select">
                                    <option selected>200 GB</option>
                                    <option>500 GB</option>
                                    <option>1 TB</option>
                                </select>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>

                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Security</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="password-min-length">Password minimum length</label>
                                <select id="password-min-length" class="settings-page__select">
                                    <option>8 characters</option>
                                    <option selected>10 characters</option>
                                    <option>12 characters</option>
                                </select>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="password-expiry">Password expiration</label>
                                <select id="password-expiry" class="settings-page__select">
                                    <option>Never</option>
                                    <option selected>90 days</option>
                                    <option>180 days</option>
                                </select>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Require two-factor authentication</label>
                                <label class="settings-page__toggle" for="require-2fa">
                                    <input id="require-2fa" type="checkbox" checked />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enabled</span>
                                </label>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Lock accounts after failures</label>
                                <label class="settings-page__toggle" for="lock-on-fail">
                                    <input id="lock-on-fail" type="checkbox" />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enable</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>

                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Notifications</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label">Payment reminders</label>
                                <label class="settings-page__toggle" for="notif-payment">
                                    <input id="notif-payment" type="checkbox" checked />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">On</span>
                                </label>
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label">Expiry reminders</label>
                                <label class="settings-page__toggle" for="notif-expiry">
                                    <input id="notif-expiry" type="checkbox" checked />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">On</span>
                                </label>
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label">Verification updates</label>
                                <label class="settings-page__toggle" for="notif-verification">
                                    <input id="notif-verification" type="checkbox" />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enable</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>

                <article class="settings-page__card">
                    <header class="settings-page__card-head">
                        <h2 class="settings-page__card-title">Billing Settings</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">UI-only</span>
                    </header>

                    <div class="settings-page__card-body">
                        <div class="settings-page__fields">
                            <div class="settings-page__field">
                                <label class="settings-page__label" for="tax-rate">Tax rate</label>
                                <input id="tax-rate" class="settings-page__input" type="text" value="0.00%" />
                            </div>

                            <div class="settings-page__field">
                                <label class="settings-page__label" for="billing-contact">Billing contact email</label>
                                <input id="billing-contact" class="settings-page__input" type="email" value="billing@platform.local" />
                            </div>

                            <div class="settings-page__field settings-page__field--full">
                                <label class="settings-page__label">Auto-renew subscriptions</label>
                                <label class="settings-page__toggle" for="auto-renew">
                                    <input id="auto-renew" type="checkbox" checked />
                                    <span class="settings-page__toggle-track" aria-hidden="true"></span>
                                    <span class="settings-page__toggle-text">Enabled</span>
                                </label>
                            </div>
                        </div>

                        <div class="settings-page__card-actions">
                            <button type="button" class="settings-page__save-btn" onclick="return false;">Save</button>
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </div>
</x-filament::page>
