<div
    class="blog-serp"
    x-data="{
        host: @js($host),
        get title() {
            const t = ($wire.data.meta_title || $wire.data.title || 'Your post title').trim();
            return t.length > 60 ? t.slice(0, 57).trimEnd() + '…' : t;
        },
        get description() {
            const t = ($wire.data.meta_description || $wire.data.excerpt || 'Your excerpt will appear here.').trim();
            return t.length > 155 ? t.slice(0, 152).trimEnd() + '…' : t;
        },
        get url() { return this.host + ' › ' + ($wire.data.locale || 'en') + ' › blog › ' + ($wire.data.slug || 'your-slug'); },
    }"
    x-bind:dir="$wire.data.locale === 'ar' ? 'rtl' : 'ltr'"
>
    <p class="blog-serp__label">Search preview</p>
    <p class="blog-serp__url" x-text="url" dir="ltr"></p>
    <p class="blog-serp__title" x-text="title"></p>
    <p class="blog-serp__desc" x-text="description"></p>
</div>
