# A18 AI usage

URL `/admin-dashboard/ai-usage`. Filament `AiUsage` redirects to `/next` when the preview is on.

API `AdminAiUsageController` reads `AiUsageAdminService`: summary, daily token series, request split, and the request log. Token counts stay the integers the service sums. Clinical request and response bodies are not in the JSON. Custom ranges need both dates.

React `AiUsage.tsx`. Header `AI Usage - react`. Page CSS `ai-usage.css`. Charts use the same Chart.js series as the Blade script.
