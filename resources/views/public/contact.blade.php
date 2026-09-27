<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contact TheraLink | Request access</title>
    <meta
        name="description"
        content="Contact TheraLink to request access for your physiotherapy practice."
    >
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/filament/public/contact.css') }}">
</head>
<body class="tl-contact-page">
    <a class="tl-skip-link" href="#main-content">Skip to content</a>

    <header class="tl-nav" aria-label="Primary navigation">
        <a class="tl-nav__logo" href="{{ url('/home') }}" aria-label="TheraLink home">
            <span class="tl-nav__mark" aria-hidden="true"></span>
            <span>Thera<span>Link</span></span>
        </a>

        <nav class="tl-nav__links">
            <a href="{{ url('/home') }}#features">Features</a>
            <a href="{{ url('/home') }}#pricing">Pricing</a>
            <a href="{{ url('/home') }}#about">About</a>
            <a href="{{ url('/contact') }}" class="tl-nav__current" aria-current="page">Contact</a>
            <a href="{{ url('/login') }}" class="tl-btn tl-btn--nav">Sign in</a>
        </nav>
    </header>

    <main id="main-content" class="tl-contact-main">
        <div class="tl-contact-shell">
            <section class="tl-contact-intro" aria-labelledby="tl-contact-heading">
                <p class="tl-kicker">For physiotherapy practices</p>
                <h1 id="tl-contact-heading">Let&rsquo;s make care easier to connect.</h1>
                <p class="tl-contact-intro__lead">
                    Tell us about your practice and what you need from TheraLink. We&rsquo;ll review your request and reply to the email you provide.
                </p>

                <ul class="tl-contact-points" aria-label="What to expect">
                    <li>
                        <span class="tl-contact-points__mark" aria-hidden="true"></span>
                        <span>
                            <strong>A direct conversation</strong>
                            Share the goals, workflow, or access needs that matter to your practice.
                        </span>
                    </li>
                    <li>
                        <span class="tl-contact-points__mark" aria-hidden="true"></span>
                        <span>
                            <strong>A considered next step</strong>
                            We&rsquo;ll respond with the most relevant path for exploring TheraLink.
                        </span>
                    </li>
                </ul>
            </section>

            <section class="tl-contact-card" aria-labelledby="tl-contact-form-heading">
                <div class="tl-contact-card__header">
                    <p class="tl-kicker">Contact us</p>
                    <h2 id="tl-contact-form-heading">Request access</h2>
                    <p>There is no self-service signup. Send us a note and we&rsquo;ll help with the next step.</p>
                </div>

                @if (session('contact_success'))
                    <div class="tl-contact-alert tl-contact-alert--success" role="status" aria-live="polite">
                        <span class="tl-contact-alert__icon" aria-hidden="true">&#10003;</span>
                        <div>
                            <strong>Message sent.</strong>
                            <p>Thanks for reaching out. We&rsquo;ll be in touch soon.</p>
                        </div>
                    </div>
                @endif

                @if (session('contact_error'))
                    <div class="tl-contact-alert tl-contact-alert--error" role="alert">
                        <span class="tl-contact-alert__icon" aria-hidden="true">!</span>
                        <div>
                            <strong>We couldn&rsquo;t send your message.</strong>
                            <p>We couldn&rsquo;t send your message right now. Please try again later.</p>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="tl-contact-validation" role="alert" aria-labelledby="tl-contact-validation-heading">
                        <strong id="tl-contact-validation-heading">Please check the highlighted fields.</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form class="tl-contact-form" method="POST" action="{{ route('contact.store') }}">
                    @csrf

                    <div class="tl-contact-honeypot" aria-hidden="true">
                        <label for="contact-website">Website</label>
                        <input
                            id="contact-website"
                            name="website"
                            type="text"
                            tabindex="-1"
                            autocomplete="off"
                        >
                    </div>

                    <div class="tl-contact-field">
                        <label for="contact-name">Name <span aria-hidden="true">*</span></label>
                        <input
                            id="contact-name"
                            class="tl-contact-control @error('name') is-invalid @enderror"
                            name="name"
                            type="text"
                            value="{{ old('name') }}"
                            minlength="2"
                            maxlength="120"
                            autocomplete="name"
                            required
                            @error('name') aria-invalid="true" aria-describedby="contact-name-error" @enderror
                        >
                        @error('name')
                            <p class="tl-contact-field__error" id="contact-name-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="tl-contact-field">
                        <label for="contact-email">Email <span aria-hidden="true">*</span></label>
                        <input
                            id="contact-email"
                            class="tl-contact-control @error('email') is-invalid @enderror"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            maxlength="254"
                            inputmode="email"
                            autocomplete="email"
                            spellcheck="false"
                            required
                            @error('email') aria-invalid="true" aria-describedby="contact-email-error" @enderror
                        >
                        @error('email')
                            <p class="tl-contact-field__error" id="contact-email-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="tl-contact-field">
                        <label for="contact-message">Message <span aria-hidden="true">*</span></label>
                        <textarea
                            id="contact-message"
                            class="tl-contact-control tl-contact-control--textarea @error('message') is-invalid @enderror"
                            name="message"
                            rows="7"
                            minlength="10"
                            maxlength="5000"
                            aria-describedby="contact-message-help{{ $errors->has('message') ? ' contact-message-error' : '' }}"
                            required
                            @error('message') aria-invalid="true" @enderror
                        >{{ old('message') }}</textarea>
                        <p class="tl-contact-field__help" id="contact-message-help">Include anything that will help us understand your practice and request.</p>
                        @error('message')
                            <p class="tl-contact-field__error" id="contact-message-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="tl-contact-form__footer">
                        <p><span aria-hidden="true">*</span> Required fields</p>
                        <button class="tl-btn tl-btn--primary tl-contact-submit" type="submit">Send request</button>
                    </div>
                </form>
            </section>
        </div>
    </main>

    <footer class="tl-footer">
        <p>&copy; {{ date('Y') }} TheraLink. All rights reserved.</p>
    </footer>
</body>
</html>
