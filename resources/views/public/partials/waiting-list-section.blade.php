@php
    $waitingListValues = old();
    $nameMax = (int) config('waiting_list.limits.full_name_max', 120);
    $phoneMax = (int) config('waiting_list.limits.phone_max', 30);
    $emailMax = (int) config('waiting_list.limits.email_max', 254);
    $waitingListModalOpen = $errors->hasAny(['full_name', 'phone', 'email'])
        || session()->has('waiting_list_success')
        || session()->has('waiting_list_error');
    $waitingListSubmittedName = trim((string) ($waitingListValues['full_name'] ?? ''));
    $waitingListFirstName = $waitingListSubmittedName !== ''
        ? (preg_split('/\s+/', $waitingListSubmittedName)[0] ?? null)
        : null;
    $waitingListSuccessHeadline = $waitingListFirstName
        ? __('marketing.waitlist.success_headline_named', ['name' => $waitingListFirstName])
        : __('marketing.waitlist.success_headline');
@endphp

<section
    class="tl-section tl-section--waiting-list"
    id="waiting-list"
    aria-labelledby="tl-waiting-list-heading"
    data-waiting-list-section
    data-waiting-list-modal
    data-waiting-list-modal-open="{{ $waitingListModalOpen ? 'true' : 'false' }}"
>
    <div class="tl-waiting-list tl-reveal">
        <article class="tl-waiting-list__card">
            <div class="tl-waiting-list__copy">
                <p class="tl-kicker tl-waiting-list__eyebrow">
                    <span class="tl-waiting-list__eyebrow-badge" aria-hidden="true">
                        <x-heroicon-o-bell-alert class="tl-home-icon" width="14" height="14" />
                    </span>
                    <span>{{ __('marketing.waitlist.kicker') }}</span>
                </p>
                <h2 id="tl-waiting-list-heading">{{ __('marketing.waitlist.section_heading') }}</h2>
                <p class="tl-waiting-list__lead">
                    {{ __('marketing.waitlist.launch_copy') }}
                </p>
            </div>

            <button
                type="button"
                class="tl-btn tl-btn--primary tl-waiting-list__trigger"
                data-waiting-list-open
                aria-expanded="{{ $waitingListModalOpen ? 'true' : 'false' }}"
                aria-controls="tl-waiting-list-dialog"
            >
                <span class="tl-waiting-list__trigger-launch" aria-hidden="true">
                    <x-heroicon-o-calendar-days class="tl-home-icon" width="14" height="14" />
                    <span>{{ __('marketing.waitlist.launch_chip') }}</span>
                </span>
                {{ __('marketing.waitlist.join_cta') }}
                <span class="tl-btn__arrow" aria-hidden="true">&rarr;</span>
            </button>
        </article>

        <div
            class="tl-waiting-list__modal-shell"
            data-waiting-list-modal-shell
            @if (! $waitingListModalOpen) hidden @endif
        >
            <button
                type="button"
                class="tl-waiting-list__modal-backdrop"
                data-waiting-list-close
                tabindex="-1"
                aria-label="{{ __('marketing.waitlist.close_dialog_aria_label') }}"
            ></button>

            <div
                class="tl-waiting-list__modal"
                id="tl-waiting-list-dialog"
                data-waiting-list-dialog
                role="dialog"
                aria-modal="true"
                aria-labelledby="tl-waiting-list-modal-heading"
                tabindex="-1"
            >
                <div class="tl-waiting-list__modal-head">
                    <div class="tl-waiting-list__copy tl-waiting-list__copy--modal">
                        <p class="tl-kicker tl-waiting-list__eyebrow">
                            <span class="tl-waiting-list__eyebrow-badge" aria-hidden="true">
                                <x-heroicon-o-bell-alert class="tl-home-icon" width="14" height="14" />
                            </span>
                            <span>{{ __('marketing.waitlist.kicker') }}</span>
                        </p>
                        <h2 id="tl-waiting-list-modal-heading">{{ __('marketing.waitlist.modal_heading') }}</h2>
                        <p class="tl-waiting-list__lead">
                            {{ __('marketing.waitlist.launch_copy') }}
                        </p>
                    </div>

                    <button type="button" class="tl-waiting-list__close" data-waiting-list-close aria-label="{{ __('marketing.waitlist.close_dialog_aria_label') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="tl-waiting-list__modal-body">
                    <div data-waiting-list-feedback aria-live="polite">
                        @if (session('waiting_list_success'))
                            <div class="tl-waiting-list__alert tl-waiting-list__alert--success tl-waiting-list__alert--confirmed" role="status">
                                <p class="tl-waiting-list__alert-eyebrow">{{ __('marketing.waitlist.confirmed_kicker') }}</p>
                                <h3 class="tl-waiting-list__alert-title">{{ $waitingListSuccessHeadline }}</h3>
                                <p class="tl-waiting-list__alert-body">
                                    {{ __('marketing.waitlist.confirmed_copy') }}
                                </p>
                            </div>
                        @endif

                        @if (session('waiting_list_error'))
                            <p class="tl-waiting-list__alert tl-waiting-list__alert--error" role="alert">
                                {{ session('waiting_list_error') }}
                            </p>
                        @endif
                    </div>

                    <form
                        class="tl-waiting-list__form"
                        method="POST"
                        action="{{ route('waiting-list.store') }}"
                        novalidate
                        data-waiting-list-form
                        data-full-name-max="{{ $nameMax }}"
                        data-phone-max="{{ $phoneMax }}"
                        data-email-max="{{ $emailMax }}"
                        data-csrf-token-url="{{ route('csrf-token') }}"
                        @if (session('waiting_list_success')) hidden @endif
                    >
                        @csrf

                        <div class="tl-waiting-list__grid">
                            <div class="tl-waiting-list__field">
                                <label for="waiting-list-full-name">
                                    {{ __('marketing.waitlist.full_name_label') }} <span class="tl-waiting-list__required">{{ __('marketing.waitlist.required_marker') }}</span>
                                </label>
                                <input
                                    id="waiting-list-full-name"
                                    type="text"
                                    name="full_name"
                                    value="{{ $waitingListValues['full_name'] ?? '' }}"
                                    autocomplete="name"
                                    minlength="2"
                                    maxlength="{{ $nameMax }}"
                                    required
                                    data-waiting-list-field="full_name"
                                >
                                <p class="tl-waiting-list__error" data-waiting-list-error="full_name" hidden></p>
                                @error('full_name')
                                    <p class="tl-waiting-list__error" data-waiting-list-server-error>{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="tl-waiting-list__field">
                                <label for="waiting-list-phone">
                                    {{ __('marketing.waitlist.phone_label') }} <span class="tl-waiting-list__required">{{ __('marketing.waitlist.required_marker') }}</span>
                                </label>
                                <x-phone-country-input-static
                                    id="waiting-list-phone"
                                    name="phone"
                                    :value="$waitingListValues['phone'] ?? ''"
                                    class="tl-waiting-list__phone-local"
                                    :e164-max="$phoneMax"
                                    :placeholder="__('marketing.waitlist.phone_placeholder')"
                                    describedby="{{ $errors->has('phone') ? 'waiting-list-phone-error' : null }}"
                                    :invalid="$errors->has('phone')"
                                />
                                <p class="tl-waiting-list__error" data-waiting-list-error="phone" hidden></p>
                                @error('phone')
                                    <p id="waiting-list-phone-error" class="tl-waiting-list__error" data-waiting-list-server-error>{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="tl-waiting-list__field tl-waiting-list__field--full">
                                <label for="waiting-list-email">
                                    {{ __('marketing.waitlist.email_label') }} <span class="tl-waiting-list__optional">{{ __('marketing.waitlist.optional_label') }}</span>
                                </label>
                                <input
                                    id="waiting-list-email"
                                    type="email"
                                    name="email"
                                    value="{{ $waitingListValues['email'] ?? '' }}"
                                    autocomplete="email"
                                    maxlength="{{ $emailMax }}"
                                    data-waiting-list-field="email"
                                >
                                <p class="tl-waiting-list__error" data-waiting-list-error="email" hidden></p>
                                @error('email')
                                    <p class="tl-waiting-list__error" data-waiting-list-server-error>{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="tl-waiting-list__actions">
                            <button type="submit" class="tl-btn tl-btn--primary" data-waiting-list-submit>
                                {{ __('marketing.waitlist.join_cta') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
