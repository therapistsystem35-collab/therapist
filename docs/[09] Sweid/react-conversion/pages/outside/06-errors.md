# X6 Error pages

The real 401, 402, 403, 404, 419, 429, 500, and 503 responses stay the Blade views in `resources/views/errors`, with `errors.css`.

React host: `GET /next/errors/{code}` (`spa-public.blade.php` plus `errors.css`). The card, icon, heading, and actions match that code. A signed-in visitor gets the same dashboard path and logout form the Blade page uses. Login links stay `/login`.
