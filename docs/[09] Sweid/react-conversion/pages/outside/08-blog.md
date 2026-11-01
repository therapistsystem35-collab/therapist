# X8 — Blog

**Decision A.** The public blog stays Blade, for the same reason as the marketing pages. The index, a category, and an article print their title, description, canonical URL, and JSON-LD in the first HTML response. Search with `?q=` stays `noindex`.

There is no `/next` host.

| Page | Live URL | View |
|---|---|---|
| Index | `GET /{en\|ar}/blog` | `resources/views/public/blog/index.blade.php` |
| Category | `GET /{en\|ar}/blog/category/{slug}` | the same index view |
| Article | `GET /{en\|ar}/blog/{slug}` | `resources/views/public/blog/show.blade.php` |
| Feed | `GET /{en\|ar}/blog/feed` | `BlogSeoController` (not HTML) |
| Preview | `GET /blog-preview/{post}` | signed, admin only, `noindex` |

Layout: `resources/views/layouts/blog.blade.php`. CSS: `css/filament/public/home.css` then `css/filament/public/blog.css`. Images stay `GET /media/blog/{postUuid}/{imageUuid}/{hero\|card}.webp`.

Pagination and the search form stay ordinary links and GET forms. Arabic blog URLs follow `config('blog.arabic_enabled')` and `RedirectArabicBlog`, including what `sitemap.xml` and `llms.txt` list.
