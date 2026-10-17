@php($image = $post->featuredImage)
<article class="tl-blog-card">
    <a href="{{ route('blog.show', ['locale' => $locale, 'slug' => $post->slug]) }}" class="tl-blog-card__link">
        @if ($image)
            <x-blog-image :image="$image" class="tl-blog-card__image" sizes="(max-width: 720px) 100vw, (max-width: 1100px) 50vw, 33vw" />
        @endif
        <div class="tl-blog-card__body">
            @if ($post->category)
                <span class="tl-blog-card__category">{{ $post->category->{'name_'.$locale} }}</span>
            @endif
            <h2>{{ $post->title }}</h2>
            <p>{{ $post->excerpt }}</p>
            <span class="tl-blog-card__meta">
                <time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->locale($locale)->translatedFormat('M j, Y') }}</time>
                <span aria-hidden="true">·</span>
                {{ __('public/blog.minutes', ['count' => $post->readingTime()]) }}
            </span>
        </div>
    </a>
</article>
