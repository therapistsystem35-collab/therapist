@php
    $canonical = $activeCategory
        ? route('blog.category', ['locale' => $locale, 'slug' => $activeCategory->slug])
        : route('blog.index', ['locale' => $locale]);
    $pageTitle = $activeCategory ? $activeCategory->{'name_'.$locale}.' | '.__('public/blog.seo_title') : __('public/blog.seo_title');
    $description = $activeCategory?->{'description_'.$locale} ?: __('public/blog.seo_description');
    $featuredAt = $featured ? ($featured->published_at ?? $featured->created_at) : null;
@endphp
@component('layouts.blog', ['bodyClass' => 'tl-blog-page', 'publicLocaleUrls' => $publicLocaleUrls])
    @slot('head')
        <x-blog-seo-head
            :title="$pageTitle"
            :description="$description"
            :canonical="$canonical"
            :robots="$searchQuery !== '' ? 'noindex,follow' : 'index,follow'"
            :alternates="config('blog.arabic_enabled') ? ['en' => $publicLocaleUrls['en'], 'ar' => $publicLocaleUrls['ar'], 'x-default' => $publicLocaleUrls['en']] : []"
        />
        <x-blog-collection-json-ld
            :posts="collect([$featured])->filter()->concat($posts->getCollection())"
            :canonical="$canonical"
            :title="$pageTitle"
            :description="$description"
        />
    @endslot

    <main id="main-content" class="tl-blog-main" tabindex="-1">
        <section class="tl-blog-hero" aria-labelledby="blog-hero-heading">
            <div class="tl-blog-container tl-blog-hero__inner">
                <p class="tl-blog-eyebrow">{{ __('public/blog.label') }}</p>
                <h1 id="blog-hero-heading">{{ $activeCategory?->{'name_'.$locale} ?: __('public/blog.heading') }}</h1>
                <p class="tl-blog-hero__lead">{{ $description }}</p>
                <form class="tl-blog-search" method="get" action="{{ $canonical }}" role="search">
                    <label for="blog-search">{{ __('public/blog.search_label') }}</label>
                    <div class="tl-blog-search__row">
                        <input id="blog-search" name="q" type="search" maxlength="100" value="{{ $searchQuery }}" placeholder="{{ __('public/blog.search_placeholder') }}" autocomplete="off" enterkeyhint="search">
                        <button type="submit" class="tl-btn tl-btn--primary">{{ __('public/blog.search_button') }}</button>
                    </div>
                </form>
            </div>
        </section>

        <div class="tl-blog-container tl-blog-content">
            <nav aria-label="{{ __('public/blog.category_nav_label') }}">
                <ul class="tl-blog-categories">
                    <li><a href="{{ route('blog.index', ['locale' => $locale]) }}" @if (! $activeCategory) aria-current="page" @endif>{{ __('public/blog.all_categories') }}</a></li>
                    @foreach ($categories as $category)
                        <li><a href="{{ route('blog.category', ['locale' => $locale, 'slug' => $category->slug]) }}" @if ($activeCategory?->is($category)) aria-current="page" @endif>{{ $category->{'name_'.$locale} }}</a></li>
                    @endforeach
                </ul>
            </nav>

            @if ($searchQuery !== '')
                <h2 class="tl-blog-results-title">{{ __('public/blog.search_results', ['query' => $searchQuery]) }}</h2>
            @endif

            @if ($featured)
                <section class="tl-blog-featured" aria-labelledby="featured-heading">
                    <a class="tl-blog-featured__link" href="{{ route('blog.show', ['locale' => $locale, 'slug' => $featured->slug]) }}">
                        <div class="tl-blog-featured__media">
                            @if ($featured->featuredImage)
                                <x-blog-image :image="$featured->featuredImage" sizes="(min-width: 900px) 55vw, 100vw" />
                            @endif
                        </div>
                        <div class="tl-blog-featured__body">
                            <p class="tl-blog-eyebrow">{{ __('public/blog.featured') }}@if ($featured->category) · {{ $featured->category->{'name_'.$locale} }}@endif</p>
                            <h2 id="featured-heading">{{ $featured->title }}</h2>
                            <p>{{ $featured->excerpt }}</p>
                            <p class="tl-blog-card__meta">{{ __('public/blog.by', ['name' => $featured->author->getFilamentName()]) }} · <time datetime="{{ $featuredAt->toAtomString() }}">{{ $featuredAt->locale($locale)->translatedFormat('M j, Y') }}</time> · {{ __('public/blog.minutes', ['count' => $featured->readingTime()]) }}</p>
                        </div>
                    </a>
                </section>

                @if ($posts->isNotEmpty())
                    <section aria-labelledby="latest-heading">
                        <h2 id="latest-heading" class="tl-sr-only">{{ __('public/blog.latest_articles') }}</h2>
                        <div class="tl-blog-grid">
                            @foreach ($posts as $post)
                                @include('public.blog.partials.card', ['post' => $post])
                            @endforeach
                        </div>
                    </section>
                    <div class="tl-blog-pagination">{{ $posts->onEachSide(1)->links('public.blog.partials.pagination') }}</div>
                @endif
            @else
                <section class="tl-blog-empty">
                    <h2>{{ $searchQuery !== '' ? __('public/blog.search_empty_title') : __('public/blog.empty_title') }}</h2>
                    <p>{{ $searchQuery !== '' ? __('public/blog.search_empty_copy') : __('public/blog.empty_copy') }}</p>
                    @if ($searchQuery !== '')<a class="tl-btn tl-btn--primary" href="{{ $canonical }}">{{ __('public/blog.clear_search') }}</a>@endif
                </section>
            @endif
        </div>

        <section class="tl-section tl-section--close" aria-labelledby="blog-close-heading">
            <div class="tl-close">
                <h2 id="blog-close-heading">{{ __('public/blog.cta_title') }}</h2>
                <p>{{ __('public/blog.cta_copy') }}</p>
                <div class="tl-close__actions">
                    <a class="tl-btn tl-btn--primary" href="{{ route('contact.show', ['locale' => $locale]) }}">{{ __('public/blog.start_trial') }}</a>
                    <a class="tl-btn tl-close__secondary" href="{{ route('public.home', ['locale' => $locale]).'#features' }}">{{ __('public/blog.see_features') }}</a>
                </div>
            </div>
        </section>
    </main>
@endcomponent
