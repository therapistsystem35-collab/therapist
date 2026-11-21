READ-ONLY PARITY RECON: About + Policies (PROD=main, PLAY=play, BRANCH=work/from-play). Nothing edited, no tests or browser run. Copy comparisons were done by reading every key, not by machine diff. CSS findings come from the cascade as read; items marked VERIFY should be confirmed in a browser.

FILE KEYS (absolute paths; tables cite [key]:line)
PROD root = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main
- [P.about] PROD root + /resources/views/public/about.blade.php
- [P.policies] PROD root + /resources/views/public/policies.blade.php
- [P.about.css] PROD root + /public/css/filament/public/about.css
- [P.policies.css] PROD root + /public/css/filament/public/policies.css
- [P.home.css] PROD root + /public/css/filament/public/home.css (tokens :47-126, .tl-btn :390-415, icon sizes :288-330, faq :1925-1993, nav 1080 :2563)
- [P.map.js] PROD root + /public/js/filament/public/about-connection-map.js
- [P.policies.js] PROD root + /public/js/filament/public/policies.js (DEAD: no view loads it, no ToC markup exists)
- [P.org] PROD root + /resources/views/public/partials/organization-json-ld.blade.php
- [P.nav] PROD root + /resources/views/partials/public-nav.blade.php (loads public-nav.js at :141; shared, not audited here)
- [P.web] PROD root + /routes/web.php :70-71
- [P.lang.about.en|ar], [P.lang.policies.en|ar] = PROD root + /lang/{en,ar}/public/{about,policies}.php
PLAY root = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/play
- [S.about], [S.policies] = PLAY root + /resources/views/public/{about,policies}.blade.php
- [S.about.css] PLAY root + /public/css/filament/public/about.css:647-649 (adds .tl-about-faq .tl-faq {margin-top:1.5rem}); [S.policies.css] ...policies.css:255-264 (adds .tl-policies-updated). Otherwise PLAY CSS matches PROD (line counts differ only by these blocks); about-connection-map.js identical.
- [S.lang.*] PLAY root + /lang/{en,ar}/public/{about,policies}.php
BRANCH root = /home/user/myproject
- [B.AboutPage] /home/user/myproject/resources/js/site/pages/marketing/AboutPage.tsx
- [B.PoliciesPage] /home/user/myproject/resources/js/site/pages/marketing/PoliciesPage.tsx
- [B.AboutSections] /home/user/myproject/resources/js/site/marketing/about/AboutSections.tsx
- [B.ConnectionMap] /home/user/myproject/resources/js/site/marketing/about/ConnectionMap.tsx ; [B.connectionMap.ts] same dir, connectionMap.ts
- [B.PoliciesSections] /home/user/myproject/resources/js/site/marketing/policies/PoliciesSections.tsx
- [B.ui] /home/user/myproject/resources/js/site/marketing/ui.tsx ; [B.RichText] .../marketing/RichText.tsx ; [B.useReveal] .../marketing/useReveal.ts (NOT used by About/Policies; only home/HomeSections.tsx:27,37,50)
- [B.MarketingHead] .../marketing/MarketingHead.tsx ; [B.MarketingLayout] .../marketing/MarketingLayout.tsx ; [B.JsonLd] /home/user/myproject/resources/js/site/components/head/JsonLd.tsx
- [B.SiteLayout] /home/user/myproject/resources/js/site/components/layout/SiteLayout.tsx (:19 wrapper bg-site-surface, data-site-layout)
- [B.site.css] /home/user/myproject/resources/js/spa/styles/site.css (:40-48 tokens, :65-73 first-block padding rule)
- [B.tokens.css] /home/user/myproject/resources/js/spa/styles/tokens.css (:13 foreground #0f172a, :27 muted #667085, :99 --radius .75rem, :452-464 colour theme, :618-663 radius/shadow/text theme)
- [B.palette.css] /home/user/myproject/resources/js/spa/styles/palette.css:8 (--brand #1a6b9e)
- [B.app.css] /home/user/myproject/resources/js/spa/styles/app.css (:1-44 font-faces; Arabic IBM Plex = static 400/500/600/700 files)
- [B.Icon] /home/user/myproject/resources/js/spa/components/common/icons/Icon.tsx :7-8 (sm=size-4 16px, md=size-5 20px, lg=size-8 32px; Lucide)
- [B.controller] /home/user/myproject/app/Http/Controllers/PublicSite/MarketingPageController.php :18-39
- [B.seo] /home/user/myproject/app/Http/Resources/Site/Marketing/MarketingSeo.php :23 (themeColor), :24-28 (canonical, alternates incl x-default), :39-42 (font preloads)
- [B.routes] /home/user/myproject/routes/site.php :32-33
- [B.lang.en] /home/user/myproject/lang/en/marketing.php :152-278 (about, policies) ; [B.lang.ar] /home/user/myproject/lang/ar/marketing.php :152-278
- [B.SiteChrome] /home/user/myproject/app/Http/Resources/Site/SiteChromeResource.php:78 (contact.email = config contact.to_email)

=====================================================
TOP FINDINGS (highest impact first)
1. Page-top offset: BRANCH first block of <main> gets padding-top calc(4.5rem + 2rem) = 104px at all widths [B.site.css:65-73]. Unlayered rule beats Tailwind's @layer utilities, so pt-8 and max-phone-lg:pt-5 (AboutSections:20, PoliciesSections:65-66) are overridden. PROD About hero = nav-clearance + 20px = 88px (>1080), 84px (<=1080), 76px (<=480) [P.about.css:106-116, P.home.css:2563-2568]. PROD Policies glance = nav-clearance + 64px = 132px (>1080), 128px (<=1080) [P.policies.css:74-78]. BRANCH is 16-28px lower on About and about 24-28px higher on Policies (VERIFY in browser).
2. Cream background: SiteLayout wrapper is bg-site-surface #FAF9F6 [B.SiteLayout:19]. AboutFaq section has no bg, so the new FAQ band renders cream. PROD/PLAY About body is #FFF.
3. Text colours: BRANCH foreground #0F172A and muted #667085 [B.tokens.css:13,27]. PROD text #1F2A37 and secondary #6B7280 [P.home.css:74-75]. Every text-foreground/muted usage is affected.
4. Radius: BRANCH rounded-xl = calc(--radius+4px) = 16px [B.tokens.css:99,625]; rounded-lg = 12px. PROD uses 12px for CTA buttons, about cards, audience note, policy glance cards, protection items, contact panel, and 8px for the policy icon badge and audience pill. Affected BRANCH classes listed in tables.
5. Icons: BRANCH uses Lucide at 16px (sm) or 20px (md) [B.Icon:7-8]. PROD heroicons are forced to 24px by CSS [P.home.css:288-294], with map icons at 20px (17px <=520) [P.home.css:324-347]. Several glyphs differ (see tables).
6. Heading weight: Tailwind preflight sets h1-h6 font-weight: inherit (VERIFY). BRANCH policies h2/h3/h4 (GlanceHeading, SubHeading, protection h4, contact h2) therefore render 400. PROD has no weight set on those selectors, so UA bold 700 applies (no global heading reset in home.css). About headings use font-semibold and match.
7. Policies <=768 PROD cascade (VERIFY): .tl-policies-band {padding: clamp(2rem,5vw,2.75rem) 0} [P.policies.css:1106-1108] comes after .tl-policies-band--glance/legal/contact (same specificity), so at <=768 those bands lose their specific padding. The glance top padding becomes 32-44px, which can sit under the fixed nav. BRANCH uses desktop values. This is probably a PROD bug, not parity.
8. ConnectionMap: connector gradient start is hard-coded #207FBF in PROD [P.about:83-86] and BRANCH uses var(--primary) #1A6B9E [B.ConnectionMap:245-247]. Both are drawn from the same #4CAF93 end stop.
9. About FAQ: PROD has NO visible FAQ. Only a FAQPage JSON-LD with 2 Q/A (about.blade:236-259), so the schema describes content the page does not show. PLAY and BRANCH show 4 disclosures and use the same 4 Q/A in JSON-LD. BRANCH follows PLAY here.
10. Policies: BRANCH adds the "Last updated: 2026-09-19" line (PLAY behaviour; not in PROD).
11. Missing in BRANCH vs PROD: :target highlight on #security-and-privacy [P.policies.css:483-485]; scroll-margin 84px desktop [P.policies.css:467] vs BRANCH scroll-mt-24 96px [B.PoliciesSections:122]; print stylesheet [P.policies.css:1266-1307]; html scroll-padding-top and smooth scroll [P.home.css:143-176] (no site rule found in BRANCH styles, VERIFY); global :focus-visible ring [P.home.css:355-358] (none found in BRANCH site styles, VERIFY).
12. Hover gating: PROD uses (hover:hover) and (pointer:fine) for lifts [P.about.css:435,572,967]. BRANCH uses Tailwind hover: which is (hover:hover) only, so hover lifts also fire on touch laptops.
13. Possible one-frame flash: BRANCH ConnectorArm starts with solid stroke (drawn=false, dash undefined) and attaches the WAAPI draw in useEffect after paint [B.ConnectionMap:59,118-130]. PROD sets dash offsets synchronously before forcing reflow [P.map.js:100-119]. VERIFY.
14. Arabic font: PROD preloads the variable IBM Plex file (ibm-plex-sans-arabic-wght-normal.woff2) [P.about:42]. BRANCH preloads static 400 [B.seo:41] and only has 400/500/600/700 faces [B.app.css:12-44], so Arabic 650/750/800 weights snap to 700.
15. Organization JSON-LD: PROD emits it in <head> via [P.org]. BRANCH emits it inside <main> via MarketingLayout:15 (React does not hoist <script>). Content is the same.

=====================================================
1. SECTIONS TOP TO BOTTOM

1A. ABOUT (PROD [P.about]; BRANCH [B.AboutSections] unless noted)

Columns: section:element | type (family/size/wt/lh) | colour | spacing | radius/border/shadow | background | image/icon | BRANCH React match

| Section (PROD line) | Element | Type | Colour | Spacing | Radius/border/shadow | Background | Image/icon | BRANCH React |
|---|---|---|---|---|---|---|---|---|
| 1 Hero (about:52; about.css:106-204) | section | none | none | pad-top 88px (>1080) / 84px (<=1080) / 76px (<=480); pad-bottom 32px (<=480: 20px); pad-x clamp(20px,5vw,72px) | none | linear 135deg pale-green 0% to color-mix(green 18%, #fff) 100%; overflow hidden | none | NO: pad-top 104px at all widths [B.site.css:65-73]; gradient from site-accent/10 to /20 over cream wrapper (approx) |
| | eyebrow p (about:55; css:131-138) | 13px/600/1.5/ls .08em/uppercase | #1F2A37 | mb 20px | none | none | none | YES (Eyebrow tone=ink, ui:37-39; colour #0F172A) |
| | h1 (about:56; css:141-151) | clamp(2rem,4.2vw,3.25rem)/600/1.12/ls -0.02em; max 18ch; balance; <=480 clamp(1.85rem,7vw,2.35rem), max none | #1F2A37 | none | none | none | YES (AboutSections:24) |
| | lead p (about:57-59; css:153-160) | clamp(.9375rem,1.6vw,1.0625rem)/1.82; max 52ch | mix(#1F2A37 78%, green-dark) | mt 24px | none | none | none | NEAR: text-foreground/80, mt-6, lh 1.82 match |
| | availability p (about:60-63; css:162-183) | 16px/650/1.6; max 690px | mix 84% | mt 22px; gap 12px | dot 10px circle, border 2px rgba(10,31,46,.35), bg #5FD3AE, ring 3px rgba(95,211,174,.28); dot mt .48em | none | none | YES (AboutSections:30-31; ring opacity .30) |
| | CTA row (about:64-67; css:209-218) | 700 .95rem | - | mt 30px; gap 12px; min-w 154px; min-h 50px; px 22px; <=480 one column, full width | btn radius 12px | none | none | NO: rounded-xl = 16px (tokens:625) |
| | Primary "Explore" (css:185-195) | - | text #0A1F2E on bg/border #5FD3AE | - | shadow 0 10px 24px rgba(10,31,46,.28) | - | - | NEAR: colours match; shadow-lg/30 is different geometry (CtaVariant hero-primary, ui:12) |
| | Secondary "Contact" (css:197-207) | - | text blue-dark | - | transparent bg; border 1.5px rgba(26,107,158,.42); no shadow | - | - | NEAR: hero-outline border 1.5px primary/40, text primary |
| | Connection map box (about:70-75; css:222-238) | - | - | width 100%; aspect 1.12; <=1080 width min(100%,620px) centred; <=768 min(100%,560px) | ::before radial inset 18%, rgba(76,175,147,.14) to rgba(26,107,158,.04) 48% to transparent 72% | - | role=img, aria-label | YES (ConnectionMap:234; alpha .15/.05) |
| | Hub (about:100-102; css:369-411) | - | - | size: clamp(92px,23vw,142px) (>1080); clamp(118px,20vw,136px) (<=1080); clamp(98px,25vw,122px) (<=768); clamp(90px,27vw,104px) (<=480); 88px (<=380) | circle; border 1px rgba(green 34%); shadow 0 0 0 12px rgba(255,255,255,.68), 0 18px 42px rgba(26,107,158,.18) | - | logo img Logo-dashboards.webp, size clamp(78px, hub*.76, 112px), alt "TheraLink" (nav.logo_alt), decoding=async, no loading/width/height | NEAR: sizes identical (ConnectionMap MAP_VARS:28-34); logo same; shadow approximated with ring-12 ring-background/70 + shadow-lg shadow-primary/20 (different geometry) |
| | Nodes x6 (about:92-118; css:296-367, 900-916) | 750 weight; clamp(.68rem,1.55vw,.8125rem)/1.15 (<=1080 clamp(.75rem,1.45vw,.8125rem); <=768 clamp(.68rem,1.8vw,.76rem); <=480 clamp(.625rem,2.8vw,.7rem); <=380 .62rem) | person #1F2A37; support #6B7280 | min-h clamp(38px,6vw,46px); pad clamp(6px,1.4vw,9px) x clamp(8px,1.8vw,12px); gap clamp(4px,1vw,7px); person min-w clamp(82px,20vw,112px) | radius clamp(9px,1.6vw,12px); border 1px rgba(31,42,55,.1); shadow 0 12px 26px rgba(31,42,55,.09) | surface #FFF | see icons | NEAR: sizes and positions identical (NODE_CLASS:37-40; positions ConnectionMap:20-25 incl <=480); shadow-elevated-soft (0 18px 40px 10%) differs; support colour #667085 |
| | Node icons (about:93-116; home.css:288-347) | heroicon outline; rendered 20px (17px <=520); stroke 1.75 (about.css:477-479) | blue | - | - | - | patient=user, therapist=user-circle, appointments=calendar-days, records=identification, sessions=clipboard-document-list, reports=document-chart-bar | NO: Lucide CircleUser, Users, CalendarDays, FileText, ClipboardList, ChartColumn at 20px (Icon md) [B.Icon:8]; therapist, records and reports glyphs differ; 17px at <=520 not replicated |
| | Connector arms (about.css:263-273; blade:83-86) | - | stroke gradient #207FBF to #4CAF93; width clamp(1.8px,.45vw,2.75px); opacity .92; dash 7 9 after draw | - | - | - | - | NO: start stop var(--primary) #1A6B9E (ConnectionMap:245-247); opacity-90 |
| | Endpoints (about.css:275-287) | - | fill #4CAF93; stroke surface 2.5 | r 4.5 | drop-shadow 0 0 5px rgba(76,175,147,.55) | - | - | NEAR: r, fill, stroke match (ConnectionMap:131-138); drop-shadow var(--site-accent) at full alpha |
| 2 Capabilities (about:124-158; css:485-592) | section | - | - | pad clamp(2.5rem,5vw,3.5rem) x clamp(20px,5vw,72px); <=768 px 20px | - | #FFF | - | YES (SECTION:11, bg-background) |
| | eyebrow (blue) | 12.5px/800/1.3/ls .17em/uppercase (about.css:44-52, 0.78rem) | blue-dark (mix 84% blue + 16% text) | mb 16px | - | - | - | NEAR: text-label 0.78rem, mb-4 match; colour text-primary (#1A6B9E) not blue-dark |
| | h2 (about.css:61-67, 83-92) | clamp(1.625rem,3.5vw,2.25rem)/600/1.2/ls -0.025em; balance; max 790px | blue #1A6B9E | section heading mb clamp(1.5rem,3vw,2rem); max 800px | - | - | - | YES (SectionHeading ui:46-56) |
| | sticky grid (about.css:489-495) | - | - | 3 col; gap clamp(1.25rem,2.5vw,1.75rem) x clamp(1rem,2vw,1.5rem); justify center; <=1080 2 col; <=768 1 col max 22rem centred | - | - | - | YES (AboutSections:64) |
| | sticky note x6 (about.css:497-570) | h3 1.15rem/650/1.25/ls -0.02em, mb .55rem; p .9375rem/1.55, colour mix(text 72%, muted) | text #1F2A37 | width min(100%,17.5rem); min-h 11.5rem; pad 1.6rem 1.25rem 1.35rem | radius .15rem; border none; shadow 0 1px 1px rgba(15,23,42,.04), 0 10px 22px rgba(15,23,42,.1) | blue 14% / green 16% / blue 10% / green 12% / blue 12% / green 14% over #FFFDF7 or #F7FBFF or #F6FFFB (cream-tinted) | - | NEAR: h3, p, sizes, pad, radius match; shadow-elevated-soft (0 18px 40px 10%) differs; bg alphas on white (no cream base) |
| | rotations (about.css:542-570) | - | - | - | - | - | - | YES: -2.2, 1.8, 2.4, -1.6, 1.2, -2 deg identical (STICKY_NOTES:46-53) |
| | tape (about.css:512-523) | - | - | - | 3.25rem x 0.9rem, top -.45rem, rotate -2deg; bg color-mix(#fff 55%, rgba(15,23,42,.12)); shadow 0 1px 2px .08 | - | - | NEAR: w-13, h-[0.9rem], -top-[0.45rem], -rotate-2 match; bg-background/60; shadow-sm |
| 3 Trust (about:161-195; css:598-606, 417-478) | section | - | - | pad as above | - | section tint = 8% blue on #FFF (about.css:598-600) | - | YES (bg-primary/8) |
| | heading block | eyebrow; h2; lead 1.0625rem/1.7 muted; lead max 640px, mt 20px (css:94-100) | lead #6B7280 | - | - | - | - | YES (SectionHeading lead) |
| | cards x3 (about:171-193; css:417-452) | - | - | grid 3 col gap 20px; <=1080 2 col; <=768 1 col; card pad 28px (<=480 24px) | border 1px rgba(31,42,55,.1); radius 12px; extra shadow 0 1px 2px rgba(15,23,42,.04), 0 8px 24px rgba(15,23,42,.06) (about.css:602-606) | #FFF | - | NO: radius rounded-xl 16px (AboutCard:91); shadow-card differs (tokens:660) |
| | badge (css:455-475) | - | icon #FFF | 2.75rem (44px) circle; mb 20px | - | blue #1A6B9E / green #4CAF93 | - | YES size/bg; icon colour #FAF9F6 (site-on-solid) |
| | icons (about:174,181,188) | heroicon: shield-check, list-bullet, document-check | - | - | - | - | rendered 24px (home.css:288-292; attribute 20 ignored) | NO: Lucide ShieldCheck, List, CircleCheck at 20px; document-check to CircleCheck is a glyph change |
| | h3 (about.css:69-77; 443-445) | clamp(1.0625rem,1.8vw,1.25rem)/600/1.25/ls -0.01em; mb 11px | #1F2A37 | - | - | - | - | YES (H3 const:13, mb-[11px]) |
| | p (css:447-452) | 1rem/1.6 | muted #6B7280 | margin 0 | - | - | - | YES (text-base leading-[1.6] text-muted-foreground; colour #667085) |
| 4 Audience (about:198-234; css:612-645) | section | - | - | as above | - | #FFF | - | YES |
| | cards x3 (about:205-227) | as Trust cards; first-class top border 3px solid #1A6B9E (css:616-618), no extra shadow | - | - | radius 12px | - | icons: user, building-office-2, user-group (24px) | Partial: border-t-[3px] border-t-primary YES (AboutCard topRule); radius NO (16px); icons Lucide CircleUser, Building2, Users at 20px NO |
| | note p (about:229-232; css:620-633) | 1rem/1.6 | text-soft (mix) | mt 30px; max 980px; pad 18px 20px; gap 18px; <=768 column, gap 12px | border 1px rgba(76,175,147,.24); radius 12px; bg pale-green | pale-green | - | NO radius (16px); bg-site-accent/10 near |
| | pill span (css:635-645) | 0.75rem/800/ls .12em/uppercase | green-dark | pad 6px 9px | radius 8px; bg rgba(76,175,147,.13) | - | - | NO: radius rounded-lg 12px; colour text-foreground not green-dark. bg-site-accent/15 near |
| 5 FAQ / JSON-LD (about:236-259) | no visible section in PROD | - | - | - | - | - | - | See section 4. BRANCH renders a visible section (AboutFaq:159-183) that PLAY also renders (PLAY about:243-283) |
| 6 Final CTA (about:262-282; css:655-734) | section | - | - | pad clamp(2.5rem,5vw,3.5rem) | - | #FFF | - | YES |
| | panel (css:657-670) | - | - | grid minmax(0,1fr) auto; gap 32px; pad clamp(34px,6vw,60px) (<=480 32px 24px) | radius 20px (<=480 16px); border 1px rgba(26,107,158,.16); overflow hidden | radial circle at 90% 12% rgba(76,175,147,.16) to transparent 30% over linear 135deg pale-blue to pale-green | - | YES (AboutFinal:192; rounded-[20px], rounded-2xl <=480) |
| | connector (css:697-734) | - | - | abs top 22px right 30px; 110x46px; opacity .3 (<=480 right 14px, opacity .18) | 2px bar 18px inset gradient blue to green; 18px dots, border 4px (blue left, green right), bg #FFF | - | - | YES geometry (AboutFinal:193-196); opacity-20 at <=480 vs .18 |
| | h2 (css:678-680; 61-67) | clamp(1.75rem,3.2vw,2.5rem)/600/1.2/ls -0.025em | blue | - | - | - | - | YES |
| | copy p (css:682-688) | 1.0625rem/1.7 | text-soft | mt 20px; max 690px | - | - | - | YES |
| | actions (css:690-695, 799-801) | - | - | justify end; <=1080 start; mt 0 | - | - | - | YES (CtaRow align=end spaced=false) |

1B. POLICIES (PROD [P.policies]; BRANCH [B.PoliciesSections])

| Section (PROD line) | Element | Type | Colour | Spacing | Radius/border/shadow | Background | Image/icon | BRANCH React |
|---|---|---|---|---|---|---|---|---|
| Glance band (policies:54-104; css:74-78) | h1 sr-only (:51) | visually hidden | - | - | - | - | - | YES (sr-only, PoliciesSections:65) |
| | section | - | - | pad-top 132px (>1080) / 128px (<=1080) / ~32-44px at <=768 (VERIFY, see Top finding 7); pad-bottom 24px | - | #FFF | - | NO top: 104px at all widths [B.site.css]; pb-6 match |
| | eyebrow (css:36-43) | 0.76rem/800/1.35/ls .16em/uppercase | blue-dark | mb 12px | - | - | - | NEAR: text-primary (not blue-dark); size/weight/ls match (EYEBROW:12) |
| | h2 (css:237-245) | clamp(1.2rem,2.2vw,1.45rem); weight UA bold 700 (not set); lh 1.2; ls -0.025em | blue | heading block max 720px; mb 20px | - | - | - | NO weight: BRANCH inherits 400 (GlanceHeading:27 has no font-weight) |
| | last-updated (PROD: none. PLAY policies:59-62; css 255-264) | 0.8125rem/1.4; time tabular-nums | secondary | mt 0.65rem | - | - | - | YES to PLAY (PoliciesSections:70-71); not in PROD |
| | lead p (css:247-257) | 0.875rem/1.5 | secondary (#6B7280) | mt 0.4rem; max 48ch (legal lead 62ch) | - | - | - | NEAR: text-sm leading-normal; muted #667085 |
| | cards grid (css:259-263, 1059-1061, 1114-1116) | - | - | 4 col; gap 0.75rem; <=1080 2 col; <=768 1 col | - | - | - | YES (grid-cols-4 gap-3 max-desktop-sm:2 max-md:1) |
| | card x4 (css:265-307) | h3 .9rem/700/1.3, mb .35rem; p .8125rem/1.5 secondary | text #1F2A37 | pad .9rem .95rem | radius .75rem = 12px; border 1px policy-border (mix text-secondary 18%); shadow 0 4px 14px rgba(31,42,55,.04) | #FFF | badge 2rem | NO radius: rounded-xl 16px (GlanceCard:35); shadow-card differs; border near. Title/body/link styles match |
| | card badge (css:275-292) | - | blue #1A6B9E on pale-blue; green-dark on pale-green | 2rem square; mb .65rem | radius .5rem = 8px; border 1px rgba(26,107,158,.16) / rgba(76,175,147,.22) | pale-blue / pale-green | icon 24px (forced, home.css:288-294) | NO: rounded-lg = 12px; green colour text-foreground; icon Icon sm = 16px |
| | card icons (blade:67,74,81,88) | heroicon outline: circle-stack, lock-closed, building-office-2, envelope | - | - | - | - | stroke 1.75 | Partial: DatabaseIcon (circle-stack ~), LockIcon, Building2Icon, MailIcon (16px) |
| Legal band (policies:106-250; css:85-90, 465-530) | band | - | - | pad-top clamp(2rem,4vw,3rem); pad-bottom clamp(2.5rem,5vw,3.5rem); <=768 shorthand override clamp(2rem,5vw,2.75rem) (VERIFY) | - | #FFF | - | YES desktop (PoliciesLegal:116); <=768 differs |
| | heading group (policies:108-114) | eyebrow + h2 + lead | as glance; legal heading mb 2rem, lead max 62ch | - | - | - | - | YES (GlanceHeading legal, mb-8 max-w-205) |
| | #security-and-privacy section (policies:120) | flush: pad 0; <=768 pad-top 1.25rem; <=480 pad 1.35rem 1.1rem 1.5rem (overrides flush, css:1222-1224) | - | - | - | - | - | NO at <=480: side padding 1.1rem missing (PoliciesSections:122 has only max-md:pt-5) |
| | SubHeading h3 x3 (policies:118,178,240; css:572-600) | clamp(1.2rem,1.8vw,1.42rem); lh 1.35; ls -0.012em; weight UA bold 700 | #1F2A37 | mt clamp(1.9rem,4vw,2.8rem); mb 1rem; gap .85rem; <=768 column, mt 2rem | after line 1px gradient blue .24 to green .14 to transparent | - | - | NO weight (400) (SubHeading:93); other values match |
| | protection list (policies:120-175; css:595-601) | - | - | grid gap .75rem; mb 26px; aria-label | - | - | - | YES (PoliciesSections:124) |
| | protection item x6 (css:603-614) | h4 1rem/1.35/ mb .35rem (UA bold 700 not set); p .94rem/1.65, max 78ch | h4 #1F2A37; p mix(secondary 72%, text) | grid 2.6rem + 1fr; gap 1.05rem; pad 1rem 1.1rem; <=480 pad .95rem gap .85rem cols 2.35rem | radius 12px; border 1px policy-border; shadow 0 8px 24px rgba(31,42,55,.045) | #FFF | icon 2.6rem square, radius .65rem, 24px glyph | NO radius (16px); shadow-card differs; h4 weight 400 (NO); p matches; icon 20px (md) vs PROD 24px |
| | protection icon (css:616-631) | - | blue on pale-blue; green-dark on pale-green | - | border rgba(26,107,158,.16) / rgba(76,175,147,.22) | - | heroicons squares-2x2, lock-closed, clipboard-document-check, folder, user-circle, arrow-down-tray; stroke 1.75 | Partial: Layers (squares-2x2 glyph change), Lock, ClipboardList (glyph change), Folder, CircleUser, Download; green tone text-foreground instead of green-dark |
| | scenario accordion (policies:220-237; css:648-711) | - | - | container border-top 1px; mb 26px | - | - | - | YES (PoliciesSections:145) |
| | summary (css:658-679) | 1rem/750/1.4 | #1F2A37 | min-h 3.75rem; pad 1rem 3rem 1rem .25rem | - | - | - | YES (summary:148: min-h-15, py-4, ps-1, pe-12, text-base, font-[750]; focus ring match) |
| | marker (css:681-703) | - | blue-dark on pale-blue; open bg pale-green | 1.75rem circle at right .25rem, centred | border 1px rgba(26,107,158,.18), radius 999px | pale-blue; open pale-green | "+" / "-" text 1.1rem/650 | NEAR: size-7 end-1; border /20; bg primary/10; open bg site-accent/10; text colour primary |
| | answer p (css:705-711) | .94rem/1.68 | mix(secondary 74%, text) | margin -0.15rem 0 1rem .25rem; max 74ch | - | - | - | YES (PoliciesSections:155) |
| | won't-do list (policies:242-247; css:713-745) | li .96rem/1.62 | mix(secondary 78%, text) | ul mb 1.6rem; max 82ch; gap .65rem; li padding-left 1.85rem | - | - | "✓" check 1rem/850 green-dark, top .08rem | YES list; check colour text-site-accent (#4CAF93) not green-dark; font-black (900) not 850 |
| Contact band (policies:252-266; css:911-965) | band | - | - | pad-top clamp(.5rem,1.5vw,1rem); pad-bottom clamp(2.5rem,5vw,3.5rem); <=768 shorthand override (VERIFY) | - | #FFF | - | YES desktop; <=768 differs |
| | card (css:911-923) | h2 clamp(1.65rem,2.6vw,2.3rem); weight UA bold 700 (not set); lh 1.18; ls -0.025em; mb 8px | h2 #1F2A37; p secondary; eyebrow blue | flex space-between; gap 32px; width min(100%,1080px); pad clamp(26px,4vw,38px); <=768 column gap 22px | radius 12px; border 1px color-mix(blue 18%); shadow 0 8px 22px rgba(26,107,158,.08) | bg color-mix(blue 10%, surface) | - | NO radius (16px); shadow-card differs; h2 weight 400 NO; rest YES (PoliciesContact:182) |
| | actions (css:948-952; 1184-1190; 1245-1251) | btn .95rem/700 | - | gap 10px; flex 0 0 auto; <=768 width 100% and each btn flex 1 1 0; <=480 column, width 100% | - | - | - | Partial: <=768 buttons not flex 1 (content width between 481 and 768 px); <=480 match |
| | primary btn (css:954-965) | - | #FFF text; hover bg #0B4F8A | - | shadow 0 6px 16px rgba(26,107,158,.22) | bg #1A6B9E | - | NEAR: shadow-lg; hover bg-primary/90 |

2. BREAKPOINTS
PROD uses max-width inclusive (1080, 768, 480, 380). BRANCH uses Tailwind max-* exclusive (<1080, <768, <480, <380). At exactly those widths PROD applies the smaller-screen rules and BRANCH does not.

| Range | PROD About | BRANCH About | PROD Policies | BRANCH Policies |
|---|---|---|---|---|
| >1080 | hero 2 col (1.08fr / .92fr, min 440px); nav 56px; hero pad-top 88px; cards 3 col | same grid; hero pad-top 104px | glance 4 col; band pad-top 132px | glance pad-top 104px |
| <=1080 (BRANCH <1080) | hero 1 col; copy max 760; map min(100%,620px) centred; hub 118-136; nav 52px (home.css:2563-2568) so hero pad-top 84px; cards 2 col; sticky 2 col; final panel 1 col; CTA justify start | matches; pad-top 104px | glance 2 col; sidebar hidden (dead CSS); glance pad-top 128px | glance 2 col; pad-top 104px |
| <=768 (BRANCH <768) | section px 20px; cards 1 col; sticky 1 col max 22rem, transform none; audience note column gap 12px; map min(100%,560px); node max-w clamp(76px,20vw,108px) | matches (max-md variants) | container width min(100%-28px); glance 1 col; band shorthand override clamp(2rem,5vw,2.75rem) (VERIFY); legal flush pad-top 1.25rem; subheads column; contact column; contact buttons flex 1 | container -28px; glance 1 col; band desktop values; legal pt-5; subheads column; contact buttons NOT flex 1 |
| <=480 (BRANCH <480) | CTA stack, full width; hero h1 clamp(1.85rem,7vw,2.35rem) max none; hero pad-top 76px pad-bottom 20px; node sizes (icons 14px, effective 17px via home.css:341-347); card pad 24px; final pad 32/24, radius 16; connector right 14px opacity .18 | CTA stack match; hero pad-top 104px (WRONG); icons 20px (WRONG); connector opacity .2 (approx) | container -24px; legal section pad 1.35/1.1/1.5rem (side inset 1.1rem); protection item pad .95rem, icon 2.35rem; contact buttons stack | container -24px match; legal side inset missing; protection match; contact stack match |
| <=380 (BRANCH <380) | hub 88px; node font .62rem; pad-x 5px; node max 78px; person min 74px | match | n/a | n/a |
| Hover | (hover:hover) and (pointer:fine) for lifts (about.css:435,572; policies.css:967) | Tailwind hover: (hover:hover) only | same as About | same |
| Reduced motion | .tl-about-page * durations 0.01ms (about.css:950-958); map JS skips animation | motion-reduce:transition-none on cards, sticky, CTAs, glance cards; map JS skips animation | transition none; hover transform none (policies.css:1254-1263) | glance card motion-reduce translate 0 match |
| Print | none for About | none | print rules hide nav, glance, contact; legal break-inside avoid (policies.css:1266-1307) | none |

3. ANIMATIONS AND INTERACTIONS

| Item | PROD | BRANCH | Match |
|---|---|---|---|
| Map entrance | CSS keyframe tl-about-map-enter: translateY(14px) to 0, opacity 0 to 1, 700ms cubic-bezier(.2,.75,.25,1), fill both, runs on page load (about.css:237,740-750) | map.animate() same keyframes, duration, easing, fill, on mount (ConnectionMap:161-167) | YES |
| Arm draw | Trigger: IntersectionObserver threshold .25 on map, then 2 rAF; stroke-dash draw 720ms ease-out; stagger 90ms per arm (map.js:8-9,211-225) | Same constants (ConnectionMap:6-7,193-210); WAAPI strokeDashoffset 720ms ease-out, delay index*90, fill backwards (ConnectionMap:85-91) | YES (except flash risk, Top finding 13) |
| Endpoint fade | opacity 0 to .9 over 250ms ease-out, starts at index*90 + 518.4ms (map.js:179-186; css:275-287) | same timing (ConnectionMap:92,137 duration-[250ms]) | YES |
| Endpoint pulse | CSS endpoint-pulse 2.8s ease-in-out infinite, delay .4s; starts when map gets .is-traced (about.css:289-294, 752-763); keyframes .72/.86 to 1/1.18 | WAAPI same keyframes/duration/delay; starts per endpoint when it becomes visible (ConnectionMap:100-116) | NEAR (start moment differs) |
| Resize | 160ms debounce, re-layout without animation (map.js:230-236) | 160ms debounce, measure(false) (ConnectionMap:212-217) | YES |
| Card hover | lift -4px, border rgba(26,107,158,.24), shadow 0 20px 42px .09; 180ms ease; pointer-fine only (about.css:426-441) | hover:-translate-y-1, border /25, shadow-elevated-soft; duration-200 default easing; hover: variant only | NEAR |
| Sticky hover | rotate kept, translateY(-4px) scale(1.02), shadow 0 2px 4px .06 + 0 16px 32px .12; 180ms ease; pointer-fine only (about.css:572-585) | hover:-translate-y-1 hover:scale-[1.02] hover:shadow-elevated (0 28px 80px 14%); 200ms; no pointer gate | NO (shadow) |
| Sticky mobile | transform none <=768 (about.css:820-832) | max-md:rotate-0 (hover still lifts) | NEAR |
| CTA hover | translateY(-1px), .18s; bg blue-dark on primary (home.css:390-431) | hover:-translate-y-px, 200ms; primary hover bg-primary/90 | NEAR |
| Policy glance card hover | lift -2px, border rgba(26,107,158,.36), shadow 0 12px 28px .08; 160/180ms; pointer-fine (policies.css:967-973) | hover:-translate-y-0.5, border /35, shadow-overlay; 200ms | NEAR |
| FAQ / accordion | Native details, no JS, no height animation; "+" to "-" text swap (policies); summary focus ring 3px rgba(26,107,158,.24) offset 3px (policies.css:676-703) | Native details (PoliciesSections:147); same +/- swap; focus-visible ring matches. About FAQ marker bars rotate 200ms (PLAY/home.css:1974) | YES |
| Scroll reveal | none | none (useReveal not used on these pages) | YES |
| Global focus ring | :focus-visible 3px rgba(76,175,147,.48) offset 4px (home.css:355-358) | not found in BRANCH site styles (VERIFY) | NO (probable) |
| Scroll | html scroll-padding-top = nav-scroll-clearance; smooth scroll (home.css:143-176) | not found (VERIFY) | NO (probable) |
| Anchor target | #security-and-privacy: scroll-margin 84px (policies.css:467), :target inset highlight (policies.css:483-485) | scroll-mt-24 = 96px (PoliciesSections:122); no :target style | NO |

4. POLICIES FAQ BLOCK AND JSON-LD

Questions (identical text and keys in PROD, PLAY and BRANCH, EN and AR):
| Key | Question (EN) | Answer key |
| faq_1 | Lost or stolen device | faq_1_answer |
| faq_2 | Forgotten password | faq_2_answer |
| faq_3 | A lapsed subscription | faq_3_answer |
| faq_4 | Leaving TheraLink | faq_4_answer |
Keys: [P.lang.policies.en]:45-52, [B.lang.en]:262-269, PoliciesSections:110-113.

FAQPage JSON-LD:
- PROD: [P.policies]:180-219 — one script, placed inside the legal section before the accordion. FAQPage, mainEntity Question{name, acceptedAnswer Answer{text}}, 4 items. faq_1 answer goes through strip_tags.
- BRANCH: PoliciesSections:139-144 via JsonLd; same structure, 4 items; all answers pass through replace(/<[^>]+>/g,''). No answer contains tags, so output text is identical.
- Same questions and answers: YES.

About JSON-LD:
- PROD [P.about]:236-259 — FAQPage, 2 Q/A (faq_1 "Who is TheraLink built for?", faq_2 "What therapy disciplines does TheraLink support today?"). No visible FAQ markup on the page.
- PLAY [S.about]:243-283 — visible FAQ + JSON-LD built from the same 4 items.
- BRANCH AboutFaq:159-183 — visible FAQ + JSON-LD with the same 4 items (PLAY copy). Matches PLAY, differs from PROD.

Other JSON-LD on both pages: Organization (name TheraLink, url app.url, logo Logo-dashboards.webp, sameAs social links if configured). PROD [P.org] in head; BRANCH MarketingLayout:15 in body. Content matches.

5. COPY

Method: every key read in PROD, PLAY and BRANCH (EN and AR). Non-listed keys are identical in all three.

ABOUT, differing keys:
| Key | PROD | PLAY | BRANCH | BRANCH follows |
| faq_kicker | absent | "About TheraLink" / AR "عن TheraLink" | same as PLAY | PLAY |
| faq_heading | absent | "Straight answers about what TheraLink is." / AR "إجابات مباشرة عن ماهية TheraLink." | same | PLAY |
| faq_1_question | "Who is TheraLink built for?" / AR "لمن صُمّم TheraLink؟" | "What is TheraLink?" / AR "ما هو TheraLink؟" | same | PLAY |
| faq_1_answer | "TheraLink is built for physiotherapy clinics and therapists in Lebanon who want patient records, appointments, sessions, and progress in one organized workspace." | "TheraLink is physiotherapy practice management software for clinics in Lebanon. It brings appointments, patient records, sessions, reports, and progress into one clear workspace." | same | PLAY |
| faq_2_question | "What therapy disciplines does TheraLink support today?" | "Who is TheraLink built for?" / AR "لمن صُمّم TheraLink؟" | same | PLAY |
| faq_2_answer | "TheraLink is launching first with physiotherapy. Additional therapy disciplines are planned as dedicated modules when they become available." | PLAY faq_2 = PROD faq_1 answer plus "Patients access approved reports through the portal." (AR "ويصل المرضى إلى التقارير المعتمدة عبر البوابة.") | same | PLAY |
| faq_3_question / answer | absent | "What therapy disciplines does TheraLink support today?" + PROD faq_2 answer | same | PLAY |
| faq_4_question / answer | absent | "Who is TheraLink not for?" / AR "لمن لا يناسب TheraLink؟" + answer "TheraLink is not a hospital EMR, not a generic multi-specialty clinic suite, and not a healthcare provider. Physiotherapists remain responsible for clinical judgment." | same | PLAY |

POLICIES, differing keys:
| last_updated_label | absent | "Last updated" / AR "آخر تحديث" | same | PLAY |
| last_updated_date | absent | "2026-09-19" | same | PLAY |

Hard-coded strings in PROD Blade with Arabic counterparts: none. Blade has no literal user-visible English; every text uses __(). Literals that are not translated: ar_SA / en_US (about:16, policies:15); theme-color #0A1F2E; gradient stops #207FBF and #4CAF93 (about:84-85); og image dims 1672x941; icon width/height attributes 20 (overridden to 24px by CSS).

Translation leftovers and hard-codes that affect both PROD and BRANCH:
- scenarios_aria_label is English in AR: [P.lang.policies.ar]:42 and [B.lang.ar]:261. Used as aria-label on the accordion container (policies:220; PoliciesSections:145). Screen-reader only.
- glance_4_copy AR hard-codes the literal address info@theralink.cloud ([P.lang.policies.ar]:22, [B.lang.ar]:241). The EN path uses config contact.to_email. The AR path ignores config in PROD and BRANCH.
- glance_4_contact_form_link ("contact form") is EN-only, not shown in AR (no bug in practice).
- BRANCH hard-codes ':' after the last-updated label (PoliciesSections:70), '+' and '-' markers (151-152), and '✓' (164).

6. WHERE BRANCH FOLLOWS PLAY (NOT PROD)

Explicitly:
a) About visible FAQ section, id="faq", eyebrow + heading, 4 disclosures: BRANCH AboutFaq:159-183 = PLAY about.blade:243-283. PROD has none (only JSON-LD, PROD about:236-259).
b) About FAQ copy keys faq_kicker, faq_heading, faq_1..faq_4 (wording and answer text) = PLAY lang (see section 5). PROD keys differ.
c) About FAQ spacing: margin-top 1.5rem for .tl-faq inside the About section (PLAY about.css:647-649) = BRANCH Faq mt-6.
d) Policies "Last updated" line: BRANCH PoliciesSections:68-72 = PLAY policies.blade:59-62; styles match PLAY policies.css:255-264 (mt .65rem, 13px, lh 1.4, muted, tabular-nums). Keys last_updated_label/date = PLAY.
e) Everything else in About and Policies (hero, sticky notes, trust, audience, final CTA, policies glance, legal, scenarios, contact) is the same in PROD and PLAY; BRANCH matches that shared design.

BRANCH follows PROD (not PLAY) for: the About hero connection map, the policies glance layout, the Organization JSON-LD placement logic, and the policies FAQ JSON-LD (identical in PROD and PLAY).

Files I did NOT audit: shared nav and footer (PROD [P.nav] and public-footer partial vs BRANCH SiteNav/SiteFooter), head verification and charset markup, and the global theme.
