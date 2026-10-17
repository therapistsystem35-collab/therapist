@props(['post', 'canonical', 'imageUrl' => null, 'imageWidth' => null, 'imageHeight' => null])
@php
    $baseUrl = rtrim((string) config('app.url'), '/');
    $breadcrumbs = [
        ['@type' => 'ListItem', 'position' => 1, 'name' => __('public/blog.home'), 'item' => route('public.home', ['locale' => $post->locale])],
        ['@type' => 'ListItem', 'position' => 2, 'name' => __('public/blog.blog'), 'item' => route('blog.index', ['locale' => $post->locale])],
    ];
    if ($post->category) {
        $breadcrumbs[] = ['@type' => 'ListItem', 'position' => count($breadcrumbs) + 1, 'name' => $post->category->{'name_'.$post->locale}, 'item' => route('blog.category', ['locale' => $post->locale, 'slug' => $post->category->slug])];
    }
    $schemas = [
        [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $post->meta_description ?: $post->excerpt,
            'image' => $imageUrl ? ['@type' => 'ImageObject', 'url' => $imageUrl, 'width' => $imageWidth, 'height' => $imageHeight] : null,
            'datePublished' => $post->published_at?->toAtomString(),
            'dateModified' => ($post->content_updated_at ?: $post->published_at)?->toAtomString(),
            'author' => ['@type' => 'Person', 'name' => $post->author->getFilamentName()],
            'publisher' => [
                '@type' => 'Organization', '@id' => $baseUrl.'/#organization',
                'name' => __('public/seo.organization_name'), 'url' => $baseUrl,
                'description' => 'TheraLink is a physiotherapy practice management platform built in Lebanon.',
                'sameAs' => ['https://www.instagram.com/theralink.lb', config('services.theralink.facebook_url', 'https://www.facebook.com/theralink.lb')],
            ],
            'inLanguage' => $post->locale,
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'articleSection' => $post->category?->{'name_'.$post->locale},
        ],
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbs],
    ];
    if (filled($post->faqs)) {
        $schemas[] = [
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => collect($post->faqs)->map(fn ($faq) => [
                '@type' => 'Question', 'name' => (string) ($faq['question'] ?? ''),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string) ($faq['answer'] ?? '')],
            ])->values()->all(),
        ];
    }
@endphp
@foreach ($schemas as $schema)
    <x-blog-json-ld :data="$schema" />
@endforeach
