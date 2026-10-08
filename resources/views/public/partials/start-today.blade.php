{{-- Full-width closer. Pattern fill is one non-tiling field so each letter samples a different patch. --}}
<section class="tl-section tl-section--start" id="start-today" aria-labelledby="tl-start-heading">
    <div class="tl-start tl-reveal">
        <div class="tl-start__stage">
            <div class="tl-start__word">
            <h2 id="tl-start-heading" class="tl-start__headline">{{ __('public/features.start_today_heading') }}</h2>

            <div class="tl-start__ornaments" aria-hidden="true">
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 1.6%; --tl-y: 76%; --tl-s: 4.2%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <path fill="#7EC8B4" d="M24 2 26.8 16.4 40.6 10.2 31.6 21.4 46 24 31.6 26.6 40.6 37.8 26.8 31.6 24 46 21.2 31.6 7.4 37.8 16.4 26.6 2 24 16.4 21.4 7.4 10.2 21.2 16.4Z"/>
                    </svg>
                </span>
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 41%; --tl-y: 58%; --tl-s: 3.4%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <path fill="#6EACD5" d="M24 6 26.2 18 38 14 29.5 23.2 42 26 29.5 28.8 38 38 26.2 34 24 46 21.8 34 10 38 18.5 28.8 6 26 18.5 23.2 10 14 21.8 18Z"/>
                    </svg>
                </span>
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 60%; --tl-y: 16%; --tl-s: 4.2%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <circle cx="24" cy="24" r="11" fill="#6EACD5"/>
                        <ellipse cx="20" cy="20" rx="3.2" ry="2" fill="#E8F6FB"/>
                    </svg>
                </span>
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 23%; --tl-y: 8%; --tl-s: 5.2%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <g transform="translate(24 24)">
                            <ellipse cy="-9" rx="4" ry="7" fill="#7EC8B4"/>
                            <ellipse cx="8.6" cy="-2.8" rx="4" ry="7" transform="rotate(72 8.6 -2.8)" fill="#6EACD5"/>
                            <ellipse cx="5.3" cy="7.3" rx="4" ry="7" transform="rotate(144 5.3 7.3)" fill="#A8DCC8"/>
                            <ellipse cx="-5.3" cy="7.3" rx="4" ry="7" transform="rotate(216 -5.3 7.3)" fill="#7EC8B4"/>
                            <ellipse cx="-8.6" cy="-2.8" rx="4" ry="7" transform="rotate(288 -8.6 -2.8)" fill="#6EACD5"/>
                            <circle r="3" fill="#FAF9F6"/>
                        </g>
                    </svg>
                </span>
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 34%; --tl-y: 72%; --tl-s: 4.4%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <g transform="translate(24 24) scale(0.92)">
                            <ellipse cy="-9" rx="4" ry="7" fill="#9BC5E2"/>
                            <ellipse cx="8.6" cy="-2.8" rx="4" ry="7" transform="rotate(72 8.6 -2.8)" fill="#7EC8B4"/>
                            <ellipse cx="5.3" cy="7.3" rx="4" ry="7" transform="rotate(144 5.3 7.3)" fill="#6EACD5"/>
                            <ellipse cx="-5.3" cy="7.3" rx="4" ry="7" transform="rotate(216 -5.3 7.3)" fill="#AEDBCE"/>
                            <ellipse cx="-8.6" cy="-2.8" rx="4" ry="7" transform="rotate(288 -8.6 -2.8)" fill="#A8DCC8"/>
                            <circle r="3" fill="#FAF9F6"/>
                        </g>
                    </svg>
                </span>
                <span class="tl-start__mark tl-start__mark--latin" style="--tl-x: 92%; --tl-y: 16%; --tl-s: 4.8%;">
                    <svg viewBox="0 0 48 48" fill="none">
                        <g transform="translate(24 24) rotate(18)">
                            <ellipse cy="-9" rx="4" ry="7" fill="#AEDBCE"/>
                            <ellipse cx="8.6" cy="-2.8" rx="4" ry="7" transform="rotate(72 8.6 -2.8)" fill="#9BC5E2"/>
                            <ellipse cx="5.3" cy="7.3" rx="4" ry="7" transform="rotate(144 5.3 7.3)" fill="#6EACD5"/>
                            <ellipse cx="-5.3" cy="7.3" rx="4" ry="7" transform="rotate(216 -5.3 7.3)" fill="#A8DCC8"/>
                            <ellipse cx="-8.6" cy="-2.8" rx="4" ry="7" transform="rotate(288 -8.6 -2.8)" fill="#7EC8B4"/>
                            <circle r="3" fill="#FAF9F6"/>
                        </g>
                    </svg>
                </span>
            </div>
            </div>
        </div>

        <p class="tl-start__sub">
            {{ __('public/features.start_today_sub_line_1') }}<br class="tl-start__sub-break">
            {{ __('public/features.start_today_sub_line_2') }}
        </p>

        <div class="tl-start__actions">
            <a href="{{ route('public.home', ['locale' => $locale ?? 'en']) }}#waiting-list" class="tl-start__btn tl-start__btn--primary">
                {{ __('public/features.start_today_signup') }}
            </a>
            <a href="{{ route('contact.show', ['locale' => $locale ?? 'en']) }}" class="tl-start__btn tl-start__btn--secondary">
                {{ __('public/features.start_today_demo') }}
            </a>
        </div>
    </div>

    <div class="tl-start__stairs" aria-hidden="true">
        <div class="tl-start__stairs-track">
            @for ($step = 0; $step < 8; $step++)
                <span class="tl-start__stair" style="--i: {{ $step }}"></span>
            @endfor
        </div>
    </div>
</section>
