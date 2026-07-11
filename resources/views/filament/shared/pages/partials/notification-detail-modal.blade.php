@php
    $notification = $this->viewingNotification;
@endphp

<div
    class="tm-overlay notif-detail-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="notif-detail-title"
    x-bind:class="{ 'is-open': detailModalOpen && $wire.viewingNotificationId }"
    x-cloak
    x-on:click.self="detailModalOpen = false; $wire.closeNotificationDetail()"
    x-on:keydown.escape.window="if (detailModalOpen && $wire.viewingNotificationId) { detailModalOpen = false; $wire.closeNotificationDetail(); }"
>
    @if ($notification)
        @php
            $isSecurity = $notification->type === 'security';
            $severity = $notification->severity ?? ($isSecurity ? 'danger' : 'default');
            $severityClass = $isSecurity ? 'security' : $severity;
        @endphp

        <div
            class="tm-modal notif-detail-modal notif-detail-modal--{{ $severityClass }}"
            wire:click.stop
            x-on:click.stop
            wire:key="notif-detail-{{ $notification->id }}"
        >
            <div class="notif-detail-hero">
                <div class="notif-detail-hero__main">
                    <div class="notif-icon notif-icon--detail notif-icon--{{ $severity }} {{ $isSecurity ? 'notif-icon--security' : '' }}">
                        @if ($isSecurity)
                            <x-ui.icon name="shield-exclamation" />
                        @else
                            @switch($severity)
                                @case('danger')
                                    <x-ui.icon name="exclamation-circle" />
                                    @break
                                @case('warning')
                                    <x-ui.icon name="exclamation-triangle" />
                                    @break
                                @case('success')
                                    <x-ui.icon name="check-circle" />
                                    @break
                                @default
                                    <x-ui.icon name="bell" />
                            @endswitch
                        @endif
                    </div>

                    <div class="notif-detail-hero__copy">
                        <div class="notif-detail-hero__badges">
                            <span class="notif-detail-chip notif-detail-chip--category">
                                {{ $notification->displayCategory() }}
                            </span>
                            <span class="notif-detail-chip notif-detail-chip--{{ $notification->isUnread() ? 'unread' : 'read' }}">
                                {{ $notification->isUnread() ? 'Unread' : 'Read' }}
                            </span>
                            @if ($isSecurity)
                                <span class="notif-security-badge">Security alert</span>
                            @elseif ($notification->severity)
                                <span class="notif-detail-chip notif-detail-chip--{{ $notification->severity }}">
                                    {{ ucfirst($notification->severity) }}
                                </span>
                            @endif
                        </div>

                        <h2 id="notif-detail-title" class="notif-detail-hero__title">{{ $notification->title }}</h2>
                        <p class="notif-detail-hero__meta">
                            <time datetime="{{ $notification->created_at->toIso8601String() }}">
                                {{ $notification->created_at->format('M d, Y') }}
                            </time>
                            <span aria-hidden="true">·</span>
                            <span>{{ $notification->created_at->format('g:i A') }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ $notification->created_at->diffForHumans() }}</span>
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    class="tm-modal__close notif-detail-hero__close"
                    x-on:click="detailModalOpen = false; $wire.closeNotificationDetail()"
                    aria-label="Close notification details"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="notif-detail-content">
                <section class="notif-detail-section">
                    <p class="notif-detail-section__label">Message</p>
                    @if (filled($notification->displayBody()))
                        <div class="notif-detail-message">{{ $notification->displayBody() }}</div>
                    @else
                        <div class="notif-detail-message">
                            <span class="notif-detail-message__empty">No additional message provided.</span>
                        </div>
                    @endif
                </section>

                <section class="notif-detail-section notif-detail-section--meta">
                    <p class="notif-detail-section__label">Details</p>
                    <dl class="notif-detail-facts">
                        <div class="notif-detail-facts__row">
                            <dt>Type</dt>
                            <dd>{{ $notification->displayTypeLabel() }}</dd>
                        </div>
                        @if ($notification->fromUser)
                            <div class="notif-detail-facts__row">
                                <dt>From</dt>
                                <dd>{{ $notification->fromUser->fullName() }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>
            </div>

            <div class="tm-footer notif-detail-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-on:click="detailModalOpen = false; $wire.closeNotificationDetail()"
                >
                    Close
                </button>
            </div>
        </div>
    @endif
</div>
