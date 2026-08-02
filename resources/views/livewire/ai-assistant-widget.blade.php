<div
    wire:show="visible"
    x-data="{
        open: @entangle('open'),
        messages: @js($messages),
        localDraft: '',
        thinking: false,
        streaming: false,
        busy: false,
        async submit() {
            const text = String(this.localDraft || '').trim();
            if (text === '' || this.busy) {
                return;
            }

            this.localDraft = '';
            this.messages.push({ role: 'user', text });
            this.thinking = true;
            this.busy = true;
            this.$nextTick(() => this.scrollToBottom());

            try {
                const reply = await $wire.send(text);
                this.thinking = false;
                await this.streamReply(typeof reply === 'string' ? reply : '');
                this.messages = Array.isArray($wire.messages) ? [...$wire.messages] : this.messages;
            } catch (e) {
                this.thinking = false;
                this.messages.push({
                    role: 'assistant',
                    text: 'Copilot is temporarily unavailable. Please try again in a moment.',
                });
            } finally {
                this.thinking = false;
                this.streaming = false;
                this.busy = false;
                this.$nextTick(() => this.scrollToBottom());
            }
        },
        async streamReply(fullText) {
            const text = String(fullText || '');
            this.messages.push({ role: 'assistant', text: '' });
            const idx = this.messages.length - 1;

            if (text === '') {
                return;
            }

            this.streaming = true;
            const chars = Array.from(text);
            const chunk = Math.max(1, Math.ceil(chars.length / 55));
            let n = 0;

            while (n < chars.length) {
                n = Math.min(chars.length, n + chunk);
                this.messages[idx].text = chars.slice(0, n).join('');
                this.scrollToBottom();
                await new Promise((resolve) => setTimeout(resolve, 16));
            }

            this.streaming = false;
        },
        scrollToBottom() {
            const el = this.$refs.messages;
            if (el) {
                el.scrollTop = el.scrollHeight;
            }
        },
    }"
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

        <div
            class="ai-chat-messages"
            x-ref="messages"
            wire:ignore
            aria-live="polite"
        >
            <div
                class="ai-chat-empty"
                x-show="messages.length === 0 && !thinking"
                x-cloak
            >
                <span class="ai-chat-empty__icon" aria-hidden="true">
                    <x-heroicon-o-sparkles class="size-6" />
                </span>
                <p class="ai-chat-empty__title">How can I help?</p>
                <p class="ai-chat-empty__hint">
                    Ask about {{ $this->isPatientMode ? 'this patient' : 'your practice' }}, navigation, or clinical knowledge.
                </p>
            </div>

            <template x-for="(message, index) in messages" :key="index">
                <div
                    class="ai-chat-message"
                    :class="{
                        'ai-chat-message--user': message.role === 'user',
                        'ai-chat-message--assistant': message.role === 'assistant',
                        'ai-chat-message--streaming': streaming && index === messages.length - 1 && message.role === 'assistant',
                    }"
                    x-text="message.text"
                ></div>
            </template>

            <div
                class="ai-chat-message ai-chat-message--assistant ai-chat-typing"
                x-show="thinking"
                x-cloak
                aria-label="Copilot is typing"
            >
                <span class="ai-chat-typing__dot" aria-hidden="true"></span>
                <span class="ai-chat-typing__dot" aria-hidden="true"></span>
                <span class="ai-chat-typing__dot" aria-hidden="true"></span>
            </div>
        </div>

        <form @submit.prevent="submit" class="ai-chat-form">
            <input
                type="text"
                x-model="localDraft"
                class="ai-chat-input"
                placeholder="Type a message…"
                autocomplete="off"
                aria-label="Message"
                :disabled="busy"
            />
            <button
                type="submit"
                class="ai-chat-send-button"
                aria-label="Send message"
                :disabled="busy || String(localDraft || '').trim() === ''"
            >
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
