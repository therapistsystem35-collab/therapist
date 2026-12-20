## Home page parity recon (PROD vs PLAY vs BRANCH). Read-only, nothing edited.

### File keys (full paths; refs below are `KEY:relative/path:line`)
- **P** = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main (PROD)
- **Y** = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/play (PLAY)
- **B** = /home/user/myproject (BRANCH)

Example: `P:resources/views/public/home.blade.php:171` means /tmp/.../scratchpad/main/resources/views/public/home.blade.php, line 171.

### Headlines
1. BRANCH is built on PLAY's structure, not PROD's. It has a visible 7-question FAQ, a 7-item FAQPage block, a WebSite JSON-LD block, and PLAY's hero `support` copy.
2. BRANCH drops PROD's hero motion (copy stagger, media fade, card entrance, loader) and PROD's waiting-list card look.
3. Plan cards differ in almost every typographic and spacing value, and lack the discount box, the recommended ring, the unavailable state, the hover lift, and the custom-card surface.
4. Breakpoint boundaries differ at exactly 960 px, which makes the BRANCH hero thread misalign at that width. Hero top padding is also wrong (see section 1).
5. The BRANCH waiting-list phone placeholder differs from PROD and PLAY.

---

## 1. PROD sections, top to bottom, with BRANCH verdict

Font family for PROD is Manrope (`P:public/css/filament/public/home.css:86`), with `--tl-font-ar` for Arabic (`:179`). BRANCH's font-family was not verified.

### Hero (`P:resources/views/public/home.blade.php:171-261`; CSS `P:public/css/public-home.css:214-541`)

| Element | PROD spec | BRANCH (`B:resources/js/site/marketing/home/HomeHero.tsx`) | Match |
|---|---|---|---|
| Section box | min-h `clamp(620px,52vw,720px)` (auto ≤960). Padding-top = `--tl-nav-clearance` + 2rem = 100px desktop, +1.75rem = 96px ≤960, +1.25rem = 88px ≤600. Nav clearance = 12px + 56px nav (`P:home.css:81-83`). Padding-bottom 2.5rem / 2rem / 1.25rem. BG `#FAFBFD` | Same min-h and pb (`:237`). `pt-8` is overridden by the site rule `B:resources/js/spa/styles/site.css:70-72` (`calc(4.5rem + 2rem)` = 104px at every width, since HomeHero doesn't set `--site-hero-pt`). BG `bg-background` = `#FFFFFF` (`B:resources/js/spa/styles/tokens.css:12`) | NO: top padding 104 vs 100/96/88px; BG #FFF vs #FAFBFD |
| Photo | `img.tl-ph-hero__bg` `Images/homepage.webp` 1672×941, alt "", decoding async, fetchpriority high. object-fit cover; object-position 72% center, 74% ≤1120, 68% 38% ≤960, 62% 32% ≤600, 58% 28% ≤380 (`P:blade:177-185`, CSS `:267-273, 2387, 2420, 2766, 2961`) | Same src, size, and positions (`:240-249`) | YES |
| Loader | `x-logo-loader` overlay, bg rgba(250,251,253,.94), shown until hero-ready (`P:css:227-241`, `P:blade:172-174`) | None | NO |
| Eyebrow | `p`, 0.6875rem (`text-caption`), 700, ls .14em, lh 1.55, uppercase, flex-col gap .2rem, mb 1.35rem. Line 1 `#4CAF93`; line 2 `#0F172A`. ≤600 font .75rem, mb 1rem. ≤960 both lines green-dark | Type values match (`:256`). Line 1 `text-site-accent brightness-75` (about #39836E, not #4CAF93). Line 2 `text-foreground` | PARTIAL (colour) |
| H1 | clamp(1.75rem,3.1vw,2.625rem), 500, lh 1.08, ls -0.02em, max 650px, text-balance, mb 1.25rem. Line 1 `#0F172A`; line 2 green-dark `color-mix(green 72%, text)` (about #3F8A79). ≤1120 clamp(1.625,3.2vw,2.375); ≤600 clamp(1.75rem,7.5vw,2.125rem), mb 1.125rem | Sizes match (`:261-267`). Line 2 brightness-75 approximates green-dark | PARTIAL (colour approx) |
| Support | clamp(.875rem,1.4vw,1rem), lh 1.65, colour `mix(ink 68%, text-secondary)`, max 48ch, mb 2rem. ≤600 .9375rem lh 1.7 mb 1.5rem | Sizes match; `text-foreground/75` (`:269`). Copy differs (section 7) | PARTIAL (copy) |
| CTA primary | `.tl-btn.tl-ph-hero__cta--primary`: min-h 50px, radius 12px, 700, .95rem, padding 0 22px, bg `#4CAF93`, text `#FFFFFF`, border 1px green, shadow `0 10px 24px rgba(76,175,147,.28)` + `0 2px 6px rgba(31,42,55,.06)`. Hover: bg green-dark, lift -1px, bigger shadow. Arrow nudges 3px on hover, .28s (`P:css:372-404`) | `CtaLink variant="green" arrow` (`B:ui.tsx:14,19-25`): radius, min-h, font size, lift and arrow nudge match. Text `text-site-on-solid` (#FAF9F6, not #FFF). Shadow `shadow-lg shadow-site-accent/30`. Hover is `brightness-90`, not the darker bg | PARTIAL |
| CTA ghost | bg rgba(255,255,255,.72), border 1.5px green 42%, text ink, shadow `0 2px 8px rgba(31,42,55,.04)`. Hover: bg #FFF, border green, text green-dark (`P:css:406-418`) | `ghost-light` (`B:ui.tsx:15`): `border-[1.5px] border-site-accent/40`, `bg-background/70`, `shadow-sm`. Hover border and bg match approximately | PARTIAL (approx) |
| Actions row | gap .875rem; mb 2rem; ≤600 column, max 22rem | gap-3.5, mb-8, max-w-88 ≤600 (`:273`) | YES |
| Connector thread | `svg.tl-ph-hero__thread` path stroke `#60A5FA`, 2px, round caps (`P:css:535-541`) | `stroke-primary/60` = #1A6B9E at 60% (`:296`) | NO (colour) |
| Feature-card positions | Desktop: appointments 2%/2% right, whatsapp 18%/34%, session 36%/3%, patient 55%/30%, progress 78%/2%. Stacked percentages per breakpoint (`P:css:666-690, 2550-2790`) | Identical percentages at every breakpoint (`B:HomeHero.tsx:28-56`) | YES |
| Card box | width `clamp(10.75rem,12.5vw,12rem)` (≤1120 `clamp(10rem,17vw,11.25rem)`); min-h 4.875rem (≤1120 4.625rem); padding .5625rem .6875rem; gap .5rem; radius 1rem; bg rgba(255,255,255,.94); border 1px rgba(255,255,255,.72); shadow `0 10px 28px rgba(20,50,80,.08)` + `0 2px 6px rgba(20,50,80,.04)`; backdrop blur(12px) saturate(140%) (`P:css:543-567`) | Size, padding, gap, radius match (`B:HomeHero.tsx:61-66`). `bg-background/95` approximates. Shadow `shadow-elevated-soft` = `0 18px 40px rgb(31 42 55 / 10%)` (`B:tokens.css:663`). Saturate is 150%, not 140% | PARTIAL (shadow) |
| Card hover | translate 0 -4px, scale 1.015, shadow `0 20px 46px rgba(20,50,80,.14)`; .4s/.3s (`P:css:569-575`) | `hover:-translate-y-1 hover:scale-[1.015] hover:shadow-elevated` (= `0 28px 80px 14%`); duration-300 | PARTIAL |
| Card icon chip | 1.625rem square, radius .4375rem; blue bg `color-mix(blue 14%, #fff)`, green bg `color-mix(green 16%, #fff)`; icon 15px (Heroicons outline; whatsapp svg 15px) | `size-6.5`, `bg-primary/15` and `bg-site-accent/15` (≈). `Icon size="sm"` = size-4 = 16px (`B:resources/js/spa/components/common/icons/Icon.tsx:7`). Icon glyph set is in-house, not Heroicons | PARTIAL (1px; glyph set not visually checked) |
| Card title | 0.8125rem, 700, lh 1.25, ink, 2-line clamp, mb .15rem. ≤960 .72rem nowrap; ≤600 .68rem; ≤380 .63rem | `text-small font-bold leading-tight line-clamp-2 mb-[.15rem]` plus the same breakpoint sizes | YES |
| Card copy | 0.625rem, lh 1.4, `#6B7280`, 2-line clamp; ≤1120 .6rem; hidden ≤960 | `text-micro leading-[1.4]`, `max-desktop` .6rem, `max-tablet:hidden`. Colour is `muted-foreground` = #667085 (`tokens.css:27`) | PARTIAL (colour) |
| Card entrance | opacity 0→1, translate 0 12px→0, scale .98→1, .4s ease-out. Delays: appointments .5s, whatsapp 1.6s, session 2.3s, patient 3.0s, progress 3.7s (`P:css:471-505`) | None | NO |
| Hero copy stagger | `[data-hero-animate]` opacity 0 + translateY 14px→0, .65s ease-out; delays eyebrow .05s, heading .18s, support .32s, actions .46s (`P:css:423-438`) | None | NO |
| Media entrance | `.tl-ph-hero__media` opacity 0, scale 1.015→1, .9s ease-out, .1s delay (`P:css:441-451`) | None | NO |
| Card float | translateY 0→-7px→0, ease-in-out infinite. Durations 6 / 6.8 / 7.5 / 8 / 7s. Desktop delays 1.05 / 2.15 / 2.85 / 3.55 / 4.25s. Stacked delays 0 / 1.2 / 0.6 / 0.3 / 1.5s (`P:css:692-741, 2550-2578`) | Same durations and both delay sets (`B:HomeHero.tsx:29-57`, WAAPI in `useHeroScene`) | YES |

### Waiting-list band (`P:resources/views/public/partials/waiting-list-section.blade.php:18-203`; CSS `P:public/css/public-home.css:2135-2372`, `P:public/css/filament/public/waiting-list.css`)

Conditional on `WaitingListVisibility::isOpen()`. Both PROD and BRANCH render it directly after the hero.

| Element | PROD spec | BRANCH (`B:resources/js/site/marketing/home/HomeSections.tsx:63-117`) | Match |
|---|---|---|---|
| Section | `.tl-section`: padding-block 3.5rem / 2.75rem / 2.25rem. No background, no borders | `py-[clamp(2.5rem,6vw,4rem)]`, `border-y border-foreground/5`, `bg-linear-to-b from-primary/5 via-background to-site-accent/5` | NO |
| Card | radius 1.35rem; padding 1.4rem 1.5rem (≤960 1.3rem 1.35rem); border 1px rgba(26,107,158,.18); bg = radial blue 16% at top-left over linear #DFF2FA→#FFF→#EFF9F6; shadow `0 22px 54px rgba(15,23,42,.1)` + `0 4px 12px rgba(15,23,42,.05)`; 0.42rem left accent bar blue→green. Row, align flex-end, gap 1.5rem; ≤600 column gap 1rem | `rounded-3xl` (1.5rem), `p-[clamp(1.3rem,3vw,2rem)]`, `border-foreground/10`, `bg-background`, `shadow-elevated-soft`, `items-center`. No accent bar. ≤600 column gap-4 | NO |
| Kicker | `.tl-kicker`: 0.6875rem, 700, ls .1em, uppercase, blue. Bell badge 1.55rem circle, bg rgba(26,107,158,.12), 14px bell | Caption size and tracking match. Badge `size-6` (1.5rem), `bg-primary/12`. Bell is `Icon sm` = 16px | PARTIAL (icon 14→16px) |
| H2 | clamp(1.5rem,3.5vw,2rem), 700 (`P:waiting-list.css:22-25`) | `text-[clamp(1.5rem,3.5vw,2rem)] font-bold tracking-[-0.03em]` (`:99`). Colour and letter-spacing not verified | YES (size) |
| Lead | 1rem, lh 1.6, muted (`P:waiting-list.css:30-34`) | `text-base leading-[1.6] text-muted-foreground` (`:100`) | YES |
| Trigger | `.tl-btn.tl-btn--primary`: min-h 50px, radius 12px, bg #1A6B9E, shadow `0 8px 20px rgba(26,107,158,.28)`. Contents: an inline launch chip (pill, .76rem/700, 14px calendar icon, "Sep 1") + label + arrow → (`P:blade:41-54`) | Launch chip is a separate span above the button (`:103-106`). Common `Button` with `busy` (`:107`). No arrow | NO (structure) |
| Modal | Overlay rgba(15,23,42,.48), z 80. Dialog width min(42rem,100%), max-height min(100vh-2.5rem, 46rem), radius 1.4rem, bg #FFF, border rgba(15,23,42,.08), shadow `0 32px 80px rgba(15,23,42,.22)` + `0 10px 28px rgba(15,23,42,.1)`. Head padding 1.35rem; body padding 1.2rem 1.35rem 1.35rem; 2.5rem round close button (`P:css:2287-2372`) | `FormModal` (not read) | UNVERIFIED |
| Fields | Label .8125rem/600. Input padding .65rem .85rem, radius .75rem, bg #FFF, font .9375rem. Error .8125rem (`P:waiting-list.css:309-342, 427`) | `Field` / `Input` (not read) | UNVERIFIED |

### Features (`P:blade:350-454`; CSS `P:css:897-1339`)

| Element | PROD spec | BRANCH (`B:resources/js/site/marketing/home/FeatureWheel.tsx`, `HomeSections.tsx:119-129`) | Match |
|---|---|---|---|
| Section bg | `color-mix(surface 92%, blue 8%)` ≈ #ECF3F7 (`P:css:136-138`); padding-block 3.5rem | `bg-primary/8` over white ≈ #ECF3F7; `py-14` | YES |
| Kicker + H2 | Kicker .6875rem/700/ls .1em uppercase blue, mb .75rem. H2 clamp(1.625rem,3.5vw,2.25rem), 600, lh 1.2, ls -0.025em, blue. Section heading max 42rem, mb 2rem (≤960 1.75rem, ≤600 1.5rem). ≤600 H2 clamp(1.375rem,5.5vw,1.75rem) (`P:css:98-118, 2581-2801`) | `SectionHeading` (`HomeSections.tsx:36-47`), same values | YES |
| Wheel size | `min(22rem,86vw)`; ≤600 `min(19.5rem,92vw)` (`P:css:898, 2809`) | `--wheel` identical (`B:FeatureWheel.tsx:309`) | YES |
| Disc | radial + conic gradient; border 1px rgba(15,23,42,.08); shadow `0 22px 48px rgba(10,31,46,.14)` + inset 10px white ring (`P:css:926-941`) | `shadow-elevated` (= `0 28px 80px 14%`); `ring-10 ring-background/55 ring-inset` | PARTIAL (shadow) |
| Rings | Outer dashed 12% inset, rgba(26,107,158,.22); inner solid 28% inset, rgba(76,175,147,.18) (`P:css:943-956`) | `border-dashed border-primary/20` at inset-[12%]; `border-site-accent/20` at inset-[28%] | YES |
| Hub | inset 34%; radial #FFF→#F8FAFC→#E2E8F0; border 1px; shadow inset + `0 10px 24px rgba(10,31,46,.12)` (`P:css:1050-1064`). Spin: kicker .625rem/800/.14em blue; title .75rem/700/lh 1.25, max 7ch (`P:css:1066-1106`) | inset-[34%]; radial from-background via-muted to-border; `shadow-overlay`. Spin kicker/title sizes match. Hub is a `div role="button"` (`:333-343`), not a `<button>` | PARTIAL (semantics) |
| Spokes | w 4.75rem (≤600 4.2rem); min-h 4.35rem (≤600 3.9rem); padding .45rem .35rem; gap .3rem; radius .9rem; border 1px rgba(15,23,42,.08); bg ≈ #F6F7F8; shadow `0 6px 16px rgba(15,23,42,.08)`. Active: border rgba(76,175,147,.45), bg green 16% gradient, shadow `0 0 0 3px rgba(76,175,147,.14)` + `0 10px 22px rgba(47,143,120,.18)` (`P:css:973-1038, 2813`) | Sizes and padding match (`:359`). `bg-muted` = #F3F4F6. Shadow `shadow-card` (1-3px). Active uses `shadow-lg ring-3 ring-site-accent/15` (approx) | PARTIAL (shadow) |
| Spoke icon | 1.85rem square, radius .55rem, bg rgba(26,107,158,.12), icon 16px. Active: bg rgba(76,175,147,.18), icon #2F8F78 (`P:css:1000-1043`) | `size-[1.85rem]`, `bg-primary/12`, `Icon sm` 16px. Active bg-site-accent/20 | YES |
| Spoke label | .625rem, 700, lh 1.2, ls .01em, max-w 4.4rem (`P:css:1017-1027`) | Same (`:366`) | YES |
| Pointer | triangle: .55rem top/bottom, .85rem right green; right -0.15rem; z 6; drop-shadow (`P:css:958-971`) | Same (`:312`); `drop-shadow-sm` | YES (approx shadow) |
| Focus | Spokes 2px primary outline, offset 2px. Spin 2px outline, offset 3px (`P:css:1045-1048, 1103-1106`) | `focus-visible:outline-2 focus-visible:outline-offset-2/3 outline-primary` | YES |
| Stage | width `min(100%,28rem)`; min-h 20rem (`P:css:1151-1157`) | `w-(--stage) min-h-80` (`:381`) | YES |
| Preview media | Figure aspect 16/10; border 1px rgba(15,23,42,.08); radius 1.5rem; bg gradients over #F1F5F9; shadow `0 18px 40px rgba(10,31,46,.1)` (`P:css:1172-1188`) | `aspect-[16/10] rounded-3xl bg-muted` (≈ #F3F4F6); `shadow-elevated-soft` (≈) | YES (approx) |
| Preview image | 895×560 attrs; eager for index 0, lazy others; decoding async; object-fit cover, object-position top center; alt `{title} in TheraLink` (`P:blade:419-431`, CSS `:1214-1234`) | Same attrs, loading, decoding, alt, object-top (`:102-111`). Same eight image files (`:16-23`) | YES |
| Skeleton | linear 110deg #E8EEF5 / #F4F7FB; size 200%; shimmer 1.15s ease-in-out infinite; fade .2s (`P:css:1190-1212, 1236-1243`) | `bg-linear-110 from-muted` (#F3F4F6, not #E8EEF5). WAAPI 1150ms | PARTIAL (colour) |
| Image fade | opacity 0→1, .22s (`P:css:1214-1226`) | `transition-opacity duration-200` | YES (approx) |
| Caption | Title 1.125rem, 700, ls -0.02em, mb .35rem, ink. Copy .9375rem, lh 1.6, muted (`P:css:1300-1317`) | `text-lg font-bold tracking-[-0.02em]`; `text-body-sm leading-[1.6]` (`:386-387`) | YES |
| Wheel hint | .75rem muted, mt .85rem (`P:css:1108-1113`) | `text-xs mt-[0.85rem]` (`:378`) | YES |
| Mobile caption (≤960) | mt 1rem; padding .95rem 1rem 1rem; radius 1rem; border 1px rgba(15,23,42,.08); bg green 10% gradient over rgba(255,255,255,.92); shadow `0 8px 22px rgba(15,23,42,.08)`. Kicker .625rem/800; title .95rem/700; copy .875rem/lh 1.55 (`P:css:1115-1149, 2642`) | `mt-4 px-4 pt-[.95rem] pb-4 rounded-2xl bg-linear-165 …`, `shadow-card`; copy `text-sm leading-[1.55]` (`:372-377`) | PARTIAL (shadow) |

### Problem → Solution (`P:blade:460-590`; CSS `P:css:631-653, 767-892`)

| Element | PROD spec | BRANCH (`B:HomeSections.tsx:131-188`) | Match |
|---|---|---|---|
| Section bg | `#FFF` (`P:css:132-134`) | `bg-background` | YES |
| Legend (≥961 only) | Grid `1fr 2.5rem 1fr`, gap .75rem; .6875rem/800/.14em uppercase. From colour `color-mix(#B91C1C 72%, #64748B)`; to colour #4CAF93; mb .75rem; px .25rem (`P:css:774-797`) | Grid, caption size, tracking, mb-3, px-1 match (`:153`). From `text-destructive/80` (destructive = #E11D48, `tokens.css:31`, not #B91C1C). To `text-site-accent brightness-75` | PARTIAL (colour) |
| Rows | Grid `1fr 2.5rem 1fr`, gap .75rem; padding 1.05rem .25rem; border-bottom 1px rgba(15,23,42,.08) (`P:css:803-817`) | `py-[1.05rem] px-1 border-foreground/10` (`:163`) | YES |
| Row text | .9375rem, 600, lh 1.45, gap .75rem. From colour `mix(ink 78%, #64748B)`; to ink (`P:css:819-836`) | `text-body-sm font-semibold leading-[1.45] gap-3`; from `text-foreground/80`; to `text-foreground` (`:165, 175`) | YES |
| Icon chips | 2rem square, radius .625rem. From bg rgba(220,38,38,.08) with icon #B91C1C; to bg rgba(76,175,147,.16) with icon #2F8F78 (`P:css:838-861`) | `size-8 rounded-[0.625rem]`. From `bg-destructive/8 text-destructive` (wrong hue). To `bg-site-accent/16 text-site-accent brightness-75` | PARTIAL (colour) |
| Icons (18px) | Pairs: folder-open→folder; calendar-days→calendar; chart-bar→presentation-chart-line; clipboard-document-list→document-check; bell-alert→bell; clock→heart (`P:blade:478-600`) | Pairs: row 1 Folder→Folder (glyph differs); row 3 ChartColumn→ChartPie (differs); row 4 ClipboardList→FileText (differs); rows 2, 5, 6 close (`:132-137`) | PARTIAL (3 of 6 glyphs) |
| Before/With tags | Hidden on desktop; shown ≤960. Padding .24rem .55rem; radius 999px; .625rem/800/.11em uppercase. From #B91C1C on rgba(220,38,38,.08); to #2F8F78 on rgba(76,175,147,.14) (`P:css:631-653`) | `TAG` class: hidden, `max-tablet:inline-flex`, same padding and font (`:140`). From colour wrong hue; to text is `text-foreground`, not green | PARTIAL (colour) |
| Row hover | Gradient bg (red 3% left, green 6% right), bg transition .18s; arrow +2px and opacity 1 (`P:css:876-892`) | Same gradient classes and group-hover arrow (`:163, 172`) | YES |
| Arrow | heroicon-m-arrow-right 16px, blue at opacity .7 (`P:css:863-874`) | `ArrowRightIcon sm` 16px, `text-primary opacity-70` | YES |
| Mobile to-box (≤960) | Row 1 column, gap .55rem, padding-block 1.15rem; to-box padding .7rem .8rem, radius .75rem, border 1px rgba(76,175,147,.22), bg green 10% (`P:css:2585-2611`) | Same values (`:175`) | YES |

### Testimonials (`P:blade:606-634`; CSS `P:css:1344-1464`)

| Element | PROD spec | BRANCH (`B:HomeSections.tsx:190-317`) | Match |
|---|---|---|---|
| Section bg | `color-mix(blue 8%, surface)` ≈ #ECF3F7 (`P:css:140-142`) | `bg-primary/8` | YES |
| Track and card width | Gap 1.25rem (≤600 1rem). Card width `min(22rem,78vw)` (≤600 `min(18.5rem,84vw)`) (`P:css:1344-1351, 2824-2827`) | `--gap:1.25rem`, `--card-w` identical (`:293`) | YES |
| Card | padding 1.5rem 1.5rem 1.375rem (≤600 1.25rem 1.2rem 1.15rem); radius 1.5rem (≤600 1rem); border 1px rgba(15,23,42,.08); bg `--marketing-surface` = #FAF9F6; shadow `--hp-shadow-xs` (`P:css:1409-1417`) | `px-6 pt-6 pb-5.5 rounded-3xl`; `bg-site-surface` (#FAF9F6); `shadow-sm` (`:306`) | YES |
| Quote | .9375rem, lh 1.7, colour `--marketing-muted` = #94A3B8 (`P:css:1432-1438`, `P:home.css:96`) | `text-body-sm leading-[1.7] text-muted-foreground` = #667085 (`:308`) | NO (colour) |
| Mask and reduced motion | Mask 4% / 96% fade; reduced motion wraps the cards (`P:css:1358-1374, 1440-1464`) | Mask (`:295`); `motion-reduce` wrap (`:298`) | YES |

### Plans (`P:resources/views/partials/public-subscription-plans.blade.php:27-230`; CSS `P:css:1475-1925`)

| Element | PROD spec | BRANCH (`B:resources/js/site/components/PlanComparison.tsx`, `B:resources/js/spa/components/common/PricingCard.tsx`, `HomeSections.tsx:320-353`) | Match |
|---|---|---|---|
| Section bg | `#FFF` (`P:css:144-146`) | `bg-background` | YES |
| Billing bar | flex center, gap 1rem, mb 2.5rem; ≤600 column, gap .75rem, mb 1.75rem (`P:css:1481-1488, 2834-2839`) | `gap-3`, then the grid has `gap-8` (2rem) (`:104, 103`) | PARTIAL (2rem vs 2.5rem; ≤600 1.75rem) |
| Billing label | .875rem, 500, `#94A3B8`, nowrap (`P:css:1490-1495`) | `text-label font-medium text-muted-foreground` (`:106`). Size not verified; colour #667085 | PARTIAL |
| Toggle | Pill, bg rgba(15,23,42,.04), border 1px rgba(15,23,42,.09), padding .25rem, gap .25rem. Buttons padding .375rem 1rem, .8125rem/500. Active: blue bg, white text, 600, `shadow-sm` (`P:css:1497-1531`) | `SegmentedControl` (not read) | UNVERIFIED |
| Grid | flex-wrap, centred, gap 1.5rem, max 68rem; card basis 18rem, max-width 22rem (`P:css:1534-1558`) | `grid gap-5 md:grid-cols-2 lg:grid-cols-3` (`:119`). Gap 1.25rem; 2 cols at 768, 3 cols at 1024 | PARTIAL |
| Card | Padding 1.875rem; radius 1.5rem; border 1px rgba(15,23,42,.09); bg #FFF; shadow `--hp-shadow-sm`; gap 1rem; ≤600 padding 1.25rem 1.1rem, radius 1rem, gap .85rem (`P:css:1545-1558, 2858-2864`) | `PricingCard`: `p-5` (1.25rem), `rounded-lg`, `border-border` (#E5E7EB), `bg-card`, `shadow-card`, `gap-4` (`PricingCard.tsx:39`) | NO |
| Recommended ("Basic", `P:blade:59`) | Border transparent; shadow `0 0 0 2px #1A6B9E` + `--hp-shadow-md`. Badge: .6875rem/700/.1em uppercase blue, blue-gradient dot (`P:css:1584-1589, 1640-1659`) | `badge` prop as a generic `Badge` (`PricingCard.tsx:45`). No ring | NO |
| Hover | translateY(-3px), shadow md, .22s. Recommended adds 2px blue ring. Custom card adds green 1px ring (`P:css:1567-1582, 1604-1609`) | None | NO |
| Unavailable card | opacity .62; pointer-events none (`P:css:1591-1594`) | None | NO |
| Card name | 1.1875rem, 600, ls -0.015em, ink; ≤600 1.125rem (`P:css:1661-1668, 2877`) | `text-base font-semibold` = 1rem (`PricingCard.tsx:44`) | NO |
| Price block | min-h 3rem (≤600 2.5rem); flex align flex-start (`P:css:1671-1675, 2881`) | No min-height | NO |
| Amount | 1.875rem, 800, ls -0.03em, ink (`P:css:1721-1726`) | `text-2xl font-semibold` = 1.5rem / 600 (`PricingCard.tsx:47`) | NO |
| Original (struck) | .9375rem, 500, muted, line-through (`P:css:1713-1719`) | `text-base font-normal line-through` (`PlanComparison.tsx:72`) | PARTIAL (size) |
| Qualifier "/ month" | .8125rem, muted (`P:css:1728-1733`) | `text-sm font-normal` (`:74`) | YES |
| Supporting line | flex 0 0 100%; .78rem, 500, lh 1.45, muted (`P:css:1735-1741`) | `text-sm` in a grid (`PricingCard.tsx:48`; `PlanComparison.tsx:90`) | PARTIAL (size) |
| Discount box | Inline box, padding .5rem .75rem, bg rgba(26,107,158,.06), border 1px rgba(26,107,158,.2), radius .5rem. Tag icon .875rem blue; label .8125rem/600 blue; expiry .75rem muted (`P:css:1757-1791`) | `<p class="text-success">` with TagIcon, label and expiry; no box; green (#047857) (`PlanComparison.tsx:91-97`) | NO |
| Contact-only price | "Contact us" 1.375rem, 700, ink (`P:css:1677-1682`) | `text-2xl` via `price()` (`PlanComparison.tsx:61`) | NO |
| Not offered | Title 1rem/600 muted; copy .8125rem lh 1.5 (`P:css:1684-1702`) | Price text `text-2xl`; note `text-sm` (`:67, 85`) | NO |
| Feature list | li .875rem, lh 1.55, gap .625rem, ink; check icon 1rem #4CAF93, mt .15rem; ul gap .625rem (≤600 .55rem) (`P:css:1848-1873, 2885`) | li `text-sm` ✓; gap-2 (.5rem) ✗; check icon `size-4` but `text-success` #047857 ✗ (`PricingCard.tsx:50-57`) | PARTIAL |
| Limits row | 600 weight, ink, !important (`P:css:1875-1878`) | Plain text | NO |
| Starter WhatsApp (not included) | li muted, span line-through, X icon muted (`P:css:1880-1891`, `P:blade:152-155`) | `included:false` → muted + XIcon + sr-only " not included". No strikethrough (`PricingCard.tsx:55-63`) | PARTIAL |
| Basic WhatsApp (highlight) | 600 weight; icon `#2F8F78` (`P:css:1893-1900`, `P:blade:161-164`) | Plain check | NO |
| CTA | `.tl-public-plans__cta`: full width, min-h 50px, margin-top auto; primary `.tl-btn--primary`; custom card `.tl-btn--secondary` (`P:home.css:417-438`, `P:css:1903-1924`) | `ButtonLink` with the same aria-labels (`PlanComparison.tsx:129-153`). Style not verified | aria YES; style UNVERIFIED |
| Custom card | Gradient green 8% over surface; border rgba(76,175,147,.32); "For clinics" label .6875rem/700 green with a 7px green dot; name "Custom"; lede .875rem, muted (`P:css:1597-1638`, `P:blade:180-225`) | `PricingCard` with `badge="For clinics"` (generic Badge). No custom surface (`PlanComparison.tsx:137-156`) | NO |
| Feature sets | Limits (contact-only: capacity tailored, else "Up to N patients · storage"), appointments/records, cases/sessions, progress/reports. Starter adds partial analytics and WhatsApp X. Basic adds full analytics and WhatsApp highlight (`P:blade:121-165`) | Same keys and tier logic (`HomeSections.tsx:320-335`). Tier comes from `HomePageProps.php:65-71` by name | YES (content) |

### Clinical record (`P:resources/views/public/partials/clinical-record.blade.php:1-426`; CSS `P:css:1930-2046`)

| Element | PROD spec | BRANCH (`B:HomeSections.tsx:355-392`, `B:recordDrawings.ts`) | Match |
|---|---|---|---|
| Section | border-bottom 1px `--tl-border` rgba(31,42,55,.1); bg #FFF; padding 3.5rem (`P:css:1930-1932`) | `border-b border-foreground/10 bg-background py-14` (`:360`) | YES |
| Wrap | max 72rem; gap clamp(2.5rem,5vw,3.5rem) (`P:css:1934-1941`) | `max-w-6xl gap-[clamp(2.5rem,5vw,3.5rem)]` (`:361`) | YES |
| H2 | clamp(1.75rem,4vw,2.5rem), 600, lh 1.2, ls -0.025em, blue, text-wrap balance. Header max 40rem (`P:css:1943-1958`) | Same (`:363`) | YES |
| Lead | clamp(.9375rem,1.4vw,1.0625rem), lh 1.7, colour #6B7280 (`P:css:1960-1966`) | Same size and lh; `text-muted-foreground` (#667085) (`:364`) | PARTIAL (colour) |
| Grid | 1 column; ≥768 3 columns (`P:css:1968-1971, 2025-2028`) | `grid-cols-1 md:grid-cols-3` (`:367`) | YES |
| Stage | <768: border-top, pt and mt 2.5rem (not first). ≥768: padding-inline 2rem; border-inline-start 1px; first has no border or start padding; last has no end padding (`P:css:1973-2045`) | Equivalent classes (`:371`) | YES |
| Number | .75rem, 600, ls .08em, #6B7280 (`P:css:1988-1994`) | `text-xs font-semibold tracking-[0.08em] text-muted-foreground` (`:373`) | PARTIAL (colour) |
| H3 | mt .75rem; 1.0625rem, 600, lh 1.35, ls -0.015em, ink (`P:css:1996-2004`) | Same (`:374`) | YES |
| Copy | mt .5rem; max 20rem; .9375rem, lh 1.65, #6B7280 (`P:css:2006-2012`) | Same size, lh and max-w; muted colour (`:375`) | PARTIAL (colour) |
| Drawing | mt 2rem; svg block, h 10rem, w 100%, colour #4CAF93; viewBox 0 0 320 180; aria-hidden (`P:css:2014-2023`) | `mt-8 block h-40 w-full text-site-accent` (`:376-377`) | YES |
| Drawing data | 3 inline SVGs; 238 circles + 147 lines (385 elements; same count as PLAY) | `RECORD_DRAWINGS`, same coordinates (spot-checked first and last values) | YES |

### Closing CTA (`P:resources/views/public/partials/closing-cta.blade.php:1-14`; CSS `P:css:2051-2106`)

| Element | PROD spec | BRANCH (`B:HomeSections.tsx:453-473`) | Match |
|---|---|---|---|
| Section | `.tl-section`: padding-block 3.5rem top and bottom (≤960 2.75rem; ≤600 2.25rem); bg #FFF | `pt-14 pb-0` (`:461`) | NO (bottom padding is 0 vs 56/44/36px) |
| Wrap and H2 | `.tl-close` max 36rem, centred. H2 clamp(1.75rem,4vw,2.35rem), 600, lh 1.2, ls -0.025em, blue, balance (`P:css:2051-2066`) | `max-w-xl`; same H2 (`:463-464`) | YES |
| Lead | mt .875rem; max 32rem; 1.025rem, lh 1.7; #6B7280 (`P:css:2068-2074`) | `mt-3.5 max-w-128 text-[1.025rem] leading-[1.7] text-muted-foreground` (`:465`) | YES (colour approx) |
| Actions | Flex wrap, centred, gap .75rem, mt 1.5rem; ≤640 column width min(100%,20rem) (`P:css:2076-2106`) | `gap-3 mt-6`; `max-sm` column min(100%,20rem) (`:466`) | YES |
| Primary button | `.tl-btn--primary` with blue shadow `0 8px 20px` 28% | `CtaLink` primary, but the parent `[&_a]:shadow-none` removes the shadow (`:466`) | NO (shadow) |
| Secondary button | Transparent bg; border blue 38%; text blue; hover tint bg, border blue, text blue-dark (`P:css:2085-2097`) | `variant="outline"` (`ui.tsx:16`): border primary/40, text primary, hover bg-primary/8 | YES (approx) |

### FAQ (no PROD section)
- PROD has no visible FAQ. Only a 3-item FAQPage JSON-LD block exists (`P:blade:645-676`).
- BRANCH has a visible FAQ section (`B:HomeSections.tsx:395-418`, `B:ui.tsx:64-83`, native `<details>` with plus/minus marker).
- PLAY has the same visible FAQ (`Y:resources/views/public/home.blade.php:665-684`, 7 items, `tl-faq` rules in `Y:public/css/public-home.css`).

### Head meta (for completeness)
- Title and og_title match: "Physiotherapy Practice Management Software | TheraLink" (`P:lang/en/public/seo.php:5, 7`; `B:lang/en/site.php:42, 44`).
- Meta description and og_description differ. PROD (`P:lang/en/public/seo.php:6, 8`) reads "Physiotherapy practice management software for clinics in Lebanon. …". BRANCH (`B:lang/en/site.php:43, 45`) prefixes "TheraLink is …".

---

## 2. Breakpoints

**PROD** (all in `P:public/css/public-home.css` unless noted)
- `max-width:1120px` (`:2377`): hero grid becomes 1fr / 1.2fr; smaller feature-card width and min-height; copy .6rem; background position 74%.
- `max-width:960px` (`:2404`): hero stacks (block layout), with cards absolutely positioned in stacked percentages, copy centred, card copy hidden, title nowrap. Swap legend hidden; rows 1 column; tags shown; wheel flex-wraps; mobile caption shown; waiting-list card stacks; modal 40rem. Section gap 2.75rem; hero top padding +1.75rem.
- `max-width:768px` (`:2665`): card max-width and positions.
- `min-width:768px` (`:2025`): record grid becomes 3 columns with dividers.
- `min-width:961px` (`:656`): desktop floating cards, S-curve positions, desktop float delays (`:692-715`).
- `max-width:640px` (`:2099`): close actions become a column.
- `max-width:600px` (`:2700`): section gap 2.25rem, side padding 1.25rem; hero top padding +1.25rem; eyebrow .75rem; column CTAs; wheel 19.5rem; testimonial card min(18.5rem,84vw); plans billing bar column, toggle full width, cards 100% width; waiting card column.
- `max-width:430px` (`:2922`): card positions and max-widths.
- `max-width:380px` (`:2956`): side padding 1rem; background position 58% 28%; card padding.
- `prefers-reduced-motion: no-preference` (`:192, 423, 876, 1319, 1567, 1604, 1744, 2214`) and `reduce` (`:175, 743, 1245, 1440`).

**BRANCH** (`B:resources/js/spa/styles/site.css:20-26`)
- Custom tokens: phone-sm 380, phone 430, phone-lg 480, tablet-sm 600, tablet 960, desktop-sm 1080, desktop 1120. Tailwind defaults used: sm 640, md 768, lg 1024.
- Used on home: `max-desktop` (<1120), `max-tablet` (<960), `tablet` (≥960), `max-tablet-sm` (<600), `max-phone` (<430), `max-phone-sm` (<380), `max-phone-lg` (<480, CTA full width), `max-md` (<768), `md` (≥768, record grid), `max-sm` (<640, close actions), `lg` (≥1024, plan columns).
- JS: `matchMedia('(min-width: 961px)')` for hero thread geometry (`B:HomeHero.tsx:120`), plus reduced-motion checks.

**Differences**
- Boundaries are exclusive in BRANCH (`max-*` is `<`) and inclusive in PROD (`max-width`). At exactly 600, 640, 768, 1120, 430 and 380 px, BRANCH takes the wider layout and PROD the narrower one.
- At exactly **960 px**: PROD is stacked (≤960). BRANCH CSS `tablet:` (min-width 960) applies the floating desktop card layout, while the JS thread uses `min-width:961` and joins the stacked (right) edges. The result is a thread that does not meet the desktop cards.
- BRANCH adds a 1024 px step for plan columns (`lg:grid-cols-3`). PROD has no 1024 step; its cards flex-wrap instead.

---

## 3. Animations and interactions

| Element | PROD (duration / easing / trigger / driver) | BRANCH | Match |
|---|---|---|---|
| Hero ready gate | `.hero-ready` set after bg image decode, or 2s fallback. Double rAF, then `startHeroThread` at 900ms (`P:public/js/public-home.js:221-258`). Inline head script force-reveals after 2s (`P:blade:98-122`) | `markReady` after bg decode or 2000ms; `layout()` and `setWalking` at 900ms (`B:HomeHero.tsx:156-176`) | YES (timing) |
| Hero thread draw | stroke-dashoffset linear 2.8s, starts at 900ms (`P:public-home.js:190-219, 234`; CSS `:463-469`). Colour #60A5FA | WAAPI `strokeDasharray`/`Offset` linear 2800ms (`:217-220`). Colour primary/60% | Timing YES; colour NO |
| Hero copy stagger | .65s ease-out; delays .05/.18/.32/.46s (`P:css:423-438`) | None | NO |
| Media fade | .9s ease-out, opacity and scale (`P:css:441-451`) | None | NO |
| Card entrance | .4s ease-out; delays .5/1.6/2.3/3.0/3.7s (`P:css:471-505`) | None | NO |
| Card float | ease-in-out infinite, 6/6.8/7.5/8/7s, 7px travel; desktop and stacked delays (`P:css:692-741`) | WAAPI same durations, travel and delays (`B:HomeHero.tsx:133-153`) | YES |
| Card hover | .4s / .3s, lift 4px, scale 1.015, bigger shadow (`P:css:569-575`) | Lift 4px, scale 1.015, `duration-300`, `shadow-elevated` | PARTIAL |
| Scroll reveal (`.tl-reveal`) | opacity 0→1, translateY 1.125rem→0, .6s ease. Stagger classes; IntersectionObserver threshold .15, rootMargin `0 0 -40px` (`P:css:161-173`, `P:js:298-338`) | `useReveal`: shared IO, threshold .15, rootMargin -40px; hidden → shown in .5s, translate 1rem (`B:resources/js/site/marketing/useReveal.ts`) | YES (approx) |
| Scroll reveal (`[data-reveal]`) | opacity 0→1, translateY 1rem→0, .5s ease-out, gated on `.js-ready`; plan card stagger .1 / .2 / .3 / .4s (`P:css:192-208`) | `useReveal` only (section headings and wrappers). No plan-card stagger | PARTIAL |
| Reveal fallback | Inline head script reveals everything after 2s (`P:blade:117-120`) | None needed (SSR visible) | n/a |
| Billing toggle crossfade | `.is-fading` opacity 0, .15s ease-out, rAF swap (`P:css:1744-1754`, `P:js:497-513`) | None | NO |
| Billing toggle buttons | Background, colour, shadow transitions .15s (`P:css:1518`) | `SegmentedControl` (unverified) | UNVERIFIED |
| Testimonials marquee | CSS keyframes, translate to loop distance, duration loop/42 s, linear infinite. Starts after JS adds `.is-animated` (`P:css:1394-1407`, `P:js:575-648`). Pauses on hover, focus-within, and off-screen via `.is-paused` (IO threshold .05) | WAAPI linear, duration loop/42 s. Pauses on pointerenter, focusin, and off-screen via IO (`B:HomeSections.tsx:196-282`) | YES |
| Feature wheel animation | `.is-animating` transition transform .7s `cubic-bezier(.16,1,.3,1)` on disc and spokes; cleared after 750ms (`P:css:1319-1323`, `P:js:777-789`) | `transition-transform duration-700 ease-[cubic-bezier(0.16,1,0.3,1)]` for 750ms (`B:FeatureWheel.tsx:141-148, 304`) | YES |
| Wheel drag and inertia | Pointer capture; velocity decays x0.95 per frame; stop below 0.08; settle to nearest (`P:js:835-952`) | Same constants (`B:wheelMath.ts:6-7`) and settle (`FeatureWheel.tsx:166-220`) | YES |
| Spin button | Random hops 2 to count; 2 full spins (`P:js:954-962`) | Same (`FeatureWheel.tsx:265-268`) | YES |
| Keyboard | Arrows, Home, End on the root (`P:js:969-995`). Spokes are `<button>`s with no Enter handler | Arrows, Home, End; Enter and Space select spokes and hub (`FeatureWheel.tsx:270-302`) | PARTIAL (BRANCH adds Enter/Space) |
| Preview panel in | .28s ease-out, opacity .35→1, translateY 6px→0 (`P:css:1325-1339`) | WAAPI same (`FeatureWheel.tsx:89`) | YES |
| Skeleton shimmer | 1.15s ease-in-out infinite, bg-position keyframes (`P:css:1190-1243`) | WAAPI 1150ms (`FeatureWheel.tsx:78`) | YES |
| Problem row hover | bg transition .18s; arrow +2px and opacity 1 (`P:css:876-892`) | `transition-colors duration-200`; `group-hover` (`:163, 172`) | YES |
| Plan card hover | translateY(-3px), shadow md, .22s; recommended ring; custom ring (`P:css:1567-1609`) | None | NO |
| Waiting-list card | Entrance: opacity .01→1, translateY 1.25rem and scale .96→1, .54s. Accent bar scaleY 0→1 .58s (delay .1s). Bell ring `tl-waiting-list-bell-ring` .4s (delay .14s). Hover lift -3px (`P:css:2214-2285`) | Reveal only (opacity and translate, .5s). No bar, no bell, no hover lift | NO |
| Buttons | `.tl-btn` lift -1px, .18s; primary hover darker bg and bigger shadow (`P:home.css:390-431`) | `CtaLink` lift -px, arrow nudge; hover brightness-90 | PARTIAL |
| Close button | bg and lift transition .2s (`P:css:2349-2367`) | Not read | UNVERIFIED |
| Counters | None on PROD home | None on BRANCH home | YES |
| Accordion or FAQ | None on PROD home (`.tl-public-plans__details*` CSS at `P:css:1793-1845` is dead; the partial has no details element) | Native `<details>` with plus/minus (`B:ui.tsx:64-83`) | NO (BRANCH adds FAQ) |
| Modal (waiting list) | Plain JS: focus trap, Escape, backdrop close, `tl-modal-open` body lock; separate success dialog with `is-visible` transition (`P:js:1013-1137, 1252-1335`) | `FormModal` (not read) | UNVERIFIED |
| Focus rings | Wheel items and spin: 2px blue outline (`P:css:1045-1048, 1103-1106`) | Same (`FeatureWheel.tsx:336, 356`) | YES |

---

## 4. Plan preview

**PROD data path**
- `P:app/Domains/Subscriptions/Services/SubscriptionPlanPreviewService.php:27-64` builds the payload with `activeOnly: true`. It drops free-trial plans. It sorts paid plans first, lowest price first, then contact-only plans, then by id.
- Periods are `[1, 12]` (`P:app/Domains/Subscriptions/Support/SubscriptionPlanPricing.php:23-26`).
- Fields per plan: `id`, `name`, `desc` (unused in the Blade), `monthly_price`, `monthly_price_label` (JS payload only), `max_patients`, `max_storage_label`, `periods` (each: `available`, `base_display_label`, `discounted_display_label`, `has_discount`, `supporting_price_label`, `discount.label`, `discount.expiry_label`).
- Formatting: `SubscriptionPlanPricing::formatMoney` gives `$` plus `number_format` (0 decimals if whole, otherwise 2), so thousands use commas. `formatStorage` gives GB or MB in English. `formatDiscountLabel` gives "N% off" or "$X off". `periodLabel` gives "1 month" or "N months". All English.
- Hard-coded English in PHP: `'Valid until '` and `'No expiry date'` (`SubscriptionPlanPreviewService.php:132-133, 183-185`); `'billed annually · '` (`:202`); the `' & '` join (`:155`); `'M j, Y'` date format (`:132`).
- Partial logic (`P:partials/public-subscription-plans.blade.php:54-66`): `$isRecommended`, `$isStarter` and `$isBasic` are name matches on "Basic" and "Starter". The price path uses the period key "1" for the default.
- Cache: none. `P:app/Http/Controllers/PublicSite/HomeController.php:14-21` returns the Blade view directly and recomputes everything per request.

**BRANCH data path**
- `B:app/Http/Controllers/PublicSite/HomeController.php:30-38` calls `HomePageProps::make()` on the same service, then `MarketingHomeCache::sync()` and `SitePage::make()`.
- `B:app/Http/Resources/Site/Marketing/HomePageProps.php:41-76` emits per plan: `id`, `name`, `recommended` (name "Basic", line 65), `contactOnly`, `tier` ("starter", "basic", "other", lines 67-71), `maxPatients`, `storage` (label), and `periods` keyed by month, each with `available`, `price`, `originalPrice`, `supporting` and `discount {label, expiry}`. Contact-only plans send `periods: []`.
- Omitted: `desc`, `monthly_price_label`, `is_active`, `active_discount`. None of these is rendered on PROD.
- Labels are identical to PROD because they come from the same service, including the English strings above.
- Feature bullets are hard-coded per tier in React (`HomeSections.tsx:320-335`), the same as PROD's Blade. Only the tier-name logic and the labels come from the server.
- Cache: `MarketingHomeCache.php:29-39` stores a sha1 fingerprint forever and calls `SitePageCache::forget` when props change. `SitePageCache` TTL not verified. The service still runs per request.
- Not verified: `SitePageCache` TTL, `SitePage::make` behaviour.

**Price rendering diffs** are covered in the plans table in section 1. The main ones are typography, the discount box, the unavailable and contact-only states, and the missing hover and recommended treatment.

---

## 5. Waiting-list section

| Item | PROD | BRANCH | Match |
|---|---|---|---|
| Fields | `full_name` (text, required, minlength 2, maxlength 120, autocomplete name); `phone` (country select + local `type=tel` + hidden `name=phone` E.164); `email` (optional, maxlength 254) | `full_name`, `phone` (`PhoneCountryInput`), `email` (`WaitingListForm.tsx:105-136`). Same limits from `HomePageProps.php:28-32` | YES |
| Phone placeholder | Explicit `:placeholder="__('public/waitlist.phone_placeholder')"` = **+961 70 123 456** (`P:blade:157-166`) | `phone_default_placeholder` = **81 234 567** (`WaitingListForm.tsx:123`) | **NO** |
| Phone input attrs | `inputmode=numeric`, `autocomplete=tel-national`, local maxlength 10 for LB else 19; hidden E.164 maxlength 30 (`P:components/phone-country-input-static.blade.php:83-107`) | `PhoneCountryInput` (not read) | UNVERIFIED |
| Endpoint | `POST /waiting-list` (`P:routes/web.php:94-96`, name `waiting-list.store`) | `POST /waiting-list` (`B:routes/site.php:40-42`) | YES |
| Phone-country list | Full list rendered inline into the page HTML from `PhoneCountryHelper::options()` (`P:components/phone-country-input-static.blade.php:14, 53-77`). Flags lazy-loaded. Default ISO from `split($value)` | Lazy fetch `GET /waiting-list/phone-countries` on first dialog open (`B:routes/site.php:43-44`, `HomeController.php:42-47`), with `Cache-Control: public, max-age=86400`. Shows busy on the trigger; empty list on failure (`HomeSections.tsx:69-82`) | Same source; delivery differs |
| Throttle | `RateLimiter 'waiting-list'`: 10 per hour per IP (sha256) (`P:app/Providers/PublicIntakeServiceProvider.php:52-78`), on the POST route | Same limiter, same POST route (`B:routes/site.php:41`) | YES |
| Phone-country throttle | None (inline) | None (`routes/site.php:43` has no throttle; public GET, cached 1 day) | Same |
| Client validation | Custom JS: name ≥2 and ≤max, phone required and `/^[0-9+().\-\s]{3,30}$/`, email pattern and ≤254, blur and input handlers (`P:public-home.js:1416-1487`) | Native `required` / `minLength` / `maxLength` only; no phone pattern. Relies on 422 (`WaitingListForm.tsx:105-136`) | NO |
| Submit transport | `fetch` with JSON headers; CSRF token refreshed from `GET /csrf-token` first (`P:public-home.js:1363-1385, 1401-1406`) | `api.post` (`WaitingListForm.tsx:65`). No explicit CSRF refresh; depends on the shared client | UNVERIFIED |
| Responses | Success → in-place success dialog with "You're on the list, {first}". 422 → field errors. 419 → session-expired copy. Other → failure copy (`P:public-home.js:1513-1537`) | Success → `Alert` with the same headline and copy. 422 → `axiosFieldErrors`. Other → `failure_message` (`WaitingListForm.tsx:67-72, 92-96`) | YES (no 419 branch) |
| Email | Blank sent as empty; server nulls it | Blank sent as `null` (`:65`) | YES |
| Trigger | Button containing the chip, label and arrow | Chip span outside the button; `Button` with busy state; no arrow (`HomeSections.tsx:102-109`) | NO (structure) |
| Copy | Kicker "Early access"; H2 "Physiotherapist? Join the TheraLink waiting list"; lead "This data will be taken only…"; chip "Sep 1" | Same keys and text (`HomeSections.tsx:93-105`) | YES |
| Dialog | Server re-opens on errors or flash (`P:blade:24, 60`) | SPA state only | n/a |

---

## 6. JSON-LD on the home page

**PROD** (`P:resources/views/public/home.blade.php`)
- SoftwareApplication (L80-91): name `seo.schema_name`; url = publicHomeUrl; description `seo.schema_description` ("…organises patient records…", `P:lang/en/public/seo.php:12`); category `MedicalApplication`; OS Web; inLanguage.
- Organization (from `P:partials/organization-json-ld.blade.php`): name `seo.organization_name`; url; logo `Images/Logo-dashboards.webp`; sameAs from config.
- FAQPage (L645-676): **3** Q/A from `public/home.faq_1..3`. No visible counterpart on the page.
- No WebSite block.

**PLAY** (`Y:resources/views/public/home.blade.php`)
- SoftwareApplication (L80-91): description `public/entity.one_line` (`Y:lang/en/public/entity.php:9`).
- WebSite (L92-106): name `entity.name`; url = app.url; inLanguage [locale, other]; description `entity.one_line`; publisher Organization.
- Organization (partial).
- FAQPage (L658-705): **7** Q/A from `public/home.faq_1..7`, matching the visible section.

**BRANCH** (`B:resources/js/site/marketing/home/HomeSections.tsx`)
- SoftwareApplication (`:428-438`): name `site.seo.schema_name`; url = `canonical`; description `site.entity.one_line`; category `site.seo.schema_application_category` (MedicalApplication, `B:lang/en/site.php:49`); OS; inLanguage.
- WebSite (`:439-448`): name `site.entity.name`; url = siteUrl; inLanguage [locale, other]; description `entity.one_line`; publisher Organization with `site.seo.organization_name`.
- Organization: `MarketingLayout` renders it on every marketing page (`B:resources/js/site/components/head/JsonLd.tsx:25`), with name, url, logo and sameAs.
- FAQPage (`HomeSections.tsx:395-418`): **7** Q/A, the same items as the visible FAQ.

**Verdict**
- BRANCH's JSON-LD node set equals PLAY's. It differs from PROD in three ways: PROD has no WebSite block; the SoftwareApplication description differs; and PROD's FAQPage has 3 items with no visible counterpart.
- PROD's FAQPage markup has no visible FAQ on the page, which is a structured-data concern. BRANCH and PLAY both show a visible FAQ that matches the markup.

---

## 7. Copy

Compared `lang/{en,ar}/public/{home,hero,features,waitlist}.php` for PROD and PLAY, and BRANCH's `lang/{en,ar}/marketing.php` under `home`, `hero`, `features` and `waitlist`.

### Keys whose text differs

| Key (locale) | PROD | PLAY | BRANCH | BRANCH follows |
|---|---|---|---|---|
| `home.faq_*` (en) | 3 Q/A only: faq_1 "What is TheraLink?"; faq_2 "How much does TheraLink cost?"; faq_3 "…right to left layout…" (`P:lang/en/public/home.php:4-9`). No `faq_kicker` or `faq_heading` | 7 Q/A + kicker "Common questions" + heading "What buyers and clinics ask about TheraLink." (`Y:lang/en/public/home.php`). faq_2 is "Who is TheraLink for?"; faq_4 is the cost question; faq_3 says "right-to-left" | Same as PLAY (`B:lang/en/marketing.php:4-21`) | **PLAY** |
| `home.faq_*` (ar) | 3 Q/A only (`P:lang/ar/public/home.php`) | 7 Q/A + kicker + heading (`Y:lang/ar/public/home.php`) | Same as PLAY (`B:lang/ar/marketing.php:4-21`) | **PLAY** |
| `hero.support` (en) | "TheraLink is physiotherapy practice management software for Lebanese clinics. It helps therapists organize appointments, capture notes, and manage patient care so you can focus on what matters most." (`P:lang/en/public/hero.php:18`) | "…for clinics in Lebanon. It brings patient records, appointments, sessions, and progress into one connected workspace so you can focus on care." (`Y:lang/en/public/hero.php:18`) | Same as PLAY (`B:lang/en/marketing.php:38`) | **PLAY** |
| `hero.support` (ar) | "TheraLink برنامج … يساعد المعالجين على تنظيم المواعيد، وتدوين الملاحظات، وإدارة رعاية المرضى لتتمكّن من التركيز على ما يهمّ أكثر." (`P:lang/ar/public/hero.php:18`) | "…يجمع ملفات المرضى والمواعيد والجلسات والتقدّم العلاجي في مساحة عمل واحدة متكاملة لتتمكّن من التركيز على الرعاية." (`Y:lang/ar/public/hero.php:18`) | Same as PLAY | **PLAY** |

### Keys that are identical across all three
- `hero`: eyebrow lines, heading lines, card titles and copy, primary and secondary CTA (en and ar).
- `waitlist` (en and ar): all keys match. This includes `phone_placeholder` = "+961 70 123 456", `phone_default_placeholder` = "81 234 567", and `launch_copy`, `confirmed_copy` and `session_expired`.
- `features` (en and ar): all keys match PROD and PLAY, including plan copy, testimonials, record steps and custom-plan copy.

### Where BRANCH follows PLAY (structure and copy)
- **Structure:** visible FAQ section after clinical record, before closing CTA (PLAY `home.blade.php:658-684`; BRANCH `HomeSections.tsx:395-418`). FAQPage with 7 items. WebSite JSON-LD block. SoftwareApplication description from `entity.one_line`.
- **Copy:** `hero.support` (en and ar) and the entire `home.faq_*` set (en and ar).
- **Where BRANCH differs from both PROD and PLAY:** the waiting-list phone placeholder (BRANCH "81 234 567"; PROD and PLAY "+961 70 123 456", since both pass it explicitly to the phone component). The waiting-list band styling and the plan-card treatment are also BRANCH-only, and not PLAY's either.

### Hard-coded strings

**PROD Blade** (`P:resources/views/public/home.blade.php`, `P:partials/public-subscription-plans.blade.php`, `P:public/partials/clinical-record.blade.php`, `P:public/partials/closing-cta.blade.php`, `P:public/partials/waiting-list-section.blade.php`)
- None in display text. All visible copy goes through `__()` or `PublicTranslator::trans()`.
- `home.blade.php:442`: `{{ $feature['slug'] }}.png` placeholder filename. Not rendered, since every feature has an image.
- `partials/public-subscription-plans.blade.php:59-61`: plan names "Basic" and "Starter" used as logic, not display.
- `partials/public-subscription-plans.blade.php:66`: `$defaultMonths.' '.PublicTranslator::trans(...)` concatenates English for en.

**PROD JS fallbacks** (`P:public/js/public-home.js`): "Contact us", "Not offered", "/ month", "Active discount", "Submitting…", and the English date-bearing fallback "We'll message you soon so you're ready to start using TheraLink from September 1, 2026." (`:1281, 1324`). Only used if `TL_I18N` is missing.

**PROD PHP** (`SubscriptionPlanPreviewService.php` and `SubscriptionPlanPricing.php`): "Valid until", "No expiry date", "billed annually ·", " & ", "% off", " off", "MB", "GB", "N months", "$". All English, so Arabic users see English price and discount text on PROD and on BRANCH.

**BRANCH** (`B:resources/js/site/marketing/home/HomeSections.tsx`, `B:resources/js/site/components/PlanComparison.tsx`): `PlanComparison.tsx:57` uses `${count} ${t(...)}` for non-Arabic. The `→` arrow is a literal in `ui.tsx:23`. Otherwise strings go through `t()`. BRANCH also inherits the English discount and price strings from the server.

---

## 8. Where BRANCH follows PLAY rather than PROD

**Structure**
- Visible 7-question FAQ section (`Y:home.blade.php:665-684` ↔ `B:HomeSections.tsx:395-418`).
- FAQPage JSON-LD with 7 items (`Y:home.blade.php:658-705` ↔ `B:HomeSections.tsx:410-415`).
- WebSite JSON-LD block (`Y:home.blade.php:92-106` ↔ `B:HomeSections.tsx:439-448`).
- SoftwareApplication description from `entity.one_line` (`Y:home.blade.php:86` ↔ `B:HomeSections.tsx:433`).

**Copy**
- `hero.support` (en and ar).
- `home.faq_*` and the FAQ kicker and heading (en and ar).

**Where BRANCH follows PROD**
- Waiting-list structure and copy (identical keys), plan-card content and tier logic, the `Basic` / `Starter` tiers, testimonial and record content, wheel images and positions, hero card copy and positions, and the throttle.

**Where BRANCH matches neither**
- Waiting-list phone placeholder (see section 7).
- Waiting-list band styling (gradient band, borders, card surface, no accent bar). PROD and PLAY both use the plain `.tl-section` with the gradient card.
- Hero motion: PLAY keeps PROD's hero motion (its hero block is identical). BRANCH has none of it (see section 3).

---

## Known BRANCH defects and risks (from reading only)
1. **Hero top padding.** `site.css:70-72` sets `calc(4.5rem + 2rem)` = 104px at every width (HomeHero sets no `--site-hero-pt`). PROD is 100 / 96 / 88px.
2. **960 px boundary.** CSS `tablet:` starts at 960 and JS starts at 961. At exactly 960 the desktop card layout shows with stacked thread geometry.
3. **Phone placeholder** differs from PROD and PLAY (section 7).
4. **Phone validation.** BRANCH has no client-side phone pattern, so bad input waits for a 422.
5. **Hero motion** missing (copy stagger, media fade, card entrance, loader) (section 3).
6. **Shadow tokens.** `shadow-elevated-soft` (`tokens.css:663`) and `shadow-elevated` do not match the PROD hero-card, wheel-disc and waiting-card shadows.
7. **Hub** is a `div role="button"` rather than a `<button>` (`FeatureWheel.tsx:333-343`).
8. **Plan cards** lack the PROD typography, discount box, unavailable and recommended states, hover, and custom-card surface (section 1).

## Not verified (no reads)
- `FormModal`, `SegmentedControl`, `Button`, `Field`, `Input`, `PhoneCountryInput`: styling and behaviour.
- `SitePageCache` TTL.
- BRANCH `font-family` and whether `--background` is overridden for the site portal.
- PROD `home.css:2565` nav-height breakpoint (affects the nav clearance value).
- Heroicons versus in-house icon glyphs, visually.
- Preload tags for BRANCH (PROD preloads homepage.webp and the first feature image).
- PLAY `public-home.css` beyond the FAQ rules.
