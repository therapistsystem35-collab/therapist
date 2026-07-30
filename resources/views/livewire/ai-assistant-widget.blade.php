<div
    wire:show="visible"
    x-data="{ open: @entangle('open') }"
    class="ai-chat-root"
    wire:key="ai-assistant-widget-root"
>
    <button
        type="button"
        class="ai-chat-toggle-button"
        @click="open = !open"
        aria-label="Toggle AI Assistant"
    >
        <span x-show="!open">💬</span>
        <span x-show="open" x-cloak>✕</span>
    </button>

    <div class="ai-chat-panel" x-show="open" x-transition x-cloak>
        <div class="ai-chat-header">
            <span class="ai-chat-title">AI Assistant</span>
            <span class="ai-chat-mode-badge {{ $this->isPatientMode ? 'ai-chat-mode-badge--patient' : 'ai-chat-mode-badge--general' }}">
                {{ $this->isPatientMode ? 'Patient mode' : 'General mode' }}
            </span>
        </div>

        <div class="ai-chat-messages">
            @forelse ($messages as $message)
                <div class="ai-chat-message ai-chat-message--{{ $message['role'] }}">
                    {{ $message['text'] }}
                </div>
            @empty
                <div class="ai-chat-empty">
                    Ask me anything about {{ $this->isPatientMode ? 'this patient' : 'your practice' }}.
                </div>
            @endforelse
        </div>

        <form wire:submit.prevent="send" class="ai-chat-form">
            <input
                type="text"
                wire:model="draft"
                class="ai-chat-input"
                placeholder="Type a message..."
                autocomplete="off"
            />
            <button type="submit" class="ai-chat-send-button">Send</button>
        </form>
    </div>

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
