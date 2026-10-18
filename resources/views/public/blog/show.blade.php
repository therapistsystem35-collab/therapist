@php
    $image = $post->featuredImage;
    $imageUrl = $image ? app(\App\Domains\Blog\Services\BlogContentRenderer::class)->imageUrl($image) : null;
    $canonical = route('blog.show', ['locale' => $locale, 'slug' => $post->slug]);
    $alternates = [$locale => $canonical];
    if ($translation && config('blog.arabic_enabled')) {
        $alternates[$translation->locale] = route('blog.show', ['locale' => $translation->locale, 'slug' => $translation->slug]);
        $alternates['x-default'] = $post->locale === 'en' ? $canonical : $alternates['en'];
    }
    if (! config('blog.arabic_enabled')) {
        $alternates = [];
    }
    $isPreview = $isPreview ?? false;
    $publishedAt = $post->published_at ?? $post->created_at;
    $cta = __('public/blog.category_ctas.'.($post->category?->slug ?? ''));
    if (! is_array($cta)) {
        $cta = ['title' => __('public/blog.generic_cta_title'), 'copy' => __('public/blog.generic_cta_copy')];
    }
@endphp
@component('layouts.blog', ['bodyClass' => 'tl-blog-page tl-blog-article-page', 'publicLocaleUrls' => $publicLocaleUrls, 'articleFont' => true])
    @slot('head')
        <x-blog-seo-head
            :title="$post->meta_title ?: $post->title"
            :description="$post->meta_description ?: $post->excerpt"
            :canonical="$canonical"
            :robots="$isPreview ? 'noindex,nofollow' : $post->robots"
            type="article"
            :image="$imageUrl"
            :image-width="$image?->variantDimensions('hero')['width']"
            :image-height="$image?->variantDimensions('hero')['height']"
            :alternates="$alternates"
        />
        <x-blog-article-json-ld
            :post="$post"
            :canonical="$canonical"
            :image-url="$imageUrl"
            :image-width="$image?->variantDimensions('hero')['width']"
            :image-height="$image?->variantDimensions('hero')['height']"
        />
    @endslot

    <main id="main-content" class="tl-blog-main" tabindex="-1">
        <article class="tl-article">
            <header class="tl-article-hero">
              <div class="tl-blog-container">
                @if ($isPreview)<p class="tl-article__preview-notice" role="note">{{ __('public/blog.preview_notice') }}</p>@endif
                <nav class="tl-article__breadcrumbs" aria-label="{{ __('public/blog.breadcrumb_label') }}">
                    <a href="{{ route('public.home', ['locale' => $locale]) }}">{{ __('public/blog.home') }}</a>
                    <span aria-hidden="true">/</span>
                    <a href="{{ route('blog.index', ['locale' => $locale]) }}">{{ __('public/blog.blog') }}</a>
                    @if ($post->category)
                        <span aria-hidden="true">/</span>
                        <a href="{{ route('blog.category', ['locale' => $locale, 'slug' => $post->category->slug]) }}">{{ $post->category->{'name_'.$locale} }}</a>
                    @endif
                </nav>
                @if ($post->category)<a class="tl-article__category" href="{{ route('blog.category', ['locale' => $locale, 'slug' => $post->category->slug]) }}">{{ $post->category->{'name_'.$locale} }}</a>@endif
                <h1>{{ $post->title }}</h1>
                <div class="tl-article__byline">
                    <span>{{ __('public/blog.by', ['name' => $post->author->getFilamentName()]) }}</span>
                    @if ($post->reviewer_name)
                        <span>{{ __('public/blog.reviewed_by', ['name' => trim($post->reviewer_name.' '.$post->reviewer_credentials)]) }}</span>
                    @endif
                    <time datetime="{{ $publishedAt->toAtomString() }}">{{ $isPreview && ! $post->published_at ? __('public/blog.draft_label') : __('public/blog.published', ['date' => $publishedAt->locale($locale)->translatedFormat('M j, Y')]) }}</time>
                    @if ($post->content_updated_at)
                        <time datetime="{{ $post->content_updated_at->toAtomString() }}">{{ __('public/blog.updated', ['date' => $post->content_updated_at->locale($locale)->translatedFormat('M j, Y')]) }}</time>
                    @endif
                    <span>{{ __('public/blog.minutes', ['count' => $post->readingTime()]) }}</span>
                </div>
              </div>
            </header>

            @if ($image)
                <div class="tl-article__cover tl-blog-container">
                    <x-blog-image :image="$image" class="tl-article__cover-image" eager sizes="(min-width: 1220px) 1076px, 100vw" />
                </div>
            @endif

            <div class="tl-blog-container tl-article__layout">
                <div class="tl-article__column">
                    @if (filled($post->summary))
                        <aside class="tl-article__quick-answer" aria-labelledby="quick-answer-heading">
                            <h2 id="quick-answer-heading">{{ __('public/blog.quick_answer') }}</h2>
                            <p>{{ $post->summary }}</p>
                        </aside>
                    @endif

                    @include('public.blog.partials.toc', ['toc' => $toc, 'variant' => 'mobile'])

                    <div class="tl-article__body">{{ $renderedBody }}</div>

                    @if ($post->faqs)
                        <section class="tl-article__faq" aria-labelledby="faq-heading">
                            <h2 id="faq-heading">{{ __('public/blog.faq') }}</h2>
                            @foreach ($post->faqs as $faq)
                                <details>
                                    <summary>{{ $faq['question'] ?? '' }}</summary>
                                    <p>{{ $faq['answer'] ?? '' }}</p>
                                </details>
                            @endforeach
                        </section>
                    @endif

                    <section class="tl-article__author" aria-labelledby="author-heading">
                        <h2 id="author-heading">{{ __('public/blog.about_author') }}</h2>
                        <p>{{ $post->author->getFilamentName() }}</p>
                        <p>{{ __('public/blog.platform_sentence') }}</p>
                    </section>

                    <aside class="tl-article__cta" aria-labelledby="article-cta-heading">
                        <h2 id="article-cta-heading">{{ $cta['title'] }}</h2>
                        <p>{{ $cta['copy'] }}</p>
                        <a class="tl-btn tl-btn--primary" href="{{ route('contact.show', ['locale' => $locale]) }}">{{ __('public/blog.start_trial') }}</a>
                    </aside>
                </div>

                <aside class="tl-article__toc-col">
                    @include('public.blog.partials.toc', ['toc' => $toc, 'variant' => 'desktop'])
                </aside>
            </div>
        </article>

        @if ($relatedPosts->isNotEmpty())
            <section class="tl-article-related tl-blog-container" aria-labelledby="related-heading">
                <h2 id="related-heading">{{ __('public/blog.related') }}</h2>
                <div class="tl-blog-grid">
                    @foreach ($relatedPosts as $post)
                        @include('public.blog.partials.card', ['post' => $post])
                    @endforeach
                </div>
            </section>
        @endif
    </main>
@endcomponent
