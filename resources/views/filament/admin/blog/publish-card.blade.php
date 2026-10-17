@php
    use App\Domains\Blog\Enums\BlogPostStatus;

    $isPublished = $record?->status === BlogPostStatus::Published;
    $exists = $record !== null;
    $fmt = fn ($date) => $date ? $date->timezone('Asia/Beirut')->format('M j, Y · H:i') : null;
@endphp
<div
    class="blog-publish"
    x-data="{
        items: @js($items),
        words(t) { t = (t || '').trim(); return t === '' ? 0 : t.split(/\s+/).length; },
        get done() {
            const d = $wire.data || {};
            return {
                title: !!(d.title || '').trim(),
                body: !!(d.body || '').trim(),
                category: !!d.blog_category_id,
                featured_image: (!!d.featured_existing || Object.keys(d.featured_image || {}).length > 0) && !!(d.featured_alt || '').trim(),
            };
        },
        get missing() { return this.items.filter((i) => !this.done[i.key]); },
        get hint() { return this.missing.length ? 'Still needed: ' + this.missing.map((i) => i.label.toLowerCase()).join(', ') + '.' : 'Everything is ready to publish.'; },
        get readingTime() { return Math.max(1, Math.ceil(this.words(($wire.data || {}).body) / 200)); },
    }"
>
    <div class="blog-publish__status">
        <x-filament::badge :color="$isPublished ? 'success' : 'gray'" :icon="$isPublished ? 'heroicon-m-globe-alt' : 'heroicon-m-pencil-square'">
            {{ $isPublished ? 'Published' : 'Draft' }}
        </x-filament::badge>
        <span class="blog-publish__reading"><span x-text="readingTime"></span> min read</span>
    </div>

    <dl class="blog-publish__dates">
        <div><dt>First published</dt><dd>{{ $fmt($record?->published_at) ?? 'Not published yet' }}</dd></div>
        <div><dt>Content updated</dt><dd>{{ $fmt($record?->content_updated_at) ?? ($isPublished ? 'Not changed since publishing' : '—') }}</dd></div>
    </dl>

    @unless ($isPublished)
        <div class="blog-publish__checklist">
            <p class="blog-publish__checklist-title" id="blog-checklist-title">Before you publish</p>
            <ul aria-labelledby="blog-checklist-title">
                <template x-for="item in items" :key="item.key">
                    <li x-bind:class="done[item.key] ? 'is-done' : ''">
                        <span class="blog-check" aria-hidden="true" x-text="done[item.key] ? '✓' : '○'"></span>
                        <span x-text="item.label"></span>
                        <span class="sr-only" x-text="done[item.key] ? ' — done' : ' — still needed'"></span>
                    </li>
                </template>
            </ul>
        </div>
    @endunless

    <div class="blog-publish__buttons">
        @if ($isPublished)
            <x-filament::button type="button" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="saveDraft">Update</x-filament::button>
            <x-filament::button type="button" color="warning" outlined wire:click="unpublishPost" wire:confirm="Return this post to draft? Its original publication date will be kept.">Unpublish</x-filament::button>
        @else
            <x-filament::button type="button" color="gray" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="saveDraft">Save draft</x-filament::button>
            <span class="blog-publish__publish-wrap" x-bind:title="hint">
                <x-filament::button
                    type="button"
                    wire:click="publishPost"
                    wire:confirm="Publish this post now? It becomes visible on the blog."
                    wire:loading.attr="disabled"
                    wire:target="publishPost"
                    x-bind:disabled="missing.length > 0"
                    x-bind:aria-describedby="missing.length ? 'blog-publish-hint' : null"
                >Publish</x-filament::button>
            </span>
            <p class="blog-publish__hint" id="blog-publish-hint" x-show="missing.length" x-text="hint"></p>
        @endif

        @if ($exists)
            @if ($isPublished)
                <x-filament::link tag="a" icon="heroicon-o-arrow-top-right-on-square" target="_blank" rel="noopener" :href="route('blog.show', ['locale' => $record->locale, 'slug' => $record->slug])">View on site</x-filament::link>
            @endif
            <x-filament::link tag="a" icon="heroicon-o-eye" target="_blank" rel="noopener" :href="route('blog.preview.open', ['post' => $record->uuid])">Preview</x-filament::link>
        @else
            <p class="blog-publish__hint">Save the draft once to unlock Preview.</p>
        @endif
    </div>
</div>
