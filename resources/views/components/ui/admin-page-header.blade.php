@props([
    'title' => '',
    'subtitle' => null,
])

<header {{ $attributes->merge(['class' => 'admin-page-header']) }}>
    <div class="admin-page-header__main">
        @isset($leading)
            <div class="admin-page-header__leading">
                {{ $leading }}
            </div>
        @endisset

        <div class="admin-page-header__copy">
            <div class="admin-page-header__title-row">
                <h1 class="admin-page-header__title">
                    @isset($heading)
                        {{ $heading }}
                    @else
                        {{ $title }}
                    @endisset
                </h1>

                @isset($meta)
                    <div class="admin-page-header__meta">
                        {{ $meta }}
                    </div>
                @endisset
            </div>

            @if (filled($subtitle))
                <p class="admin-page-header__subtitle">{{ $subtitle }}</p>
            @endif
        </div>
    </div>

    @isset($actions)
        <div class="admin-page-header__actions">
            {{ $actions }}
        </div>
    @endisset
</header>
