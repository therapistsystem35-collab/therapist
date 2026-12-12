# Appendix D6: Print

Part of [react-css-to-tailwind-recon.md](../react-css-to-tailwind-recon.md). Generated 2026-11-28 from `work/from-play` @ `ac43b6520` by a PostCSS + Babel + Tailwind-design-system scan (method in the main report, section D).

Columns: **Line** in the source file. **Selector**. **What it does**: the declarations, verbatim (`!` = `!important`). **Used by**: first source hits of the selector's class names (`—` = attribute/element selector or no class). **Cat**: Direct / Needs token / Allowed / Dead / Hard. **If converted**: the class it would fall in if converted anyway (only differs for Allowed rows). **Proposed Tailwind**: machine-derived, every utility was checked against the project's Tailwind design system (`✗` marks a class Tailwind rejected); variants are listed first and apply to every class in the row. It is a starting point, not a verified port: the pixel diff decides. **Token needed**. **Risk**. **Why hard**.

## spa/styles/print.css

49 lines · 2 rule blocks · 2 selectors · hosts: (not a Vite CSS entry; see report C1) · categories: Allowed 2

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 39 | `html` | -webkit-print-color-adjust:exact; print-color-adjust:exact | — | Allowed (print.css (L105, L133)) | Hard | [-webkit-print-color-adjust:exact] [print-color-adjust:exact] |  | low | element/global selector |
| 44 | `body` | font-size:var(--text-print-body); line-height:var(--text-print-body--line-height) | — | Allowed (print.css (L105, L133)) | Hard | text-[var(--text-print-body)] leading-[var(--text-print-body--line-height)] |  | medium | element/global selector |

