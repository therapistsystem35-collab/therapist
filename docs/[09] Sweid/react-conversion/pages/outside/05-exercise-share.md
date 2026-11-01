# X5 Exercise share

Live URL `/e/{token}` stays Blade. Media and download stay `GET /e/{token}/media` and `GET /e/{token}/download`. `Accept: application/json` returns `name`, `steps`, and `has_media` only. An unknown token is still 404. The patient name, case, dose, and notes are not in the JSON.

React host: `GET /next/e/{token}` (`public-exercise-share.css`). An unknown token on that host is the same 404 error page, with status 404.
