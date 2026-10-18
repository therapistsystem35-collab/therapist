@php($image = $post->featuredImage)
@php($publishedAt = $post->published_at ?? $post->created_at)
<article class="tl-blog-card">
    <a href="{{ route('blog.show', ['locale' => $locale, 'slug' => $post->slug]) }}" class="tl-blog-card__link">
        @if ($image)
            <x-blog-image :image="$image" class="tl-blog-card__image" sizes="(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw" />
        @endif
        <div class="tl-blog-card__body">
            @if ($post->category)
                <span class="tl-blog-card__category">{{ $post->category->{'name_'.$locale} }}</span>
            @endif
            <h3>{{ $post->title }}</h3>
            <p>{{ $post->excerpt }}</p>
            <span class="tl-blog-card__meta">
                <time datetime="{{ $publishedAt->toAtomString() }}">{{ $publishedAt->locale($locale)->translatedFormat('M j, Y') }}</time>
                <span aria-hidden="true">·</span>
                {{ __('public/blog.minutes', ['count' => $post->readingTime()]) }}
            </span>
        </div>
    </a>
</article>
