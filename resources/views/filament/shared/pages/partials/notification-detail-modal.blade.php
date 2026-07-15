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
        <div
            class="tm-modal notif-detail-modal"
            wire:click.stop
            x-on:click.stop
            wire:key="notif-detail-{{ $notification->id }}"
        >
            <div class="notif-detail-header">
                <div class="notif-detail-header__main">
                    <div class="notif-detail-header__badges">
                        <span class="notif-badge">{{ $notification->displayTypeLabel() }}</span>
                        <span class="notif-badge notif-badge--status">
                            {{ $notification->isUnread() ? 'Unread' : 'Read' }}
                        </span>
                    </div>

                    <h2 id="notif-detail-title" class="notif-detail-header__title">{{ $notification->title }}</h2>
                    <p class="notif-detail-header__meta">
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $notification->created_at->format('M d, Y') }}
                        </time>
                        <span aria-hidden="true">·</span>
                        <span>{{ $notification->created_at->format('g:i A') }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ $notification->created_at->diffForHumans() }}</span>
                    </p>
                </div>

                <button
                    type="button"
                    class="tm-modal__close notif-detail-header__close"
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

                @if ($notification->fromUser)
                    <section class="notif-detail-section notif-detail-section--meta">
                        <p class="notif-detail-section__label">From</p>
                        <p class="notif-detail-from">{{ $notification->fromUser->fullName() }}</p>
                    </section>
                @endif
            </div>

            <div class="tm-footer notif-detail-footer">
                @if (filled($notification->metadata['export_uuid'] ?? null) && ! ($notification->metadata['failed'] ?? false))
                    <a
                        href="{{ route('exports.download', $notification->metadata['export_uuid']) }}"
                        class="tm-btn tm-btn--primary"
                    >
                        Download
                    </a>
                @endif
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
