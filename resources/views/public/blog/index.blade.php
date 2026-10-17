@php
    $canonical = $activeCategory
        ? route('blog.category', ['locale' => $locale, 'slug' => $activeCategory->slug])
        : route('blog.index', ['locale' => $locale]);
    $pageTitle = $activeCategory ? $activeCategory->{'name_'.$locale}.' | '.__('public/blog.seo_title') : __('public/blog.seo_title');
    $description = $activeCategory?->{'description_'.$locale} ?: __('public/blog.seo_description');
@endphp
@component('layouts.blog', ['bodyClass' => 'tl-blog-page', 'publicLocaleUrls' => $publicLocaleUrls])
    @slot('head')
        <x-blog-seo-head
            :title="$pageTitle"
            :description="$description"
            :canonical="$canonical"
            :robots="$searchQuery !== '' ? 'noindex,follow' : 'index,follow'"
            :alternates="['en' => $publicLocaleUrls['en'], 'ar' => $publicLocaleUrls['ar'], 'x-default' => $publicLocaleUrls['en']]"
        />
        <x-blog-collection-json-ld
            :posts="collect([$featured])->filter()->concat($posts->getCollection())"
            :canonical="$canonical"
            :title="$pageTitle"
            :description="$description"
        />
    @endslot

    <main id="main-content" class="tl-blog-main">
        <section class="tl-blog-hero">
            <div class="tl-blog-container tl-blog-hero__inner">
                <p class="tl-blog-eyebrow">{{ __('public/blog.label') }}</p>
                <h1>{{ $activeCategory?->{'name_'.$locale} ?: __('public/blog.heading') }}</h1>
                <p class="tl-blog-hero__intro">{{ $description }}</p>
                <form class="tl-blog-search" method="get" action="{{ $canonical }}" role="search">
                    <label for="blog-search">{{ __('public/blog.search_label') }}</label>
                    <div class="tl-blog-search__row">
                        <input id="blog-search" name="q" type="search" maxlength="100" value="{{ $searchQuery }}" placeholder="{{ __('public/blog.search_placeholder') }}">
                        <button type="submit">{{ __('public/blog.search_button') }}</button>
                    </div>
                </form>
            </div>
        </section>

        <div class="tl-blog-container tl-blog-content">
            <nav class="tl-blog-categories" aria-label="{{ __('public/blog.search_label') }}">
                <a href="{{ route('blog.index', ['locale' => $locale]) }}" @if (! $activeCategory) aria-current="page" @endif>{{ __('public/blog.all_categories') }}</a>
                @foreach ($categories as $category)
                    <a href="{{ route('blog.category', ['locale' => $locale, 'slug' => $category->slug]) }}" @if ($activeCategory?->is($category)) aria-current="page" @endif>{{ $category->{'name_'.$locale} }}</a>
                @endforeach
            </nav>

            @if ($searchQuery !== '')
                <h2 class="tl-blog-results-title">{{ __('public/blog.search_results', ['query' => $searchQuery]) }}</h2>
            @endif

            @if ($featured)
                <section class="tl-blog-featured" aria-labelledby="featured-heading">
                    <div class="tl-blog-featured__media">
                        @if ($featured->featuredImage)
                            <x-blog-image :image="$featured->featuredImage" sizes="(max-width: 800px) 100vw, 55vw" />
                        @endif
                    </div>
                    <div class="tl-blog-featured__body">
                        <p class="tl-blog-eyebrow">{{ __('public/blog.featured') }}</p>
                        @if ($featured->category)<p class="tl-blog-featured__category">{{ $featured->category->{'name_'.$locale} }}</p>@endif
                        <h2 id="featured-heading"><a href="{{ route('blog.show', ['locale' => $locale, 'slug' => $featured->slug]) }}">{{ $featured->title }}</a></h2>
                        <p>{{ $featured->excerpt }}</p>
                        <p class="tl-blog-card__meta">{{ __('public/blog.by', ['name' => $featured->author->getFilamentName()]) }} · <time datetime="{{ $featured->published_at->toAtomString() }}">{{ $featured->published_at->locale($locale)->translatedFormat('M j, Y') }}</time> · {{ __('public/blog.minutes', ['count' => $featured->readingTime()]) }}</p>
                    </div>
                </section>

                @if ($posts->isNotEmpty())
                    <section class="tl-blog-grid">
                        @foreach ($posts as $post)
                            @include('public.blog.partials.card', ['post' => $post])
                        @endforeach
                    </section>
                    <div class="tl-blog-pagination">{{ $posts->onEachSide(1)->links('pagination::tailwind') }}</div>
                @endif
            @else
                <section class="tl-blog-empty">
                    <h2>{{ $searchQuery !== '' ? __('public/blog.search_empty_title') : __('public/blog.empty_title') }}</h2>
                    <p>{{ $searchQuery !== '' ? __('public/blog.search_empty_copy') : __('public/blog.empty_copy') }}</p>
                    @if ($searchQuery !== '')<a href="{{ $canonical }}">{{ __('public/blog.clear_search') }}</a>@endif
                </section>
            @endif
        </div>

        <section class="tl-blog-cta">
            <div class="tl-blog-container">
                <h2>{{ __('public/blog.cta_title') }}</h2>
                <p>{{ __('public/blog.cta_copy') }}</p>
                <div><a class="tl-btn tl-btn--primary" href="{{ url('/register') }}">{{ __('public/blog.start_trial') }}</a><a class="tl-btn tl-btn--secondary" href="{{ route('public.home', ['locale' => $locale]).'#features' }}">{{ __('public/blog.see_features') }}</a></div>
            </div>
        </section>
    </main>
@endcomponent
