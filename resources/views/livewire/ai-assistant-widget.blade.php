<div
    wire:show="visible"
    x-data="{
        open: @entangle('open'),
        messages: @js($messages),
        localDraft: '',
        thinking: false,
        streaming: false,
        busy: false,
        patientMode: @js($this->isPatientMode),
        async submit(prompt) {
            const text = String(typeof prompt === 'string' ? prompt : (this.localDraft || '')).trim();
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
                this.clearToolStatus();
                await this.streamReply(typeof reply === 'string' ? reply : '');
                this.messages = Array.isArray($wire.messages) ? [...$wire.messages] : this.messages;
                this.$nextTick(() => this.scrollToBottom());
            } catch (e) {
                this.thinking = false;
                this.clearToolStatus();
                this.messages.push({
                    role: 'assistant',
                    text: 'Copilot is temporarily unavailable. Please try again in a moment.',
                });
            } finally {
                this.thinking = false;
                this.streaming = false;
                this.busy = false;
                this.clearToolStatus();
                this.$nextTick(() => this.scrollToBottom());
            }
        },
        clearToolStatus() {
            const stream = this.$root.querySelector('.ai-chat-progress__stream');
            if (stream) {
                stream.innerHTML = '';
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
            aria-live="polite"
        >
            <div class="ai-chat-messages__thread" wire:ignore>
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
                        Ask about <span x-text="patientMode ? 'this patient' : 'your practice'"></span>, or pick a common question.
                    </p>

                    <div class="ai-chat-suggestions" role="group" aria-label="Common questions">
                        <template x-if="!patientMode">
                            <div class="ai-chat-suggestions__grid">
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('How many patients do I have?')"
                                >
                                    <x-heroicon-o-users class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Patients</span>
                                    <span class="ai-chat-suggestion__hint">Total count</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('How many open cases do I have?')"
                                >
                                    <x-heroicon-o-folder-open class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Open cases</span>
                                    <span class="ai-chat-suggestion__hint">Active caseload</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('What is on my schedule today?')"
                                >
                                    <x-heroicon-o-calendar-days class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Today</span>
                                    <span class="ai-chat-suggestion__hint">Today’s schedule</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('Show my missed appointments')"
                                >
                                    <x-heroicon-o-exclamation-triangle class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Missed</span>
                                    <span class="ai-chat-suggestion__hint">No-shows</span>
                                </button>
                            </div>
                        </template>
                        <template x-if="patientMode">
                            <div class="ai-chat-suggestions__grid">
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('Summarize this patient')"
                                >
                                    <x-heroicon-o-user class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Summary</span>
                                    <span class="ai-chat-suggestion__hint">Patient overview</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('What is the diagnosis for this patient?')"
                                >
                                    <x-heroicon-o-clipboard-document-list class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Diagnosis</span>
                                    <span class="ai-chat-suggestion__hint">Current diagnosis</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('What is on my schedule today?')"
                                >
                                    <x-heroicon-o-calendar-days class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Today</span>
                                    <span class="ai-chat-suggestion__hint">Today’s schedule</span>
                                </button>
                                <button
                                    type="button"
                                    class="ai-chat-suggestion"
                                    :disabled="busy"
                                    @click="submit('Show the last session for this patient')"
                                >
                                    <x-heroicon-o-document-text class="ai-chat-suggestion__icon" />
                                    <span class="ai-chat-suggestion__label">Last session</span>
                                    <span class="ai-chat-suggestion__hint">Most recent visit</span>
                                </button>
                            </div>
                        </template>
                    </div>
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
            </div>

            <div
                class="ai-chat-message ai-chat-message--assistant ai-chat-wait"
                x-show="thinking"
                x-cloak
                aria-live="polite"
                aria-label="Copilot is working"
            >
                <div class="ai-chat-typing ai-chat-wait__dots" aria-hidden="true">
                    <span class="ai-chat-typing__dot"></span>
                    <span class="ai-chat-typing__dot"></span>
                    <span class="ai-chat-typing__dot"></span>
                </div>
                <div class="ai-chat-progress" aria-hidden="true">
                    <div wire:stream="copilotToolStatus" class="ai-chat-progress__stream"></div>
                </div>
            </div>
        </div>

        <form @submit.prevent="submit()" class="ai-chat-form">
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
                    function syncPatientMode() {
                        var root = document.querySelector('.ai-chat-root');
                        if (!root || !window.Alpine || typeof Alpine.$data !== 'function') {
                            return;
                        }

                        var data = Alpine.$data(root);
                        if (data) {
                            data.patientMode = !!$wire.isPatientMode;
                        }
                    }

                    function announceCurrentPage() {
                        var marker = document.querySelector('[data-ai-assistant-page]');
                        var page = marker ? marker.getAttribute('data-ai-assistant-page') : '';
                        var raw = marker ? marker.getAttribute('data-ai-assistant-context') : null;
                        var ctx = {};
                        if (raw) {
                            try {
                                ctx = JSON.parse(raw);
                            } catch (e) {
                                ctx = {};
                            }
                        }

                        Promise.resolve($wire.setCurrentPage(page || ''))
                            .then(function () {
                                return $wire.setPageContext(ctx || {});
                            })
                            .then(syncPatientMode);
                    }

                    document.addEventListener('livewire:navigated', announceCurrentPage);
                    announceCurrentPage();
                })();
            </script>
        @endscript
    </div>
</div>
