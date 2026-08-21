@php
    $waitingListValues = old();
    $nameMax = (int) config('waiting_list.limits.full_name_max', 120);
    $phoneMax = (int) config('waiting_list.limits.phone_max', 30);
    $emailMax = (int) config('waiting_list.limits.email_max', 254);
@endphp

<section class="tl-section tl-section--waiting-list" id="waiting-list" aria-labelledby="tl-waiting-list-heading" data-waiting-list-section>
    <div class="tl-waiting-list tl-reveal">
        <div class="tl-waiting-list__copy">
            <p class="tl-kicker">Early access</p>
            <h2 id="tl-waiting-list-heading">Join the TheraLink waiting list</h2>
            <p class="tl-waiting-list__lead">
                Leave your details and we will reach out when your spot opens. Email is optional.
            </p>
        </div>

        <div data-waiting-list-feedback aria-live="polite">
            @if (session('waiting_list_success'))
                <p class="tl-waiting-list__alert tl-waiting-list__alert--success" role="status">
                    {{ session('waiting_list_success') }}
                </p>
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
            @if (session('waiting_list_success')) hidden @endif
        >
            @csrf

            <div class="tl-waiting-list__grid">
                <div class="tl-waiting-list__field">
                    <label for="waiting-list-full-name">
                        Full name <span class="tl-waiting-list__required">*</span>
                        <span class="tl-waiting-list__limit">max {{ $nameMax }}</span>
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
                        Phone <span class="tl-waiting-list__required">*</span>
                        <span class="tl-waiting-list__limit">max {{ $phoneMax }}</span>
                    </label>
                    <input
                        id="waiting-list-phone"
                        type="tel"
                        name="phone"
                        value="{{ $waitingListValues['phone'] ?? '' }}"
                        autocomplete="tel"
                        minlength="3"
                        maxlength="{{ $phoneMax }}"
                        required
                        placeholder="+961 70 123 456"
                        data-waiting-list-field="phone"
                    >
                    <p class="tl-waiting-list__error" data-waiting-list-error="phone" hidden></p>
                    @error('phone')
                        <p class="tl-waiting-list__error" data-waiting-list-server-error>{{ $message }}</p>
                    @enderror
                </div>

                <div class="tl-waiting-list__field tl-waiting-list__field--full">
                    <label for="waiting-list-email">
                        Email <span class="tl-waiting-list__optional">(optional)</span>
                        <span class="tl-waiting-list__limit">max {{ $emailMax }}</span>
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
                    Join waiting list
                </button>
                <p class="tl-waiting-list__hint">We only use these details to contact you about access. One submission per person.</p>
            </div>
        </form>
    </div>
</section>
