<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/notifications.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card notifications-page">
            <header class="notifications-page__header">
                <div>
                    <h1 class="notifications-page__title">Notifications</h1>
                    <p class="notifications-page__subtitle">
                        Review subscription, system, and admin alerts. Manage delivery status and follow-ups.
                    </p>
                </div>
            </header>

            <section class="notifications-page__summary" aria-label="Notification summary cards">
                <article class="notifications-page__summary-card">
                    <p class="notifications-page__summary-label">Sent notifications</p>
                    <p class="notifications-page__summary-value">128</p>
                    <p class="notifications-page__summary-meta">Delivered to recipients</p>
                </article>

                <article class="notifications-page__summary-card">
                    <p class="notifications-page__summary-label">Unread alerts</p>
                    <p class="notifications-page__summary-value">11</p>
                    <p class="notifications-page__summary-meta">Awaiting admin review</p>
                </article>

                <article class="notifications-page__summary-card notifications-page__summary-card--payment">
                    <p class="notifications-page__summary-label">Payment reminders</p>
                    <p class="notifications-page__summary-value">6</p>
                    <p class="notifications-page__summary-meta">Upcoming subscription charges</p>
                </article>

                <article class="notifications-page__summary-card notifications-page__summary-card--expiry">
                    <p class="notifications-page__summary-label">Expiry reminders</p>
                    <p class="notifications-page__summary-value">4</p>
                    <p class="notifications-page__summary-meta">Subscriptions nearing expiration</p>
                </article>
            </section>

            @php
                $notifications = [
                    [
                        'type' => 'Subscription paid',
                        'recipient' => 'Dr. Maya Chen',
                        'message' => 'Your subscription payment was successful. Your plan has been renewed.',
                        'status' => 'Read',
                        'sent_date' => '2026-03-20 09:02',
                    ],
                    [
                        'type' => 'Subscription expired',
                        'recipient' => 'Dr. Sofia Alvarez',
                        'message' => 'Your subscription has expired. Renew now to avoid interruptions to patient workflows.',
                        'status' => 'Unread',
                        'sent_date' => '2026-03-19 18:40',
                    ],
                    [
                        'type' => 'Storage warning',
                        'recipient' => 'Dr. Ethan Brooks',
                        'message' => 'Storage usage is approaching the limit. Consider increasing capacity to prevent access disruption.',
                        'status' => 'Unread',
                        'sent_date' => '2026-03-19 11:16',
                    ],
                    [
                        'type' => 'Verification update',
                        'recipient' => 'admin@platform.local',
                        'message' => 'A therapist verification request status was updated. Review changes and approve if necessary.',
                        'status' => 'Read',
                        'sent_date' => '2026-03-19 08:25',
                    ],
                    [
                        'type' => 'Subscription expired',
                        'recipient' => 'Dr. Noah Patel',
                        'message' => 'Your next billing cycle is pending. Complete the payment to renew your subscription and keep your account active.',
                        'status' => 'Unread',
                        'sent_date' => '2026-03-18 16:09',
                    ],
                ];

                $statusToBadge = function (string $status): string {
                    return match ($status) {
                        'Read' => 'success',
                        'Unread' => 'warning',
                        default => 'neutral',
                    };
                };

                $typeToAccent = function (string $type): string {
                    return match (true) {
                        str_contains($type, 'paid') => 'success',
                        str_contains($type, 'expired') => 'danger',
                        str_contains($type, 'Storage') => 'warning',
                        str_contains($type, 'Verification') => 'neutral',
                        default => 'neutral',
                    };
                };

                $recipientInitials = function (string $name): string {
                    $clean = trim($name);
                    if (str_contains($clean, '@')) {
                        $prefix = explode('@', $clean)[0];
                        return mb_strtoupper(mb_substr($prefix, 0, 2));
                    }
                    return collect(explode(' ', $clean))
                        ->map(fn($p) => mb_substr($p, 0, 1))
                        ->take(2)
                        ->join('');
                };
            @endphp

            <section class="notifications-page__layout" aria-label="Notifications layout">
                <aside class="notifications-page__side" aria-label="Notification composer">
                    <div class="notifications-page__composer-card">
                        <div class="notifications-page__composer-head">
                            <h2 class="notifications-page__composer-title">Composer</h2>
                            <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Static UI</span>
                        </div>

                        <div class="notifications-page__composer-actions">
                            <button type="button" class="notifications-page__composer-btn" onclick="return false;">
                                Send broadcast
                            </button>
                            <button type="button" class="notifications-page__composer-btn" onclick="return false;">
                                Send user-specific notice
                            </button>
                        </div>

                        <p class="notifications-page__composer-hint">
                            Compose and schedule notices in production. This panel is for layout preview only.
                        </p>
                    </div>
                </aside>

                <main class="notifications-page__main" aria-label="Notifications list">
                    <div class="notifications-page__table-wrap">
                        <table class="notifications-page__table">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Recipient</th>
                                    <th>Message Preview</th>
                                    <th>Status</th>
                                    <th>Sent Date</th>
                                    <th class="notifications-page__actions-col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($notifications as $n)
                                    <tr>
                                        <td>
                                            <span
                                                class="notifications-page__type-chip notifications-page__type-chip--{{ $typeToAccent($n['type']) }}"
                                            >
                                                {{ $n['type'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="notifications-page__recipient">
                                                <span class="notifications-page__avatar" aria-hidden="true">
                                                    {{ $recipientInitials($n['recipient']) }}
                                                </span>
                                                <div class="notifications-page__recipient-meta">
                                                    <p class="notifications-page__recipient-name">{{ $n['recipient'] }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="notifications-page__message-preview">
                                                {{ $n['message'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusToBadge($n['status']) }}">
                                                {{ $n['status'] }}
                                            </span>
                                        </td>
                                        <td class="notifications-page__sent-date">
                                            {{ $n['sent_date'] }}
                                        </td>
                                        <td class="notifications-page__actions-col">
                                            <details class="notifications-page__actions">
                                                <summary class="notifications-page__actions-trigger" aria-label="Actions">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M5 12h.01"></path>
                                                        <path d="M12 12h.01"></path>
                                                        <path d="M19 12h.01"></path>
                                                    </svg>
                                                </summary>
                                                <div class="notifications-page__actions-panel" role="menu" aria-label="Notification actions">
                                                    <a class="notifications-page__action-item" href="#" onclick="return false;">View</a>
                                                    <a class="notifications-page__action-item" href="#" onclick="return false;">Resend</a>
                                                    <a class="notifications-page__action-item notifications-page__action-item--danger" href="#" onclick="return false;">Delete</a>
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </main>
            </section>
        </div>
    </div>
</x-filament::page>
