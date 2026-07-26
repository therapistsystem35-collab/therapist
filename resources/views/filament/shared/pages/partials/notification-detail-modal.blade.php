@php
    $notification = $this->viewingNotification;
    $actionUrl = $notification?->metadata['action_url'] ?? null;
    $actionExpiresAt = $notification?->metadata['action_expires_at'] ?? null;
    $actionAvailable = filled($actionUrl)
        && ($actionExpiresAt === null || \Illuminate\Support\Carbon::parse($actionExpiresAt)->isFuture());
@endphp

{{-- Pattern A shell: Alpine store keeps the dialog open across Livewire remorphs. --}}
<x-form-modal
    :title="$notification?->title ?? 'Notification'"
    :subtitle="$notification ? $notification->created_at->format('M d, Y · g:i A') : null"
    dialog-id="notif-detail"
    alpine-show="$store.notifModals.detailModalOpen && $wire.viewingNotificationId"
    alpine-close-method="closeNotificationDetailModal"
    overlay-class="notif-detail-overlay"
    modal-class="notif-detail-modal"
>
    @if ($notification)
        <div class="tm-form-body notif-detail-body" wire:key="notif-detail-{{ $notification->id }}">
            <div class="notif-detail-header__badges">
                <span class="notif-badge">{{ $notification->displayTypeLabel() }}</span>
                <span class="notif-badge notif-badge--status">
                    {{ $notification->isUnread() ? 'Unread' : 'Read' }}
                </span>
            </div>

            <div class="tm-section">
                <p class="tm-label">Message</p>
                @if (filled($notification->displayBody()))
                    <div class="notif-detail-message">{{ $notification->displayBody() }}</div>
                @else
                    <div class="notif-detail-message">
                        <span class="notif-detail-message__empty">No additional message provided.</span>
                    </div>
                @endif
            </div>

            @if ($notification->fromUser)
                <div class="tm-section">
                    <p class="tm-label">From</p>
                    <p class="notif-detail-from">{{ $notification->fromUser->fullName() }}</p>
                </div>
            @endif
        </div>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeNotificationDetailModal()"
            >
                Close
            </button>
            @if ($actionAvailable)
                <a href="{{ $actionUrl }}" class="tm-btn tm-btn--primary" target="_blank" rel="noopener">
                    Download
                </a>
            @endif
        </div>
    @endif
</x-form-modal>
