## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.

## Frozen pages

Admin Leads and WhatsApp Messages pages are frozen. Never change their design, files or behaviour unless I ask for that page by name.

## PHPStan and tests

Larastan (level 5) runs on `app/` in CI; existing errors are frozen in `phpstan-baseline.neon`. Full plan: `docs/[12] Instructions/static-analysis-phpstan.md`.

- After changing PHP in `app/`, run `composer analyse` (in the app container). New errors must be fixed, never added to the baseline. A confirmed false positive gets a line `@phpstan-ignore <identifier>` with a reason.
- Regenerate the baseline only after fixing errors; its diff must contain removals only.
- New or changed models declare `@property` for every column and put date columns in `casts()`.
- Tests to run: only those for the area or files you touched (the tier tables in `.cursor/rules/theralink.mdc`, "Tests: what to run, when"), plus `tests/Unit/Architecture` before saying done. Never run the full Pest or Vitest suite, the `renderer` group, `npm run build`/`budget` or whole-repo Pint while developing: CI runs them all on every push. Run a full pass only when asked, or once at the end of a change to shared code (`app/Core`, middleware, `bootstrap`, `config`, `tests/Pest.php`, `tests/Support`), folder by folder, since `--parallel` fails locally.
- Tests to add with a change: Pest Unit for new calculations, queries and branching service methods (exact values, not ranges); Pest Feature for new or changed routes, jobs, commands and listeners; Vitest for new components with logic and new API hooks; a regression test with every bug fix.
