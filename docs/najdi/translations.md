# Translations

UI strings live in `lang/{en,ar}/<group>.php`. Each group file returns one array. Keys are read as `<group>.<key>`, through `__()` in PHP and `t()` / `useT()` in React. `npm run i18n:build` (`php artisan i18n:export`) compiles every top-level file in `lang/<locale>/` to `resources/js/generated/i18n/<locale>/<group>.json`. en and ar must have the same files and keys (`TranslationSourceGuardTest`).

## Physio strings are split

`physio` is too big for one file, so `lang/{en,ar}/physio.php` is only an aggregator. It `require`s one part file per feature area from `resources/lang-parts/<locale>/physio/` and returns the merged array. Keys are still `physio.<top_level_key>.…`, and the JSON output is still one `physio.json`.

- To edit or add a string under an existing top-level key, edit the part file that holds that key.
- To add a new top-level key, put it in the matching part file in **both** locales, never in `physio.php`. A top-level key must live in exactly one part file. The aggregator merges with `...`, so a duplicate would silently override the earlier one.
- To add a new part file, create it in both locales with the same name, and add one `...require __DIR__.'/../../resources/lang-parts/<locale>/physio/<part>.php',` line to each `physio.php`. Use `require`, not `require_once`: the translator can load a group more than once in one process.
- Do not put part files in a subfolder of `lang/`, such as `lang/en/physio/`. The exporter refuses any folder inside a locale directory and `npm run build` fails.
