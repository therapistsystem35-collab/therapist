# X7 — Marketing

**Decision A.** Home, about, contact, and policies stay the Blade pages. They are not app screens. A React document at these URLs would be an empty `<div id="root">` for Google, and each page already prints its title, description, canonical URL, `hreflang`, Open Graph tags, and JSON-LD in the first HTML response.

There is no `/next` host for these pages. English and Arabic stay on the locale prefix, and `dir` stays on the Blade `<html>` tag.

| Page | Live URL | View |
|---|---|---|
| Home | `GET /{en\|ar}/home` | `resources/views/public/home.blade.php` |
| About | `GET /{en\|ar}/about` | `resources/views/public/about.blade.php` |
| Contact | `GET` and `POST /{en\|ar}/contact` | `resources/views/public/contact.blade.php` |
| Policies | `GET /{en\|ar}/policies` | `resources/views/public/policies.blade.php` |

CSS stays the files in `pages/_shared/css-load-order.md` (public home, about, contact, policies). Contact still posts to `ContactController` with the existing throttle and bot protection. The waiting-list post stays `POST /waiting-list`.

`sitemap.xml` and `llms.txt` stay `BlogSeoController`. They are not React routes.
