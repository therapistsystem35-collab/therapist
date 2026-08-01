<div
    wire:show="visible"
    x-data="{ open: @entangle('open') }"
    class="ai-chat-root"
    wire:key="ai-assistant-widget-root"
>
    {{-- Chat panel --}}
    <div
        class="ai-chat-panel"
        x-show="open"
        x-cloak
        x-transition:enter="ai-chat-panel-enter"
        x-transition:enter-start="ai-chat-panel-enter-start"
        x-transition:enter-end="ai-chat-panel-enter-end"
        x-transition:leave="ai-chat-panel-leave"
        x-transition:leave-start="ai-chat-panel-leave-start"
        x-transition:leave-end="ai-chat-panel-leave-end"
        role="dialog"
        aria-label="TheraLink Copilot"
        aria-modal="false"
    >
        <div class="ai-chat-header">
            <div class="ai-chat-header__identity">
                <span class="ai-chat-header__avatar" aria-hidden="true">
                    <img
                        src="{{ asset('Images/icon.png') }}"
                        alt=""
                        width="28"
                        height="28"
                        class="ai-chat-header__avatar-img"
                    >
                </span>
                <div class="ai-chat-header__text">
                    <span class="ai-chat-title">TheraLink Copilot</span>
                    <span class="ai-chat-mode-badge {{ $this->isPatientMode ? 'ai-chat-mode-badge--patient' : 'ai-chat-mode-badge--general' }}">
                        {{ $this->isPatientMode ? 'Patient mode' : 'General mode' }}
                    </span>
                </div>
            </div>
            <button
                type="button"
                class="ai-chat-close"
                @click="open = false"
                aria-label="Close Copilot"
            >
                <x-heroicon-o-x-mark class="ai-chat-close__icon" />
            </button>
        </div>

        <div class="ai-chat-messages">
            @forelse ($messages as $message)
                <div class="ai-chat-message ai-chat-message--{{ $message['role'] }}">
                    {{ $message['text'] }}
                </div>
            @empty
                <div class="ai-chat-empty">
                    <span class="ai-chat-empty__icon" aria-hidden="true">
                        <x-heroicon-o-sparkles class="size-6" />
                    </span>
                    <p class="ai-chat-empty__title">How can I help?</p>
                    <p class="ai-chat-empty__hint">
                        Ask about {{ $this->isPatientMode ? 'this patient' : 'your practice' }}, navigation, or clinical knowledge.
                    </p>
                </div>
            @endforelse
        </div>

        <form wire:submit.prevent="send" class="ai-chat-form">
            <input
                type="text"
                wire:model="draft"
                class="ai-chat-input"
                placeholder="Type a message…"
                autocomplete="off"
                aria-label="Message"
            />
            <button type="submit" class="ai-chat-send-button" aria-label="Send message">
                <x-heroicon-o-paper-airplane class="ai-chat-send-button__icon" />
            </button>
        </form>
    </div>

    {{-- Fixed bottom-right avatar toggle --}}
    <button
        type="button"
        class="ai-chat-avatar"
        @click="open = !open"
        :aria-expanded="open.toString()"
        aria-label="Toggle TheraLink Copilot"
    >
        <span class="ai-chat-avatar__ring" aria-hidden="true"></span>
        <span class="ai-chat-avatar__face" x-show="!open" x-cloak>
            <img
                src="{{ asset('Images/icon.png') }}"
                alt=""
                width="40"
                height="40"
                class="ai-chat-avatar__img"
            >
        </span>
        <span class="ai-chat-avatar__close" x-show="open" x-cloak aria-hidden="true">
            <x-heroicon-o-x-mark class="ai-chat-avatar__close-icon" />
        </span>
    </button>

    <div wire:ignore>
        @script
            <script nonce="{{ $cspNonce }}">
                (function () {
                    function announceCurrentPage() {
                        var marker = document.querySelector('[data-ai-assistant-page]');
                        var page = marker ? marker.getAttribute('data-ai-assistant-page') : '';
                        $wire.setCurrentPage(page || '');
                    }

                    document.addEventListener('livewire:navigated', announceCurrentPage);
                    announceCurrentPage();
                })();
            </script>
        @endscript
    </div>
</div>
