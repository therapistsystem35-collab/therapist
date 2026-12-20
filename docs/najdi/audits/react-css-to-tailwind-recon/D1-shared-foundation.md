# Appendix D1: Shared foundation: tokens, palettes, themes, app.css, critical CSS

Part of [react-css-to-tailwind-recon.md](../react-css-to-tailwind-recon.md). Generated 2026-11-28 from `work/from-play` @ `ac43b6520` by a PostCSS + Babel + Tailwind-design-system scan (method in the main report, section D).

Columns: **Line** in the source file. **Selector**. **What it does**: the declarations, verbatim (`!` = `!important`). **Used by**: first source hits of the selector's class names (`—` = attribute/element selector or no class). **Cat**: Direct / Needs token / Allowed / Dead / Hard. **If converted**: the class it would fall in if converted anyway (only differs for Allowed rows). **Proposed Tailwind**: machine-derived, every utility was checked against the project's Tailwind design system (`✗` marks a class Tailwind rejected); variants are listed first and apply to every class in the row. It is a starting point, not a verified port: the pixel diff decides. **Token needed**. **Risk**. **Why hard**.

## documents/critical/css-gate.css

154 lines · 19 rule blocks · 21 selectors · hosts: (not a Vite CSS entry; see report C1) · categories: Direct 7, Allowed 4, Needs token 2, Hard 6

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 1 | `html.tl-css-pending #root` | visibility:hidden! | documents/boot.ts:275<br>spa/shells/shared/ShellFrame.tsx:18 | Direct | Direct | invisible! |  | high |  |
| 7 | `.tl-brand-mark` | --tl-brand-mark-width:9rem; display:inline-flex; align-items:center; justify-content:center; vertical-align:middle; line-height:0 | spa/components/common/loading/BrandMark.tsx:27 | Direct | Direct | inline-flex items-center justify-center align-middle leading-[0] |  | low |  |
| 16 | `.tl-brand-mark--sm` | --tl-brand-mark-width:5.5rem | — | Allowed (token/variable block (L105, L132-133)) (built at runtime) | Direct |  |  | low |  |
| 17 | `.tl-brand-mark--md` | --tl-brand-mark-width:9rem | — | Allowed (token/variable block (L105, L132-133)) (built at runtime) | Direct |  |  | low |  |
| 18 | `.tl-brand-mark--lg` | --tl-brand-mark-width:13rem | — | Allowed (token/variable block (L105, L132-133)) (built at runtime) | Direct |  |  | low |  |
| 20 | `.tl-brand-mark__frame` | position:relative; width:var(--tl-brand-mark-width); aspect-ratio:1400 / 371; overflow:hidden | spa/components/common/loading/BrandMark.tsx:28 | Needs token | Needs token | relative w-(--tl-brand-mark-width) aspect-[1400_/_371] overflow-hidden | var(--tl-brand-mark-width) as size | low |  |
| 28 | `.tl-brand-mark__frame::before` | content:''; position:absolute; inset:0; background-image:var(--tl-brand-mark-src); background-repeat:no-repeat; background-position:center; background-size:contain; opacity:0.14; pointer-events:none | spa/components/common/loading/BrandMark.tsx:28 | Hard | Hard | before: content-[''] absolute inset-0 [background-image:var(--tl-brand-mark-src)] [background-repeat:no-repeat] [background-position:center] [background-size:contain] op… |  | medium | pseudo content, pseudo-element |
| 40 | `.tl-brand-mark__img` | position:absolute; inset:0; display:block; width:100%; height:100%; max-width:none; object-fit:contain; object-position:center; pointer-events:none; user-select:none | spa/components/common/loading/BrandMark.tsx:30 | Direct | Direct | absolute inset-0 block w-full h-full max-w-none object-contain [object-position:center] pointer-events-none select-none |  | low |  |
| 53 | `.tl-brand-mark__img--reveal` | opacity:1; clip-path:inset(0 100% 0 0); animation:tl-brand-mark-wipe 2.1s ease-in-out infinite | spa/components/common/loading/BrandMark.tsx:30 | Hard | Hard | opacity-100 [clip-path:inset(0_100%_0_0)] [animation:tl-brand-mark-wipe_2.1s_ease-in-out_infinite] |  | low | animation |
| 65 | `.tl-page-loader` | --tl-page-loader-bg:#ffffff; --tl-page-loader-top:0px; --tl-page-loader-left:0px; --tl-page-loader-width:100%; --tl-page-loader-height:100%; position:fixed; inset:0; z-index:100000; display:flex; align-items:center; jus… | spa/components/common/loading/ContentLoader.tsx:37<br>spa/components/common/loading/CssGate.tsx:22 | Hard | Hard | fixed inset-0 z-100000 flex items-center justify-center m-0 p-6 box-border bg-(--tl-page-loader-bg) text-[var(--primary,_#3e6ab3)] opacity-0 invisible pointer-events-non… | --tl-page-loader-bg has no --color-* name; value var(--primary, #3e6ab3) | low | transition |
| 92 | `.tl-page-loader.tl-page-loader--content` | inset:auto; top:var(--tl-page-loader-top); left:var(--tl-page-loader-left); width:var(--tl-page-loader-width); height:var(--tl-page-loader-height); z-index:40 | spa/components/common/loading/ContentLoader.tsx:37<br>spa/components/common/loading/CssGate.tsx:22 | Needs token | Needs token | inset-auto top-(--tl-page-loader-top) left-(--tl-page-loader-left) w-(--tl-page-loader-width) h-(--tl-page-loader-height) z-40 | var(--tl-page-loader-top) as size; var(--tl-page-loader-left) as size; var(--tl-page-loader-width) as size; var(--tl-pa… | medium |  |
| 101 | `html.tl-css-pending .tl-page-loader#tl-css-gate, .tl-page-loader.is-active` | opacity:1; visibility:visible; pointer-events:auto | documents/boot.ts:275<br>spa/shells/shared/ShellFrame.tsx:18 | Direct | Direct | opacity-100 visible pointer-events-auto |  | low |  |
| 108 | `.tl-page-loader.is-leaving` | opacity:0!; visibility:hidden!; pointer-events:none! | spa/components/common/loading/ContentLoader.tsx:37<br>spa/components/common/loading/CssGate.tsx:22 | Direct | Direct | opacity-0! invisible! pointer-events-none! |  | high |  |
| 114 | `.tl-page-loader__inner` | display:flex; flex-direction:column; align-items:center; justify-content:center; gap:1rem | spa/components/common/loading/ContentLoader.tsx:45<br>spa/components/common/loading/CssGate.tsx:31 | Direct | Direct | flex flex-col items-center justify-center gap-4 |  | low |  |
| 122 | `.tl-page-loader__label` | position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0, 0, 0, 0); white-space:nowrap; border:0 | spa/components/common/loading/ContentLoader.tsx:47<br>spa/components/common/loading/CssGate.tsx:33 | Direct | Direct | absolute w-0.25 h-0.25 p-0 -m-0.25 overflow-hidden [clip:rect(0,_0,_0,_0)] whitespace-nowrap border-0 |  | low |  |
| 134 | `html[data-theme='dark'] .tl-page-loader, html.dark .tl-page-loader` | --tl-page-loader-bg:#0b1120 | spa/components/common/loading/ContentLoader.tsx:37<br>spa/components/common/loading/CssGate.tsx:22 | Allowed (token/variable block (L105, L132-133)) | Hard | dark:  |  | medium | element/global selector |
| 140 | `.tl-page-loader` | transition:none | spa/components/common/loading/ContentLoader.tsx:37<br>spa/components/common/loading/CssGate.tsx:22 | Hard | Hard | motion-reduce: [transition:none] |  | medium | transition |
| 144 | `.tl-brand-mark__img--reveal` | animation:none; clip-path:inset(0 0 0 0) | spa/components/common/loading/BrandMark.tsx:30 | Hard | Hard | motion-reduce: [animation:none] [clip-path:inset(0_0_0_0)] |  | medium | animation |
| 149 | `.tl-brand-mark__frame::before` | opacity:0 | spa/components/common/loading/BrandMark.tsx:28 | Hard | Hard | motion-reduce:before: opacity-0 |  | medium | pseudo-element |

## documents/critical/physio-theme.css

84 lines · 9 rule blocks · 15 selectors · hosts: (not a Vite CSS entry; see report C1) · categories: Allowed 3, Hard 3, Direct 3

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 7 | `:root, html[data-theme='colored']` | --tl-panel-frame-gradient:linear-gradient(to bottom left, var(--brand-rail-accent) 0%, color-mix(in srgb, var(--brand-rail) 50%, var(--brand-rail-accent)) 52%, var(--brand-rail) 100%); --tl-panel-sidebar-bg:var(--brand-… | — | Allowed (token/variable block (L105, L132-133)) | Hard | (colored theme)  |  | medium | element/global selector |
| 22 | `html[data-theme='white']` | --tl-panel-frame-gradient:#ffffff; --tl-panel-sidebar-bg:#ffffff; --sidebar:#ffffff; --sidebar-border:#e5e7eb; --sidebar-foreground:#0f172a; --sidebar-primary:color-mix(in srgb, var(--brand) 12%, #ffffff); --sidebar-pri… | — | Allowed (token/variable block (L105, L132-133)) | Hard | (white theme)  |  | medium | element/global selector |
| 36 | `html[data-theme='dark']` | --tl-panel-frame-gradient:var(--dark-rail); --tl-panel-sidebar-bg:var(--dark-rail); --sidebar:var(--dark-rail); --sidebar-border:var(--dark-rail-line); --sidebar-foreground:var(--dark-text); --sidebar-primary:color-mix(… | — | Allowed (token/variable block (L105, L132-133)) | Hard | dark:  |  | medium | element/global selector |
| 50 | `html[data-portal="physio"], html[data-portal="admin"], body` | background-color:var(--background, #ffffff); color-scheme:light | — | Hard | Hard | bg-[var(--background,_#ffffff)] [color-scheme:light] | value var(--background, #ffffff) | low | element/global selector |
| 57 | `html[data-portal="physio"][data-theme='dark'], html[data-portal="admin"][data-theme='dark'], html[data-theme='dark'] body` | color-scheme:dark | — | Hard | Hard | dark: [color-scheme:dark] |  | medium | element/global selector |
| 64 | `[data-shell]` | background:var(--background, #ffffff) | — | Direct | Direct | [background:var(--background,_#ffffff)] |  | low |  |
| 69 | `[data-sidebar="sidebar"]` | background-color:var(--sidebar); background-image:none; color:var(--sidebar-foreground); border-color:var(--sidebar-border) | — | Direct | Direct | bg-sidebar [background-image:none] text-sidebar-foreground border-sidebar-border |  | high |  |
| 76 | `html[data-theme='colored'] [data-sidebar="sidebar"]` | background-image:var(--tl-panel-frame-gradient) | — | Hard | Hard | (colored theme) [background-image:var(--tl-panel-frame-gradient)] |  | high | element/global selector |
| 80 | `[data-shell-main], [data-shell-header]` | background:var(--background, #ffffff) | — | Direct | Direct | [background:var(--background,_#ffffff)] |  | low |  |

## spa/styles/admin.css

321 lines · 41 rule blocks · 48 selectors · hosts: Admin · categories: Allowed 8, Needs token 1, Hard 28, Direct 4

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 11 | `[data-portal="admin"]` | --primary:var(--brand-admin) | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | low |  |
| 15 | `[data-portal="admin"][data-theme="dark"]` | --primary:var(--dark-primary-physio) | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | medium |  |
| 21 | `[data-portal="admin"][data-theme="colored"] [data-sidebar="sidebar"]` | --primary:#ffffff; --primary-foreground:var(--brand-admin) | — | Allowed (token/variable block (L105, L132-133)) | Direct | (colored theme)  |  | high |  |
| 27 | `[data-portal="admin"]:not([data-theme="dark"]) [data-slot="avatar-fallback"]` | --primary:var(--brand-admin-deep) | — | Allowed (token/variable block (L105, L132-133)) | Hard | not-dark:  |  | high | complex pseudo-class |
| 41 | `:root[data-portal="admin"]` | --text-label:0.75rem; --text-label--line-height:1rem; --text-error:0.75rem; --text-error--line-height:1rem; --radius-xl:var(--radius-lg) | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | element/global selector |
| 49 | `:root[data-portal="admin"]:not([data-theme="dark"])` | --success:#4caf93; --destructive:#dc2626; --destructive-soft-foreground:#991b1b | — | Allowed (token/variable block (L105, L132-133)) | Hard | not-dark:  |  | medium | complex pseudo-class, element/global selector |
| 56 | `[data-portal="admin"] [data-slot="checkbox"]` | position:relative; width:1.25rem; height:1.25rem; border-radius:var(--radius-sm) | — | Needs token | Needs token | relative w-5 h-5 rounded-(--radius-sm) | --radius-sm has no --radius-* name | high |  |
| 63 | `[data-portal="admin"] [data-slot="checkbox"] [data-slot="checkbox-indicator"] svg` | width:1rem; height:1rem | — | Hard | Hard | w-4 h-4 |  | high | 3+ compound selector |
| 68 | `[data-portal="admin"] [data-slot="checkbox"]::after` | content:""; position:absolute; inset:-0.75rem | — | Hard | Hard | after: content-[""] absolute -inset-3 |  | high | pseudo content, pseudo-element |
| 75 | `[data-portal="admin"] [data-slot="switch"]` | position:relative | — | Direct | Direct | relative |  | high |  |
| 79 | `[data-portal="admin"] [data-slot="switch"]::after` | content:""; position:absolute; inset:-0.8rem -0.375rem | — | Hard | Hard | after: content-[""] absolute inset-[-0.8rem_-0.375rem] |  | high | pseudo content, pseudo-element |
| 86 | `[data-portal="admin"] [data-sidebar="content"]` | min-height:0; overflow-y:auto | — | Direct | Direct | min-h-0 overflow-y-auto |  | high |  |
| 91 | `[data-portal="admin"] [data-sidebar="footer"]` | flex-shrink:0 | — | Direct | Direct | shrink-0 |  | high |  |
| 99 | `[data-portal="admin"] [data-slot="button"][data-size="icon-sm"], [data-portal="admin"] [data-slot="button"][data-size="icon"]` | position:relative; width:2.25rem; height:2.25rem | — | Direct | Direct | relative w-9 h-9 |  | high |  |
| 106 | `[data-portal="admin"] [data-slot="button"][data-size="icon-sm"]::after, [data-portal="admin"] [data-slot="button"][data-size="icon"]::after` | content:""; position:absolute; inset:-0.25rem | — | Hard | Hard | after: content-[""] absolute -inset-1 |  | high | pseudo content, pseudo-element |
| 116 | `:root[data-portal="admin"]` | --placeholder:#98a2b3 | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | element/global selector |
| 120 | `:root[data-portal="admin"][data-theme="dark"]` | --placeholder:rgba(255, 255, 255, 0.5) | — | Allowed (token/variable block (L105, L132-133)) | Hard | dark:  |  | medium | element/global selector |
| 124 | `:root[data-portal="admin"] :is(input, textarea)::placeholder` | color:var(--placeholder); opacity:1 | — | Hard | Hard | placeholder: text-(--placeholder) opacity-100 | --placeholder has no --color-* name | medium | pseudo-element, complex pseudo-class, element/global selector |
| 130 | `:root[data-portal="admin"] [data-slot="field-description"]` | font-size:var(--text-label); line-height:var(--text-label--line-height); color:var(--muted-foreground) | — | Hard | Hard | text-[var(--text-label)] leading-[var(--text-label--line-height)] text-muted-foreground |  | high | element/global selector |
| 141 | `:root[data-portal="admin"] [data-slot="modal-footer"] > [data-slot="button"], :root[data-portal="admin"] [data-slot="modal-footer"] > [data…` | flex:1 1 8rem; min-height:2.75rem | — | Hard | Hard | max-sm: [flex:1_1_8rem] min-h-11 |  | high | element/global selector |
| 154 | `:root[data-portal="admin"] [data-slot="native-select"]` | min-height:2.75rem | — | Hard | Hard | max-lg: min-h-11 |  | high | element/global selector |
| 159 | `:root[data-portal="admin"] [data-slot="button"][aria-haspopup]:not([data-size^="icon"])` | position:relative | — | Hard | Hard | relative |  | high | complex pseudo-class, element/global selector |
| 163 | `:root[data-portal="admin"] [data-slot="button"][aria-haspopup]:not([data-size^="icon"])::after` | content:""; position:absolute; inset:-0.25rem 0 | — | Hard | Hard | after: content-[""] absolute inset-[-0.25rem_0] |  | high | pseudo content, pseudo-element, complex pseudo-class, element/global selector |
| 170 | `:root[data-portal="admin"] tr[data-clickable]:focus-visible` | outline:2px solid var(--ring); outline-offset:-2px | — | Hard | Hard | focus-visible: [outline:2px_solid_var(--ring)] [outline-offset:-2px] |  | medium | element/global selector |
| 175 | `:root[data-portal="admin"] [data-slot="tabs-content"]:focus-visible` | outline:2px solid var(--ring); outline-offset:2px | — | Hard | Hard | focus-visible: [outline:2px_solid_var(--ring)] [outline-offset:2px] |  | high | element/global selector |
| 181 | `:root[data-portal="admin"] [data-slot="skip-link"]` | position:fixed; inset-block-start:0.5rem; inset-inline-start:0.5rem; z-index:100; padding:0.5rem 1rem; border-radius:var(--radius-md); background:var(--background); color:var(--foreground); font-size:0.875rem; font-weig… | — | Hard | Hard | fixed [inset-block-start:0.5rem] start-2 z-100 py-2 px-4 rounded-(--radius-md) bg-background text-foreground text-[0.875rem] font-semibold shadow-[var(--shadow-card,_0_1… | --radius-md has no --radius-* name; raw shadow colour | high | element/global selector |
| 196 | `:root[data-portal="admin"] [data-slot="skip-link"]:focus-visible` | transform:none; outline:2px solid var(--ring); outline-offset:2px | — | Hard | Hard | focus-visible: [transform:none] [outline:2px_solid_var(--ring)] [outline-offset:2px] |  | high | element/global selector |
| 206 | `:root[data-portal="admin"] [data-mobile-more] > button` | width:100%; height:auto; min-height:3.5rem; flex-direction:column; gap:0.25rem; padding:0.5rem 0.25rem; border-radius:0; background:transparent; font-size:var(--text-label); line-height:var(--text-label--line-height); f… | — | Hard | Hard | w-full h-auto min-h-14 flex-col gap-1 py-2 px-1 rounded-[0] bg-transparent text-[var(--text-label)] leading-[var(--text-label--line-height)] font-normal text-muted-foreg… |  | high | element/global selector |
| 221 | `:root[data-portal="admin"] [data-mobile-more][data-active] > button` | color:var(--primary) | — | Hard | Hard | text-primary |  | high | element/global selector |
| 229 | `:root[data-portal="admin"] [data-sidebar="trigger"]` | position:relative; width:2.25rem; height:2.25rem | — | Hard | Hard | relative w-9 h-9 |  | high | element/global selector |
| 235 | `:root[data-portal="admin"] [data-sidebar="trigger"]::after` | content:""; position:absolute; inset:-0.25rem | — | Hard | Hard | after: content-[""] absolute -inset-1 |  | high | pseudo content, pseudo-element, element/global selector |
| 241 | `:root[data-portal="admin"] [data-slot="tabs"]:not([data-appearance]) [data-slot="tabs-list"]` | height:auto | — | Hard | Hard | h-auto |  | high | complex pseudo-class, element/global selector |
| 245 | `:root[data-portal="admin"] [data-slot="tabs"]:not([data-appearance]) [data-slot="tabs-trigger"]` | height:auto; min-height:2.25rem | — | Hard | Hard | h-auto min-h-9 |  | high | complex pseudo-class, element/global selector |
| 250 | `:root[data-portal="admin"] [data-slot="toggle-group-item"]` | min-height:2.25rem | — | Hard | Hard | min-h-9 |  | high | element/global selector |
| 254 | `:root[data-portal="admin"] [data-slot="section-nav-item"]` | min-height:2.25rem; padding-block:0.25rem | — | Hard | Hard | min-h-9 py-1 |  | high | element/global selector |
| 260 | `:root[data-portal="admin"] [data-slot="section-nav-item"]` | min-height:2.75rem | — | Hard | Hard | max-lg: min-h-11 |  | high | element/global selector |
| 265 | `:root[data-portal="admin"] [data-slot="collapsible-card"] > div > button` | min-height:2.75rem | — | Hard | Hard | min-h-11 |  | high | 3+ compound selector, element/global selector |
| 270 | `:root[data-portal="admin"] [data-slot="tabs"]:not([data-appearance]) [data-slot="tabs-trigger"]` | min-height:2.75rem | — | Hard | Hard | max-lg: min-h-11 |  | high | complex pseudo-class, element/global selector |
| 276 | `:root[data-portal="admin"] [data-slot="stat-card-label"]` | display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; overflow:hidden; white-space:normal; text-overflow:clip | — | Hard | Hard | [display:-webkit-box] [-webkit-box-orient:vertical] [-webkit-line-clamp:2] overflow-hidden whitespace-normal text-clip |  | high | element/global selector |
| 290 | `:root[data-portal="admin"] [data-slot="button"]:not([data-size^="icon"]), :root[data-portal="admin"] [data-slot="input"]:not([type="checkbo…` | min-height:2.75rem | — | Hard | Hard | max-lg: min-h-11 |  | high | complex pseudo-class, element/global selector |
| 316 | `:root[data-portal="admin"] [data-slot="tabs-scroll"]` | animation:admin-tabs-fade linear both; animation-timeline:scroll(self inline) | — | Hard | Hard | [animation:admin-tabs-fade_linear_both] [animation-timeline:scroll(self_inline)] |  | high | animation, @supports, element/global selector |

## spa/styles/app.css

128 lines · 10 rule blocks · 15 selectors · hosts: Admin, Physio, Patient, Auth, Booking, Public · categories: Hard 9, Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 62 | `*, ::after, ::before, ::backdrop, ::file-selector-button` | border-color:var(--border) | — | Hard | Hard | before:after: border-border |  | high | pseudo-element, element/global selector |
| 67 | `body` | background-color:var(--background); color:var(--foreground) | — | Hard | Hard | bg-background text-foreground |  | high | element/global selector |
| 78 | `svg.lucide[width="24"]` | width:1em; height:1em; flex-shrink:0 | — | Hard | Hard | w-[1em] h-[1em] shrink-0 |  | high | third-party internals |
| 89 | `[data-sidebar="content"]` | --tl-scroll-thumb:transparent; scrollbar-width:thin; scrollbar-color:var(--tl-scroll-thumb) transparent; scrollbar-gutter:stable; transition:scrollbar-color 150ms ease | — | Hard | Hard | [scrollbar-width:thin] [scrollbar-color:var(--tl-scroll-thumb)_transparent] [scrollbar-gutter:stable] [transition:scrollbar-color_150ms_ease] |  | high | transition |
| 102 | `[data-shell-body]:has([data-case-sticky-scope])` | scrollbar-gutter:stable | — | Hard | Hard | [scrollbar-gutter:stable] |  | high | complex pseudo-class |
| 106 | `[data-sidebar="sidebar"]:hover [data-sidebar="content"], [data-sidebar="content"]:focus-within` | --tl-scroll-thumb:color-mix(in srgb, var(--sidebar-foreground) 28%, transparent) | — | Allowed (token/variable block (L105, L132-133)) | Direct | hover:focus-within:  |  | high |  |
| 111 | `[data-sidebar="content"]::-webkit-scrollbar` | width:6px | — | Hard | Hard | w-1.5 |  | high | pseudo-element |
| 115 | `[data-sidebar="content"]::-webkit-scrollbar-track` | background:transparent | — | Hard | Hard | bg-transparent |  | high | pseudo-element |
| 119 | `[data-sidebar="content"]::-webkit-scrollbar-thumb` | background-color:var(--tl-scroll-thumb); border-radius:9999px | — | Hard | Hard | bg-(--tl-scroll-thumb) rounded-full | --tl-scroll-thumb has no --color-* name | high | pseudo-element |
| 124 | `[data-sidebar="content"]::-webkit-scrollbar-thumb:hover` | background-color:color-mix(in srgb, var(--sidebar-foreground) 45%, transparent) | — | Hard | Hard | hover: bg-[color-mix(in_srgb,_var(--sidebar-foreground)_45%,_transparent)] | color-mix() (L132 bans [color-mix]) | high | pseudo-element |

## spa/styles/appointment-palette.css

184 lines · 2 rule blocks · 4 selectors · hosts: Admin, Physio, Patient, Auth, Booking, Public · categories: Allowed 2

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 10 | `:root` | --appt-scheduled:#1a6b9e; --appt-completed:#1a6b9e; --appt-missed:#dc2626; --appt-cancelled:#9ca3af; --appt-scheduled-ring:#a8cce0; --appt-completed-ring:#a7f3d0; --appt-missed-ring:#fecaca; --appt-cancelled-ring:#e5e7e… | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 75 | `[data-portal="physio"][data-theme="dark"], [data-portal="admin"][data-theme="dark"], [data-portal="patient"][data-theme="dark"]` | --appt-scheduled:#1a6b9e; --appt-completed:#1a6b9e; --appt-missed:#dc2626; --appt-cancelled:#9ca3af; --appt-scheduled-ring:#a8cce0; --appt-completed-ring:#a7f3d0; --appt-missed-ring:#fecaca; --appt-cancelled-ring:#e5e7e… | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | high |  |

## spa/styles/auth.css

16 lines · 1 rule blocks · 2 selectors · hosts: Auth · categories: Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 12 | `:root, [data-portal='auth']` | --primary:var(--brand) | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | element/global selector |

## spa/styles/booking.css

17 lines · 1 rule blocks · 2 selectors · hosts: Booking · categories: Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 13 | `:root, [data-portal='booking']` | --primary:var(--brand) | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | element/global selector |

## spa/styles/chart-palette.css

145 lines · 5 rule blocks · 6 selectors · hosts: Admin, Physio, Patient, Auth, Booking, Public · categories: Allowed 4, Direct 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 6 | `:root` | --chart-heat-0:#f1f5f9; --chart-heat-1:#99f6e4; --chart-heat-2:#5eead4; --chart-heat-3:#2dd4bf; --chart-heat-4:#14b8a6; --chart-heat-5:#0f766e; --chart-cohort-0:#f1f5f9; --chart-cohort-1:#d1fae5; --chart-cohort-2:#6ee7b… | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 56 | `.insight-scroll-shadow` | background:linear-gradient(to right, var(--card) 30%, transparent) left center / 24px 100% no-repeat local,         linear-gradient(to left, var(--card) 30%, transparent) right center / 24px 100% no-repeat local,       … | spa/components/common/insights/HeatmapTable.tsx:52 | Direct | Direct | [background:linear-gradient(to_right,_var(--card)_30%,_transparent)_left_center_/_24px_100%_no-repeat_local,_linear-gradient(to_left,_var(--card)_30%,_transparent)_right… |  | high |  |
| 65 | `[data-portal="physio"]` | --chart-pain-before:#d4846a; --chart-pain-after:#4eae92; --chart-pain-before-soft:color-mix(in srgb, var(--chart-pain-before) 10%, transparent); --chart-pain-after-soft:color-mix(in srgb, var(--chart-pain-after) 10%, tr… | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 107 | `[data-portal="physio"][data-theme="dark"], [data-portal="patient"][data-theme="dark"]` | --chart-heat-0:var(--dark-raised); --chart-cohort-0:var(--dark-raised); --chart-track:var(--dark-raised); --chart-border:var(--dark-line); --chart-grid:var(--dark-rail-line); --chart-tick:var(--dark-muted); --chart-tick… | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | high |  |
| 125 | `[data-portal="physio"][data-theme="dark"]` | --chart-volume:#5ba4e0; --chart-closed:#94c748; --chart-status-completed:#94c748; --chart-status-missed:#f87171; --chart-status-cancelled:#94a3b8; --chart-grid-strong:var(--dark-rail-line); --chart-completion-track:rgba… | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | high |  |

## spa/styles/dark-theme.css

162 lines · 2 rule blocks · 4 selectors · hosts: Admin, Physio, Patient · categories: Direct 1, Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 2 | `[data-portal="physio"][data-theme="dark"], [data-portal="admin"][data-theme="dark"], [data-portal="patient"][data-theme="dark"]` | color-scheme:dark; --background:var(--dark-page); --foreground:var(--dark-text); --card:var(--dark-page); --card-foreground:var(--dark-text); --popover:var(--dark-page); --popover-foreground:var(--dark-text); --secondar… | — | Direct | Direct | dark: [color-scheme:dark] |  | high |  |
| 148 | `[data-portal="physio"][data-theme="dark"]` | --physio-danger:var(--red-400); --physio-danger-soft:color-mix(in srgb, var(--red-400) 14%, transparent); --soft-danger:color-mix(in srgb, var(--red-400) 12%, transparent); --soft-danger-foreground:var(--red-300); --sof… | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | high |  |

## spa/styles/palette.css

105 lines · 1 rule blocks · 1 selectors · hosts: Admin, Physio, Patient, Auth, Booking, Public · categories: Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 7 | `:root` | --brand:#1a6b9e; --brand-deep:#155a7f; --brand-admin:#3e6ab3; --brand-admin-deep:#355a99; --brand-patient:#0369a1; --brand-rail:#2080be; --brand-rail-accent:#4eae92; --brand-soft:#e8f2f8; --brand-tint:#eef5fa; --brand-l… | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |

## spa/styles/panel-theme.css

228 lines · 33 rule blocks · 35 selectors · hosts: Admin, Physio · categories: Allowed 9, Hard 11, Direct 5, Needs token 8

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 7 | `:is([data-portal="physio"], [data-portal="admin"])` | --sidebar:#ffffff; --sidebar-border:#e5e7eb; --sidebar-foreground:#0f172a; --tl-panel-frame-gradient:#ffffff; --tl-panel-sidebar-bg:#ffffff | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | complex pseudo-class |
| 16 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"]` | --background:#ffffff; --foreground:#0f172a; --border:#e5e7eb; --muted-foreground:#667085; --sidebar:var(--brand-rail); --sidebar-border:rgba(255, 255, 255, 0.18); --sidebar-foreground:#ffffff; --sidebar-primary:#ffffff;… | — | Allowed (token/variable block (L105, L132-133)) | Hard | (colored theme)  |  | medium | complex pseudo-class |
| 39 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="white"]` | --background:#ffffff; --foreground:#0f172a; --border:#e5e7eb; --muted-foreground:#667085; --sidebar:#ffffff; --sidebar-border:#e5e7eb; --sidebar-foreground:#0f172a; --tl-panel-frame-gradient:#ffffff; --tl-panel-sidebar-… | — | Allowed (token/variable block (L105, L132-133)) | Hard | (white theme)  |  | medium | complex pseudo-class |
| 51 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="dark"]` | --tl-panel-frame-gradient:var(--dark-rail); --tl-panel-sidebar-bg:var(--dark-rail) | — | Allowed (token/variable block (L105, L132-133)) | Hard | dark:  |  | medium | complex pseudo-class |
| 57 | `:is([data-portal="physio"], [data-portal="admin"]) [data-shell]:not([data-shell-variant="inset"])` | background:var(--background) | — | Hard | Hard | bg-background |  | low | complex pseudo-class |
| 66 | `:is([data-portal="physio"], [data-portal="admin"]) [data-shell][data-shell-variant="inset"]` | background-color:var(--sidebar); background-image:none; background-repeat:no-repeat; background-size:100% 100% | — | Hard | Hard | bg-sidebar [background-image:none] [background-repeat:no-repeat] [background-size:100%_100%] |  | low | complex pseudo-class |
| 73 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"] [data-shell][data-shell-variant="inset"]` | background-color:var(--brand-rail); background-image:var(--tl-panel-frame-gradient) | — | Hard | Hard | (colored theme) bg-(--brand-rail) [background-image:var(--tl-panel-frame-gradient)] | --brand-rail has no --color-* name | medium | complex pseudo-class |
| 82 | `:is([data-portal="physio"], [data-portal="admin"]) [data-sidebar="sidebar"]` | background-color:var(--sidebar); background-image:none; color:var(--sidebar-foreground); border-color:var(--sidebar-border) | — | Hard | Hard | bg-sidebar [background-image:none] text-sidebar-foreground border-sidebar-border |  | high | complex pseudo-class |
| 89 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"] [data-sidebar="sidebar"]` | --foreground:#ffffff; --background:var(--brand-rail); --muted-foreground:rgba(255, 255, 255, 0.85); --border:rgba(255, 255, 255, 0.18) | — | Allowed (token/variable block (L105, L132-133)) | Hard | (colored theme)  |  | high | complex pseudo-class |
| 98 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"] [data-shell]:not([data-shell-variant="inset"]) [data-sidebar="side…` | background-image:var(--tl-panel-frame-gradient) | — | Hard | Hard | (colored theme) [background-image:var(--tl-panel-frame-gradient)] |  | high | complex pseudo-class, 3+ compound selector |
| 104 | `:is([data-portal="physio"], [data-portal="admin"]) [data-shell][data-shell-variant="inset"] [data-sidebar="sidebar"]` | background-color:transparent; background-image:none | — | Hard | Hard | bg-transparent [background-image:none] |  | high | complex pseudo-class, 3+ compound selector |
| 110 | `:is([data-portal="physio"], [data-portal="admin"])[data-theme="colored"] [data-sidebar="menu-button"][data-active="true"]` | box-shadow:0 1px 2px rgba(15, 23, 42, 0.12) | — | Hard | Hard | (colored theme) shadow-[0_1px_2px_rgba(15,_23,_42,_0.12)] | raw shadow colour | high | complex pseudo-class |
| 115 | `[data-portal="admin"][data-theme="colored"] [data-sidebar="menu-button"][data-active="true"]` | font-weight:600 | — | Direct | Direct | (colored theme) font-semibold |  | high |  |
| 125 | `[data-portal="physio"]` | --signout-bg:var(--background); --signout-fg:var(--muted-foreground) | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | low |  |
| 130 | `[data-portal="physio"][data-theme="colored"]` | --sidebar-accent:color-mix(in srgb, var(--brand-rail) 42%, transparent) | — | Allowed (token/variable block (L105, L132-133)) | Direct | (colored theme)  |  | medium |  |
| 134 | `[data-portal="physio"][data-theme="white"]` | --sidebar-accent:var(--brand-soft); --sidebar-accent-foreground:var(--brand-deep) | — | Allowed (token/variable block (L105, L132-133)) | Direct | (white theme)  |  | medium |  |
| 139 | `[data-portal="physio"][data-theme="dark"]` | --sidebar-accent:rgba(91, 164, 224, 0.16); --sidebar-accent-foreground:#f8fafc | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | medium |  |
| 145 | `[data-portal="physio"] [data-sidebar="content"] > * + *` | margin-block-start:var(--shell-group-divider-space); padding-block-start:var(--shell-group-divider-space); border-block-start:var(--shell-group-divider-w) solid color-mix(in srgb, var(--sidebar-border) 55%, transparent) | — | Hard | Hard | [margin-block-start:var(--shell-group-divider-space)] [padding-block-start:var(--shell-group-divider-space)] [border-block-start:var(--shell-group-divider-w)_solid_color… |  | high | 3+ compound selector, sibling combinator |
| 151 | `[data-portal="physio"][data-theme="dark"] [data-sidebar="content"] > * + *` | border-block-start-color:color-mix(in srgb, var(--sidebar-border) 70%, transparent) | — | Hard | Hard | dark: [border-block-start-color:color-mix(in_srgb,_var(--sidebar-border)_70%,_transparent)] |  | high | 3+ compound selector, sibling combinator |
| 156 | `[data-portal="physio"] [data-brief-usage]` | padding:var(--shell-meter-pad); margin-bottom:0.5rem | — | Needs token | Needs token | p-(--shell-meter-pad) mb-2 | var(--shell-meter-pad) as size | low |  |
| 162 | `[data-portal="physio"] [data-brief-usage-label], [data-portal="physio"] [data-brief-usage-count]` | font-size:var(--shell-meter-font); line-height:1.2; color:color-mix(in srgb, var(--sidebar-foreground) 72%, transparent) | — | Needs token | Needs token | text-[var(--shell-meter-font)] leading-[1.2] text-[color-mix(in_srgb,_var(--sidebar-foreground)_72%,_transparent)] | color-mix() (L132 bans [color-mix]) | medium |  |
| 169 | `[data-portal="physio"] [data-brief-usage-count]` | font-variant-numeric:tabular-nums; font-weight:600 | — | Direct | Direct | [font-variant-numeric:tabular-nums] font-semibold |  | low |  |
| 174 | `[data-portal="physio"] [data-brief-usage] [role="progressbar"]` | height:var(--shell-meter-bar-h); background:color-mix(in srgb, var(--sidebar-foreground) 16%, transparent) | — | Needs token | Needs token | h-(--shell-meter-bar-h) bg-[color-mix(in_srgb,_var(--sidebar-foreground)_16%,_transparent)] | var(--shell-meter-bar-h) as size; color-mix() (L132 bans [color-mix]) | low |  |
| 179 | `[data-portal="physio"] [data-brief-usage] [data-slot="progress-indicator"]` | background:var(--primary) | — | Direct | Direct | bg-primary |  | high |  |
| 183 | `[data-portal="physio"][data-theme="colored"] [data-brief-usage]` | border-radius:var(--shell-meter-radius); background:#ffffff | — | Needs token | Needs token | (colored theme) rounded-(--shell-meter-radius) bg-[#ffffff] | --shell-meter-radius has no --radius-* name; raw colour #ffffff | medium |  |
| 188 | `[data-portal="physio"][data-theme="colored"] [data-brief-usage-label]` | color:#64748b | — | Needs token | Needs token | (colored theme) text-[#64748b] | raw colour #64748b | medium |  |
| 192 | `[data-portal="physio"][data-theme="colored"] [data-brief-usage-count]` | color:#0f172a | — | Needs token | Needs token | (colored theme) text-[#0f172a] | raw colour #0f172a | medium |  |
| 196 | `[data-portal="physio"][data-theme="colored"] [data-brief-usage] [role="progressbar"]` | background:#e5e7eb | — | Needs token | Needs token | (colored theme) bg-[#e5e7eb] | raw colour #e5e7eb | medium |  |
| 200 | `[data-portal="physio"][data-theme="colored"] [data-brief-usage] [data-slot="progress-indicator"]` | background:#4caf93 | — | Needs token | Needs token | (colored theme) bg-[#4caf93] | raw colour #4caf93 | high |  |
| 209 | `[data-portal="admin"][data-theme="colored"] [data-sidebar="menu-button"] [data-slot="badge"]` | background-color:var(--sidebar-primary); border-color:transparent; color:var(--sidebar-primary-foreground) | — | Direct | Direct | (colored theme) bg-sidebar-primary border-transparent text-sidebar-primary-foreground |  | high |  |
| 215 | `[data-portal="admin"][data-theme="colored"] [data-sidebar="menu-button"][data-active="true"] [data-slot="badge"]` | background-color:var(--sidebar-primary-foreground); color:var(--sidebar-primary) | — | Direct | Direct | (colored theme) bg-sidebar-primary-foreground text-sidebar-primary |  | high |  |
| 220 | `:is([data-portal="physio"], [data-portal="admin"]) :is([data-shell-main], [data-shell-header])` | background:var(--background) | — | Hard | Hard | bg-background |  | low | complex pseudo-class |
| 225 | `:is([data-portal="physio"], [data-portal="admin"]) [data-shell-body]` | background:var(--shell-body-bg) | — | Hard | Hard | bg-(--shell-body-bg) | --shell-body-bg has no --color-* name | low | complex pseudo-class |

## spa/styles/patient.css

19 lines · 0 rule blocks · 0 selectors · hosts: Patient · categories: none

_No style rules (only `@import` / `@source` / at-rules)._

## spa/styles/physio.css

53 lines · 3 rule blocks · 3 selectors · hosts: Physio · categories: Allowed 3

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 14 | `[data-portal="physio"]` | --primary:var(--brand); --primary-ink:var(--brand-deep); --primary-soft:var(--brand-soft); --primary-tint:var(--brand-tint); --primary-border:var(--brand-line); --primary-border-strong:var(--brand-line-strong); --primar… | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | low |  |
| 42 | `[data-portal="physio"][data-theme="dark"]` | --primary:var(--dark-primary-physio); --primary-ink:var(--dark-primary-ink-physio) | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | medium |  |
| 49 | `[data-portal="physio"][data-theme="colored"] [data-sidebar="sidebar"]` | --primary:#ffffff; --primary-foreground:var(--brand) | — | Allowed (token/variable block (L105, L132-133)) | Direct | (colored theme)  |  | high |  |

## spa/styles/public.css

16 lines · 1 rule blocks · 2 selectors · hosts: Public · categories: Allowed 1

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 12 | `:root, [data-portal='public']` | --primary:var(--brand) | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | low | element/global selector |

## spa/styles/tokens.css

719 lines · 16 rule blocks · 16 selectors · hosts: Admin, Physio, Patient, Auth, Booking, Public · categories: Allowed 12, Hard 4

| Line | Selector | What it does | Used by | Cat | If converted | Proposed Tailwind | Token needed | Risk | Why hard |
|---:|---|---|---|---|---|---|---|---|---|
| 11 | `:root` | --background:#ffffff; --foreground:#0f172a; --card:#ffffff; --card-foreground:#0f172a; --popover:#ffffff; --popover-foreground:#0f172a; --primary:var(--brand-admin); --primary-foreground:#ffffff; --primary-ink:var(--pri… | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 240 | `:root` | --page-gutter:1.5rem | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 252 | `:root` | --shell-sidebar-w:15rem; --shell-sidebar-w-icon:3rem; --shell-sidebar-w-mobile:18rem; --shell-sidebar-pad:0.5rem; --shell-sidebar-rail-slack:2px; --shell-brand-row-h:auto; --shell-brand-pad-y:0.75rem; --shell-logo-h:2re… | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 361 | `:root` | --shell-search-w:20rem | — | Allowed (token/variable block (L105, L132-133)) | Hard |  |  | high | element/global selector |
| 366 | `[data-portal="admin"]` | --shell-sidebar-w:16rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 370 | `[data-portal="physio"]` | --shell-sidebar-w:16rem; --shell-sidebar-pad:0rem; --shell-sidebar-rail-slack:0px; --shell-brand-row-h:3rem; --shell-brand-pad-y:0.5rem; --shell-group-chevron:0.875rem; --shell-logo-h:1.75rem; --shell-logo-icon:1.75rem;… | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 415 | `[data-portal="physio"][data-theme="dark"]` | --shell-body-bg:var(--background) | — | Allowed (token/variable block (L105, L132-133)) | Direct | dark:  |  | high |  |
| 420 | `[data-portal="physio"]` | --shell-theme-h:2.25rem; --shell-theme-min-w:7rem; --shell-theme-font:0.75rem; --shell-theme-gap:0.4rem; --shell-theme-pad-s:0.65rem; --shell-theme-pad-e:0.65rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 431 | `[data-portal="physio"]` | --shell-theme-min-w:6.5rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 437 | `[data-portal="physio"]` | --shell-topbar-pad-x:2rem; --shell-page-pad-x:1.25rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 444 | `[data-portal="physio"]` | --shell-search-w:24rem; --shell-avatar-btn:2rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 451 | `[data-portal="physio"]` | --shell-page-pad-x:1.5rem | — | Allowed (token/variable block (L105, L132-133)) | Direct |  |  | high |  |
| 700 | `&::-webkit-scrollbar` | width:8px | — | Hard | Hard | w-2 |  | high | pseudo-element |
| 704 | `&::-webkit-scrollbar-track` | background:transparent | — | Hard | Hard | bg-transparent |  | high | pseudo-element |
| 708 | `&::-webkit-scrollbar-thumb` | border:2px solid transparent; border-radius:9999px; background-color:var(--modal-scrollbar); background-clip:content-box | — | Hard | Hard | border-2 border-transparent rounded-full bg-modal-scrollbar [background-clip:content-box] |  | high | pseudo-element |
| 715 | `&::-webkit-scrollbar-thumb:hover` | background-color:var(--modal-scrollbar-hover) | — | Hard | Hard | hover: bg-modal-scrollbar-hover |  | high | pseudo-element |

