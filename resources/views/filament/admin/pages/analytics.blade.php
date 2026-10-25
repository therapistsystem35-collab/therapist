<x-filament::page>
    @push('styles')
        <style nonce="{{ $cspNonce }}">
            .admin-analytics { --aa-bg:#fff;--aa-soft:#f8fafc;--aa-text:#0f172a;--aa-muted:#64748b;--aa-border:#e2e8f0;--aa-grid:#e8edf3;--aa-teal:#2a9d8f;--aa-teal-soft:#8fd3c8;--aa-teal-deep:#1b6f66;--aa-slate:#64748b;--aa-slate-soft:#cbd5e1;--aa-amber:#d99a22;--aa-amber-soft:#f1cf8a;--aa-red:#c0392b;--aa-up:#15803d;--aa-up-bg:#dcfce7;--aa-down-bg:#fee2e2;--aa-flat-bg:#f1f5f9;--aa-new-bg:#e0f2f1;container-type:inline-size;display:grid;gap:1.25rem;color:var(--aa-text) }
            .dark .admin-analytics, :root[data-theme="dark"] .admin-analytics { --aa-bg:#0f172a;--aa-soft:#111c2f;--aa-text:#f8fafc;--aa-muted:#94a3b8;--aa-border:#293548;--aa-grid:#243044;--aa-teal:#3cc4b3;--aa-teal-soft:#2a7f75;--aa-teal-deep:#7ee0d3;--aa-slate:#94a3b8;--aa-slate-soft:#475569;--aa-amber:#f0b43a;--aa-amber-soft:#8a6a22;--aa-red:#f87171;--aa-up:#86efac;--aa-up-bg:#14532d66;--aa-down-bg:#7f1d1d66;--aa-flat-bg:#334155;--aa-new-bg:#134e4a66 }
            .admin-analytics__header h1 { margin:0;font-size:1.65rem;font-weight:750;letter-spacing:-.025em }
            .admin-analytics__header p { margin:.25rem 0 0;color:var(--aa-muted);font-size:.875rem }
            .admin-analytics__panel { min-width:0;border:1px solid var(--aa-border);border-radius:1rem;background:var(--aa-bg);box-shadow:0 1px 2px rgb(15 23 42/.04) }
            .admin-analytics__filters { display:grid;gap:.5rem;padding:.85rem 1rem }
            .admin-analytics__filter-title,.admin-analytics__field label { color:var(--aa-muted);font-size:.7rem;font-weight:700;letter-spacing:.055em;text-transform:uppercase }
            .admin-analytics__bar { display:grid;grid-template-columns:minmax(0,1fr);gap:.6rem;align-items:end }
            .admin-analytics__presets { display:none;flex-wrap:wrap;gap:.4rem;align-items:center }
            .admin-analytics__preset-select { display:block }
            .admin-analytics__preset { height:2.5rem;border:1px solid var(--aa-border);border-radius:999px;background:var(--aa-bg);padding:0 .85rem;color:var(--aa-muted);font-size:.78rem;font-weight:650;cursor:pointer }
            .admin-analytics__preset.is-active { border-color:var(--aa-teal);background:color-mix(in srgb,var(--aa-teal) 14%,transparent);color:var(--aa-teal) }
            .admin-analytics__controls { display:contents }
            .admin-analytics__field { display:grid;gap:.35rem }
            .admin-analytics__field input,.admin-analytics__field select,.admin-analytics__switch-select { height:2.5rem;width:100%;border:1px solid var(--aa-border);border-radius:.55rem;background:var(--aa-bg);color:var(--aa-text);padding:0 .65rem;font-size:.82rem }
            .admin-analytics__typeahead { position:relative }
            .admin-analytics__typeahead-clear { position:absolute;right:.45rem;top:50%;transform:translateY(-50%);border:0;background:transparent;color:var(--aa-muted);font-size:.72rem;font-weight:650;cursor:pointer;padding:.2rem .35rem }
            .admin-analytics__typeahead-list { position:absolute;z-index:20;left:0;right:0;top:calc(100% + .25rem);margin:0;padding:.35rem;list-style:none;border:1px solid var(--aa-border);border-radius:.55rem;background:var(--aa-bg);box-shadow:0 8px 24px rgb(15 23 42/.12);max-height:14rem;overflow:auto }
            .admin-analytics__typeahead-list button { display:block;width:100%;text-align:left;border:0;background:transparent;border-radius:.4rem;padding:.45rem .55rem;color:var(--aa-text);font-size:.82rem;cursor:pointer }
            .admin-analytics__typeahead-list button:hover,.admin-analytics__typeahead-list button:focus-visible { background:color-mix(in srgb,var(--aa-teal) 12%,transparent);outline:none }
            .admin-analytics__compare { display:flex;align-items:center;gap:.5rem;min-height:2.5rem;font-size:.82rem;white-space:nowrap }
            .admin-analytics__compare input { width:1.1rem;height:1.1rem }
            .admin-analytics__actions { display:flex;flex-wrap:wrap;align-items:end;gap:.55rem }
            .admin-analytics__actions form { display:contents }
            .admin-analytics__button { display:inline-flex;align-items:center;justify-content:center;gap:.4rem;height:2.5rem;border:1px solid var(--aa-teal);border-radius:.55rem;background:var(--aa-teal);color:#fff;padding:0 .9rem;font-size:.8rem;font-weight:700;line-height:1;white-space:nowrap;cursor:pointer }
            .admin-analytics__button svg { width:1rem;height:1rem;flex:none }
            .admin-analytics__button--secondary { background:var(--aa-bg);color:var(--aa-teal) }
            .admin-analytics__error { margin:.25rem 0 0;color:var(--aa-red);font-size:.76rem }
            .admin-analytics__summary { display:flex;flex-wrap:wrap;gap:.25rem .75rem;color:var(--aa-muted);font-size:.72rem }
            .admin-analytics__kpis { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem }
            .admin-analytics__kpi { display:flex;flex-direction:column;gap:.2rem;padding:.9rem 1rem;min-width:0 }
            .admin-analytics__kpi-skeleton { min-height:7.5rem }
            .admin-analytics__label { color:var(--aa-muted);font-size:.74rem;font-weight:650 }
            .admin-analytics__value { display:block;font-size:1.65rem;font-weight:750;letter-spacing:-.025em;font-variant-numeric:tabular-nums }
            .admin-analytics__kpi-meta { display:flex;flex-wrap:nowrap;align-items:center;gap:.35rem;height:1.4rem;overflow:hidden;white-space:nowrap }
            .admin-analytics__change { display:inline-flex;align-items:center;gap:.2rem;border-radius:999px;background:var(--aa-flat-bg);padding:.15rem .45rem;color:var(--aa-muted);font-size:.68rem;font-weight:700 }
            .admin-analytics__change.is-up { background:var(--aa-up-bg);color:var(--aa-up) }
            .admin-analytics__change.is-down { background:var(--aa-down-bg);color:var(--aa-red) }
            .admin-analytics__change.is-new { background:var(--aa-new-bg);color:var(--aa-teal) }
            .admin-analytics__note { margin:.35rem 0 0;color:var(--aa-muted);font-size:.72rem }
            .admin-analytics__secondary { font-size:.7rem;font-weight:700;color:var(--aa-muted) }
            .admin-analytics__secondary.is-negative,.admin-analytics__stats .is-negative { color:var(--aa-red) }
            .admin-analytics__spark { position:relative;height:36px;margin-top:auto;flex:none }
            .admin-analytics__spark.is-placeholder::before { content:"";position:absolute;left:0;right:0;top:50%;border-top:2px dashed var(--aa-border) }
            .admin-analytics__change.is-flat,.admin-analytics__change.is-trend { background:var(--aa-flat-bg);color:var(--aa-muted) }
            .admin-analytics__stack-cards { display:grid;gap:.85rem;align-content:start;min-width:0 }
            .admin-analytics__row { display:grid;grid-template-columns:minmax(0,1fr);gap:.85rem }
            .admin-analytics__chart-card { display:flex;flex-direction:column;gap:.75rem;padding:1rem 1.05rem;height:100% }
            .admin-analytics__chart-head { display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.6rem }
            .admin-analytics__chart-title { margin:0;font-size:.95rem;font-weight:700 }
            .admin-analytics__chart-desc { margin:.2rem 0 0;color:var(--aa-muted);font-size:.74rem;max-width:42rem }
            .admin-analytics__chart-body { position:relative;height:280px;min-width:0 }
            .admin-analytics__chart-body.is-auto { height:220px }
            .admin-analytics__blank-body { display:flex;flex:1;align-items:center;justify-content:center;min-height:var(--aa-empty-min,10rem) }
            .admin-analytics__chart-body.is-tall { height:320px }
            .admin-analytics__chart-body.is-short { height:150px }
            .admin-analytics__chart-body.is-donut { height:200px }
            .admin-analytics__chart-body canvas { max-width:100% }
            .admin-analytics__skeleton { position:relative;overflow:hidden;background:var(--aa-soft) }
            .admin-analytics__skeleton::after { content:"";position:absolute;inset:0;transform:translateX(-100%);background:linear-gradient(90deg,transparent,rgb(148 163 184/.16),transparent);animation:admin-analytics-shimmer 1.25s infinite }
            @keyframes admin-analytics-shimmer { to { transform:translateX(100%) } }
            @media (prefers-reduced-motion:reduce) { .admin-analytics__skeleton::after { animation:none } }
            .admin-analytics__stack { display:grid;gap:.75rem }
            .admin-analytics__donut-wrap { display:grid;grid-template-columns:minmax(0,1fr);gap:.75rem;align-items:center }
            .admin-analytics__legend { list-style:none;margin:0;padding:0;display:grid;gap:.25rem }
            .admin-analytics__legend-item { display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.6rem;width:100%;border:0;background:transparent;color:var(--aa-text);padding:.4rem .35rem;min-height:2rem;border-radius:.4rem;font-size:.78rem;text-align:left }
            button.admin-analytics__legend-item { cursor:pointer }
            button.admin-analytics__legend-item:hover,button.admin-analytics__legend-item.is-selected { background:var(--aa-soft) }
            .admin-analytics__legend-label { display:flex;align-items:flex-start;gap:.5rem;min-width:0;overflow-wrap:anywhere }
            .admin-analytics__legend-value { color:var(--aa-muted);font-variant-numeric:tabular-nums;white-space:nowrap;text-align:right }
            .admin-analytics__swatch { flex:none;width:.7rem;height:.7rem;margin-top:.2rem;border-radius:.2rem;background:var(--aa-slate) }
            .admin-analytics__swatch.is-teal { background:var(--aa-teal) } .admin-analytics__swatch.is-teal-soft { background:var(--aa-teal-soft) } .admin-analytics__swatch.is-slate { background:var(--aa-slate) } .admin-analytics__swatch.is-slate-soft { background:var(--aa-slate-soft) } .admin-analytics__swatch.is-amber { background:var(--aa-amber) } .admin-analytics__swatch.is-amber-soft { background:var(--aa-amber-soft) }
            .admin-analytics__switch { display:flex;align-items:center }
            .admin-analytics__switch-buttons { display:none;flex-wrap:wrap;gap:.3rem }
            .admin-analytics__switch-button { min-height:2rem;border:1px solid var(--aa-border);border-radius:999px;background:var(--aa-bg);padding:0 .7rem;color:var(--aa-muted);font-size:.72rem;font-weight:650;cursor:pointer }
            .admin-analytics__switch-button.is-active { border-color:var(--aa-teal);color:var(--aa-teal);background:color-mix(in srgb,var(--aa-teal) 12%,transparent) }
            .admin-analytics__stats { display:flex;gap:1.5rem;margin:0 }
            .admin-analytics__stats dt { color:var(--aa-muted);font-size:.7rem }
            .admin-analytics__stats dd { margin:0;font-size:1.05rem;font-weight:700;font-variant-numeric:tabular-nums }
            .admin-analytics__heat-scroll { overflow-x:auto;max-width:100% }
            .admin-analytics__heat { display:grid;gap:3px;min-width:calc(2.4rem + var(--aa-cols,17) * 1.2rem) }
            .admin-analytics__heat-row { display:grid;grid-template-columns:2.4rem repeat(var(--aa-cols,17),minmax(0,1fr));gap:3px;align-items:center }
            .admin-analytics__heat-day,.admin-analytics__heat-hour { color:var(--aa-muted);font-size:.64rem;text-align:center }
            .admin-analytics__heat-cell { display:block;aspect-ratio:1/1;min-height:1rem;border-radius:3px;background:var(--aa-soft) }
            .admin-analytics__heat-cell.is-l1 { background:color-mix(in srgb,var(--aa-teal) 20%,var(--aa-bg)) } .admin-analytics__heat-cell.is-l2 { background:color-mix(in srgb,var(--aa-teal) 40%,var(--aa-bg)) } .admin-analytics__heat-cell.is-l3 { background:color-mix(in srgb,var(--aa-teal) 60%,var(--aa-bg)) } .admin-analytics__heat-cell.is-l4 { background:color-mix(in srgb,var(--aa-teal) 80%,var(--aa-bg)) } .admin-analytics__heat-cell.is-l5 { background:var(--aa-teal) }
            .admin-analytics__sr-only { position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap }
            .admin-analytics__table-wrap { overflow-x:auto }
            .admin-analytics__table { width:100%;border-collapse:collapse;font-size:.8rem }
            .admin-analytics__table th { padding:.45rem .6rem;color:var(--aa-muted);font-size:.68rem;font-weight:700;letter-spacing:.05em;text-align:left;text-transform:uppercase;border-bottom:1px solid var(--aa-border);white-space:nowrap }
            .admin-analytics__table td { padding:.55rem .6rem;border-bottom:1px solid var(--aa-border);white-space:nowrap }
            .admin-analytics__table tr[hidden] { display:none }
            .admin-analytics__link { color:var(--aa-teal);font-weight:650;text-decoration:none }
            .admin-analytics__badge { display:inline-block;border-radius:999px;padding:.15rem .5rem;font-size:.68rem;font-weight:700;background:var(--aa-flat-bg);color:var(--aa-muted) }
            .admin-analytics__badge.is-expiring_inactive,.admin-analytics__badge.is-in_grace,.admin-analytics__badge.is-paying_inactive { background:color-mix(in srgb,var(--aa-amber) 22%,transparent);color:var(--aa-amber) }
            .admin-analytics__badge.is-reminders_failing { background:var(--aa-down-bg);color:var(--aa-red) }
            .admin-analytics__more { margin-left:.35rem;color:var(--aa-muted);font-size:.7rem }
            .admin-analytics__table-foot { display:flex;flex-wrap:wrap;align-items:center;gap:.6rem;color:var(--aa-muted);font-size:.76rem }
            .admin-analytics__usage-summary { margin:-.4rem 0 0 }
            .admin-analytics__badge.is-account_not_claimed,.admin-analytics__badge.is-no_patient,.admin-analytics__badge.is-no_appointment { background:var(--aa-flat-bg);color:var(--aa-text) }
            /* Sections, navigation and revenue */
            .admin-analytics__nav { position:sticky;top:var(--aa-sticky-top,4rem);z-index:20;display:flex;gap:.25rem;overflow-x:auto;scrollbar-width:none;margin:0 -.25rem;padding:.4rem .25rem;background:color-mix(in srgb,var(--aa-page,#f8fafc) 88%,transparent);backdrop-filter:blur(8px);border-bottom:1px solid var(--aa-border) }
            .admin-analytics__nav::-webkit-scrollbar { display:none }
            .admin-analytics__nav a { flex:none;display:inline-flex;align-items:center;min-height:2.25rem;padding:0 .8rem;border-radius:999px;color:var(--aa-muted);font-size:.78rem;font-weight:650;text-decoration:none;white-space:nowrap }
            .admin-analytics__nav a:hover { color:var(--aa-text);background:var(--aa-soft) }
            .admin-analytics__nav a.is-current { color:var(--aa-teal);background:color-mix(in srgb,var(--aa-teal) 12%,transparent) }
            .admin-analytics__section { display:grid;gap:.85rem;scroll-margin-top:7.5rem }
            .admin-analytics__section + .admin-analytics__section { margin-top:.75rem }
            .admin-analytics__section-head { display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:.5rem 1rem }
            .admin-analytics__section-head h2 { margin:0;font-size:1.15rem;font-weight:750;letter-spacing:-.015em }
            .admin-analytics__section-head p { margin:.2rem 0 0;color:var(--aa-muted);font-size:.8rem;max-width:48rem }
            .admin-analytics__pill { display:inline-flex;align-items:center;border:1px solid var(--aa-border);border-radius:999px;padding:.25rem .65rem;color:var(--aa-muted);font-size:.72rem;font-weight:600 }
            .admin-analytics__revenue-grid { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem }
            .admin-analytics__revenue-empty { padding:1.5rem 1rem }
            .admin-analytics__kpi.is-hero { padding:1rem 1.1rem;gap:.3rem }
            .admin-analytics__kpi.is-hero .admin-analytics__value { font-size:2rem }
            .admin-analytics__kpi.is-hero .admin-analytics__spark { height:44px }
            .admin-analytics__kpis.is-compact { gap:.6rem }
            .admin-analytics__kpis.is-compact .admin-analytics__kpi { padding:.7rem .9rem }
            .admin-analytics__kpis.is-compact .admin-analytics__value { font-size:1.3rem }
            .admin-analytics__kpis.is-compact .admin-analytics__kpi-skeleton { min-height:5.25rem }
            .admin-analytics__vs { color:var(--aa-muted);font-size:.7rem;font-weight:550;overflow:hidden;text-overflow:ellipsis }
            .admin-analytics__change.is-good { background:var(--aa-up-bg);color:var(--aa-up) }
            .admin-analytics__change.is-bad { background:var(--aa-down-bg);color:var(--aa-red) }
            .admin-analytics__label { display:inline-flex;align-items:center;gap:.35rem }
            .admin-analytics__hint { position:relative;display:inline-grid;place-items:center;width:.95rem;height:.95rem;border:1px solid var(--aa-slate-soft);border-radius:999px;color:var(--aa-muted);font-size:.6rem;font-weight:750;font-style:normal;cursor:help }
            .admin-analytics__hint::after { content:attr(data-tip);position:absolute;left:50%;bottom:calc(100% + .45rem);z-index:30;width:max-content;max-width:16rem;transform:translateX(-50%);border-radius:.5rem;background:var(--aa-text);color:var(--aa-bg);padding:.45rem .6rem;font-size:.72rem;font-weight:500;line-height:1.35;text-align:left;white-space:normal;opacity:0;pointer-events:none;transition:opacity .12s }
            .admin-analytics__hint:hover::after,.admin-analytics__hint:focus::after { opacity:1 }
            .admin-analytics__bridge { display:grid;margin:0 }
            .admin-analytics__bridge > div { display:flex;align-items:baseline;justify-content:space-between;gap:1rem;padding:.5rem 0;border-bottom:1px dashed var(--aa-border);font-size:.82rem }
            .admin-analytics__bridge dt small { margin-left:.35rem;color:var(--aa-muted);font-size:.7rem }
            .admin-analytics__bridge dd { margin:0;font-weight:700;font-variant-numeric:tabular-nums }
            .admin-analytics__bridge .is-gain dd { color:var(--aa-up) }
            .admin-analytics__bridge .is-loss dd { color:var(--aa-red) }
            .admin-analytics__bridge .is-total { font-weight:700 }
            .admin-analytics__bridge .is-zero dd { color:var(--aa-muted);font-weight:600 }
            .admin-analytics__bridge .is-closing { border-bottom:0;border-top:2px solid var(--aa-text);margin-top:.15rem;font-size:.95rem }
            .admin-analytics__mini-stats { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem;margin:auto 0 0;padding-top:.75rem;border-top:1px solid var(--aa-border) }
            .admin-analytics__mini-stats dt { color:var(--aa-muted);font-size:.7rem;font-weight:650 }
            .admin-analytics__mini-stats dd { margin:.1rem 0;font-size:1.05rem;font-weight:750;font-variant-numeric:tabular-nums }
            .admin-analytics__mini-stats dd.is-negative { color:var(--aa-red) }
            .admin-analytics__stat-grid { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1px;overflow:hidden;border:1px solid var(--aa-border);border-radius:.75rem;background:var(--aa-border) }
            .admin-analytics__stat-grid > div { display:flex;flex-direction:column;gap:.2rem;padding:.85rem .9rem;background:var(--aa-bg);min-width:0 }
            .admin-analytics__stat-grid strong { font-size:1.45rem;font-weight:750;letter-spacing:-.02em;font-variant-numeric:tabular-nums }
            .admin-analytics__stat-grid small { color:var(--aa-muted);font-size:.7rem;line-height:1.35 }
            .admin-analytics__table .is-num { text-align:right;font-variant-numeric:tabular-nums }
            .admin-analytics__table .is-share { width:38%;min-width:6.5rem }
            .admin-analytics__table--bars td:first-child { white-space:normal;min-width:7rem }
            .admin-analytics__share-cell { display:flex;align-items:center;gap:.5rem }
            .admin-analytics__share { flex:1 1 auto;min-width:1.5rem;height:.5rem;overflow:hidden;border-radius:999px;background:var(--aa-soft) }
            .admin-analytics__share > span { display:block;height:100%;border-radius:999px;background:var(--aa-teal) }
            .admin-analytics__share-label { flex:none;min-width:2.25rem;color:var(--aa-muted);font-size:.72rem;text-align:right;font-variant-numeric:tabular-nums }
            .admin-analytics__cohort th[scope="row"] { color:var(--aa-text);font-size:.78rem;font-weight:650;letter-spacing:0;text-transform:none;border-bottom:1px solid var(--aa-border) }
            .admin-analytics__cohort td { text-align:center }
            .admin-analytics__cohort td.is-num { text-align:right }
            .admin-analytics__cohort-cell { font-size:.74rem;font-weight:650;font-variant-numeric:tabular-nums;border:2px solid var(--aa-bg) !important;border-radius:.4rem;background:var(--aa-soft) }
            .admin-analytics__cohort-cell.is-l1 { background:color-mix(in srgb,var(--aa-teal) 16%,var(--aa-bg)) } .admin-analytics__cohort-cell.is-l2 { background:color-mix(in srgb,var(--aa-teal) 32%,var(--aa-bg)) } .admin-analytics__cohort-cell.is-l3 { background:color-mix(in srgb,var(--aa-teal) 50%,var(--aa-bg)) } .admin-analytics__cohort-cell.is-l4 { background:color-mix(in srgb,var(--aa-teal) 70%,var(--aa-bg));color:#fff } .admin-analytics__cohort-cell.is-l5 { background:var(--aa-teal);color:#fff }
            .admin-analytics__cohort td.is-blank { background:transparent }
            .admin-analytics__rank { width:2rem;color:var(--aa-muted);font-variant-numeric:tabular-nums }
            .admin-analytics__top-metric[hidden] { display:none }
            @container (min-width:58rem) { .admin-analytics__revenue-grid { grid-template-columns:repeat(4,minmax(0,1fr)) } }
            @media (min-width:40rem) { .admin-analytics__presets { display:flex } .admin-analytics__preset-select { display:none } .admin-analytics__bar { display:flex;flex-wrap:wrap } .admin-analytics__bar > .admin-analytics__presets { flex:1 0 100% } .admin-analytics__field { flex:1 1 11rem } .admin-analytics__actions { margin-left:auto } .admin-analytics__switch-buttons { display:flex } .admin-analytics__switch-select { display:none } }
            @media (max-width:39.99rem) { .admin-analytics__table .is-optional { display:none } .admin-analytics__revenue-grid .admin-analytics__kpi-meta { flex-wrap:wrap;height:auto } }
            @media (max-width:39.99rem) { .admin-analytics__legend-item,.admin-analytics__link,.admin-analytics__preset,.admin-analytics__switch-button { min-height:2.5rem } .admin-analytics__link { display:inline-flex;align-items:center } .admin-analytics__compare input { width:1.25rem;height:1.25rem } }
            @container (min-width:30rem) { .admin-analytics__kpis { grid-template-columns:repeat(3,minmax(0,1fr)) } }
            @container (min-width:58rem) { .admin-analytics__kpis { grid-template-columns:repeat(6,minmax(0,1fr)) } .admin-analytics__bar { flex-wrap:nowrap } .admin-analytics__bar > .admin-analytics__presets { flex:0 0 auto } .admin-analytics__field { flex:1 1 8rem;min-width:7rem } .admin-analytics__preset { padding:0 .6rem;font-size:.75rem } .admin-analytics__button { padding:0 .75rem } }
            @media (min-width:70rem) { .admin-analytics__row { grid-template-columns:repeat(12,minmax(0,1fr)) } .admin-analytics__span-12 { grid-column:span 12 } .admin-analytics__span-8 { grid-column:span 8 } .admin-analytics__span-6 { grid-column:span 6 } .admin-analytics__span-4 { grid-column:span 4 } .admin-analytics__chart-card { container:aacard / inline-size } }
            @media (min-width:70rem) { @container aacard (min-width:24rem) { .admin-analytics__donut-wrap { grid-template-columns:minmax(9rem,11rem) minmax(0,1fr) } } }
        </style>
    @endpush

    <div class="admin-analytics" wire:key="admin-analytics-root">
        <header class="admin-analytics__header">
            <h1>Analytics</h1>
            <p>How therapists use TheraLink, and how the business is doing.</p>
        </header>

        <section class="admin-analytics__panel admin-analytics__filters" aria-label="Analytics filters">
            <div class="admin-analytics__bar">
                <div class="admin-analytics__presets" role="group" aria-label="Date range presets">
                    @foreach (['7_days' => '7 days', '30_days' => '30 days', '90_days' => '90 days', '12_months' => '12 months', 'custom' => 'Custom'] as $key => $label)
                        <button type="button" class="admin-analytics__preset {{ $period === $key ? 'is-active' : '' }}" wire:click="setPeriod('{{ $key }}')">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="admin-analytics__field admin-analytics__preset-select">
                    <label for="admin-analytics-preset">Date range</label>
                    <select id="admin-analytics-preset" wire:change="setPeriod($event.target.value)">
                        @foreach (['7_days' => '7 days', '30_days' => '30 days', '90_days' => '90 days', '12_months' => '12 months', 'custom' => 'Custom'] as $key => $label)
                            <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($period === 'custom')
                    <div class="admin-analytics__field">
                        <label for="admin-analytics-from">From</label>
                        <input id="admin-analytics-from" type="date" wire:model="dateFrom">
                        @error('dateFrom') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                    </div>
                    <div class="admin-analytics__field">
                        <label for="admin-analytics-to">To</label>
                        <input id="admin-analytics-to" type="date" wire:model="dateTo">
                        @error('dateTo') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="admin-analytics__field">
                    <label for="admin-analytics-plan">Current plan</label>
                    <select id="admin-analytics-plan" wire:model="planId">
                        <option value="">All plans</option>
                        @foreach ($planOptions as $plan)
                            <option value="{{ $plan['id'] }}">{{ $plan['name'] }}</option>
                        @endforeach
                    </select>
                    @error('planId') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                </div>
                <div
                    class="admin-analytics__field admin-analytics__field--typeahead"
                    wire:ignore
                    x-data="{
                        q: @js($selectedTherapistLabel),
                        open: false,
                        suggestions: [],
                        searchTimer: null,
                        async search() {
                            const term = String(this.q ?? '').trim();
                            if (term.length < 1) {
                                this.suggestions = [];
                                this.open = false;
                                return;
                            }
                            this.suggestions = await $wire.suggestTherapists(term);
                            this.open = this.suggestions.length > 0;
                        },
                        queueSearch() {
                            clearTimeout(this.searchTimer);
                            this.searchTimer = setTimeout(() => this.search(), 250);
                        },
                        pick(row) {
                            $wire.set('therapistId', String(row.user_id));
                            this.q = row.name;
                            this.suggestions = [];
                            this.open = false;
                        },
                        clear() {
                            $wire.clearTherapistFilter();
                            this.q = '';
                            this.suggestions = [];
                            this.open = false;
                        },
                    }"
                    x-on:click.outside="open = false"
                >
                    <label for="admin-analytics-therapist">Therapist</label>
                    <div class="admin-analytics__typeahead">
                        <input
                            id="admin-analytics-therapist"
                            type="search"
                            class="admin-analytics__input"
                            placeholder="Search therapists…"
                            autocomplete="off"
                            x-model="q"
                            x-on:input="queueSearch()"
                            x-on:focus="queueSearch()"
                            aria-autocomplete="list"
                            aria-controls="admin-analytics-therapist-suggestions"
                        >
                        <button
                            type="button"
                            class="admin-analytics__typeahead-clear"
                            x-show="q !== ''"
                            x-on:click="clear()"
                            x-cloak
                        >Clear</button>
                        <ul
                            id="admin-analytics-therapist-suggestions"
                            class="admin-analytics__typeahead-list"
                            x-show="open"
                            x-cloak
                            role="listbox"
                        >
                            <template x-for="row in suggestions" :key="row.user_id">
                                <li role="option">
                                    <button type="button" x-on:click="pick(row)" x-text="row.name"></button>
                                </li>
                            </template>
                        </ul>
                    </div>
                    @error('therapistId') <p class="admin-analytics__error">{{ $message }}</p> @enderror
                </div>

                <label class="admin-analytics__compare">
                    <input type="checkbox" wire:model="compare">
                    Compare with previous
                </label>

                <div class="admin-analytics__actions">
                    <button type="button" class="admin-analytics__button" wire:click="applyFilters">
                        <x-heroicon-o-check aria-hidden="true" />
                        <span>Apply</span>
                    </button>
                    @if ($period === 'custom')
                        <button type="button" class="admin-analytics__button admin-analytics__button--secondary" wire:click="clearDateRange">Clear dates</button>
                    @endif
                    <x-physio.export-form
                        route="filament.admin.exports.analytics"
                        :fields="array_filter([
                            'period' => $period,
                            'date_from' => $dateFrom ?: null,
                            'date_to' => $dateTo ?: null,
                            'compare' => $compare ? '1' : '0',
                            'plan_id' => $planId ?: null,
                            'therapist_id' => $therapistId ?: null,
                        ], fn ($value) => $value !== null)"
                        button-class="admin-analytics__button admin-analytics__button--secondary"
                        label="Export"
                    />
                </div>
            </div>

            <p class="admin-analytics__summary">
                <span>{{ $periodSummary }}</span>
                <span>{{ $this->cacheMeta['label'] }}</span>
            </p>
        </section>

        <nav class="admin-analytics__nav" aria-label="Analytics sections">
            @foreach (['aa-overview' => 'Overview', 'aa-revenue' => 'Revenue', 'aa-growth' => 'Growth', 'aa-engagement' => 'Engagement', 'aa-sessions' => 'Sessions', 'aa-channels' => 'Messaging & AI', 'aa-therapists' => 'Therapists'] as $anchor => $text)
                <a href="#{{ $anchor }}" data-aa-nav="{{ $anchor }}">{{ $text }}</a>
            @endforeach
        </nav>

        <section class="admin-analytics__section" id="aa-overview" aria-labelledby="aa-overview-title">
            <header class="admin-analytics__section-head">
                <div>
                    <h2 id="aa-overview-title">Overview</h2>
                    <p>The platform at a glance for the selected period.</p>
                </div>
            </header>
            @include('filament.admin.pages.analytics.kpi-row', ['section' => 'kpi_primary', 'label' => 'Key metrics', 'data' => $sections['kpi_primary'] ?? null])
            @include('filament.admin.pages.analytics.kpi-row', ['section' => 'kpi_secondary', 'label' => 'More key metrics', 'data' => $sections['kpi_secondary'] ?? null, 'compact' => true])
        </section>

        @include('filament.admin.pages.analytics.revenue', ['revenue' => $sections['revenue'] ?? null])

        @include('filament.admin.pages.analytics.rows-charts')
    </div>

    @foreach ($sections as $key => $payload)
        <script type="application/json" id="admin-analytics-data-{{ $key }}" wire:key="aa-data-{{ $key }}-{{ $fingerprint }}">@json($payload)</script>
    @endforeach
    <script type="application/json" id="admin-analytics-urls" wire:key="aa-urls-{{ $fingerprint }}-{{ count($therapistUrls) }}">@json($therapistUrls)</script>

    <x-chart-js-script :dataAttributes="['admin-analytics-chartjs' => '1']" async />

    @script
    <script nonce="{{ $cspNonce }}">
        @include('filament.admin.pages.analytics.scripts')
    </script>
    @endscript
</x-filament::page>
