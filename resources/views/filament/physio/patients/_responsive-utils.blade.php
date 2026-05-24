{{--
    Tailwind utility-class polyfill for the patients section.

    Filament v4's bundled panel CSS (`public/css/filament/filament/app.css`)
    contains only Filament's own `fi-*` component classes. None of the generic
    Tailwind utilities (`hidden`, `block`, `md:hidden`, `md:table`,
    `md:grid-cols-2`, etc.) ship in that bundle, and the Vite-built
    `resources/css/app.css` is only loaded for the public-facing site, never
    inside the Filament panel.

    Without these rules, every "hidden md:table" / "block md:hidden" toggle in
    the patients section silently no-ops and BOTH the desktop table and the
    mobile cards render at the same time — the duplicate-fields bug the user
    reported.

    This partial polyfills ONLY the utility classes that the patients-section
    blades actually use, scoped to the patients section by virtue of being
    @included from those blades. It is NOT meant to be a general Tailwind
    replacement; if a new class is introduced in a patients blade, add it here.

    `@once` ensures the <style> block is emitted at most once per response, so
    pages that include nested partials (modals, cards) don't duplicate the
    block.

    Breakpoints match Tailwind v4 defaults (md=768px, xl=1280px, sm=640px) so
    the `md:` / `xl:` / `sm:` prefixes behave exactly as written in the blades.
--}}
@once
<style>
    .hidden { display: none; }
    .block { display: block; }
    .inline-block { display: inline-block; }
    .inline-flex { display: inline-flex; }
    .flex { display: flex; }
    .flex\! { display: flex !important; }
    .grid { display: grid; }
    .grid\! { display: grid !important; }

    .flex-col { flex-direction: column; }
    .flex-col\! { flex-direction: column !important; }
    .flex-col-reverse { flex-direction: column-reverse; }
    .flex-col-reverse\! { flex-direction: column-reverse !important; }
    .flex-row { flex-direction: row; }
    .flex-wrap { flex-wrap: wrap; }
    .flex-1 { flex: 1 1 0%; }
    .flex-shrink-0 { flex-shrink: 0; }

    .items-start { align-items: flex-start; }
    .items-center { align-items: center; }
    .items-stretch\! { align-items: stretch !important; }

    .justify-start { justify-content: flex-start; }
    .justify-center { justify-content: center; }
    .justify-between { justify-content: space-between; }
    .justify-end { justify-content: flex-end; }

    .gap-1 { gap: 0.25rem; }
    .gap-1\.5 { gap: 0.375rem; }
    .gap-2 { gap: 0.5rem; }
    .gap-3 { gap: 0.75rem; }
    .gap-3\! { gap: 0.75rem !important; }
    .gap-4 { gap: 1rem; }

    .p-4 { padding: 1rem; }
    .p-4\! { padding: 1rem !important; }
    .p-5\! { padding: 1.25rem !important; }
    .p-6 { padding: 1.5rem; }
    .px-2 { padding-left: 0.5rem; padding-right: 0.5rem; }
    .px-2\.5 { padding-left: 0.625rem; padding-right: 0.625rem; }
    .px-4 { padding-left: 1rem; padding-right: 1rem; }
    .py-0\.5 { padding-top: 0.125rem; padding-bottom: 0.125rem; }
    .py-1 { padding-top: 0.25rem; padding-bottom: 0.25rem; }
    .py-2 { padding-top: 0.5rem; padding-bottom: 0.5rem; }

    .mt-0\.5 { margin-top: 0.125rem; }
    .mt-1 { margin-top: 0.25rem; }
    .mb-1 { margin-bottom: 0.25rem; }
    .mb-4 { margin-bottom: 1rem; }
    .mx-4 { margin-left: 1rem; margin-right: 1rem; }
    .-mx-4 { margin-left: -1rem; margin-right: -1rem; }
    .ml-auto { margin-left: auto; }

    .w-2 { width: 0.5rem; }
    .w-5 { width: 1.25rem; }
    .w-10 { width: 2.5rem; }
    .w-full { width: 100%; }
    .w-full\! { width: 100% !important; }
    .h-2 { height: 0.5rem; }
    .h-5 { height: 1.25rem; }
    .h-10 { height: 2.5rem; }
    .max-w-xs { max-width: 20rem; }
    .min-w-0 { min-width: 0; }
    .min-h-\[44px\] { min-height: 44px; }

    .grid-cols-1 { grid-template-columns: repeat(1, minmax(0, 1fr)); }
    .grid-cols-1\! { grid-template-columns: repeat(1, minmax(0, 1fr)) !important; }

    .text-xs { font-size: 0.75rem; line-height: 1rem; }
    .text-sm { font-size: 0.875rem; line-height: 1.25rem; }
    .text-lg { font-size: 1.125rem; line-height: 1.75rem; }
    .text-xl\! { font-size: 1.25rem !important; line-height: 1.75rem !important; }
    .text-\[11px\] { font-size: 11px; line-height: 1; }
    .text-center { text-align: center; }
    .text-left { text-align: left; }
    .font-medium { font-weight: 500; }
    .font-semibold { font-weight: 600; }
    .uppercase { text-transform: uppercase; }
    .tracking-wider { letter-spacing: 0.05em; }

    .truncate { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .whitespace-nowrap { white-space: nowrap; }
    .overflow-x-auto { overflow-x: auto; -webkit-overflow-scrolling: touch; }

    .rounded-full { border-radius: 9999px; }
    .rounded-lg { border-radius: 0.5rem; }
    .border { border-width: 1px; border-style: solid; }
    .border-blue-200 { border-color: #bfdbfe; }
    .border-gray-200 { border-color: #e5e7eb; }
    .border-red-200 { border-color: #fecaca; }

    /* Status-dot / pill backgrounds. Most coloured pills set their colour
       via inline `style=""`, but some (e.g. the case status dot
       `<span class="w-2 h-2 rounded-full bg-green-600">`) rely entirely
       on the utility class for the colour. */
    .bg-white { background-color: #ffffff; }
    .bg-blue-50 { background-color: #eff6ff; }
    .bg-blue-600 { background-color: #2563eb; }
    .bg-amber-500 { background-color: #f59e0b; }
    .bg-gray-50 { background-color: #f9fafb; }
    .bg-gray-100 { background-color: #f3f4f6; }
    .bg-gray-400 { background-color: #9ca3af; }
    .bg-green-50 { background-color: #f0fdf4; }
    .bg-green-100 { background-color: #dcfce7; }
    .bg-green-600 { background-color: #16a34a; }
    .bg-red-50 { background-color: #fef2f2; }

    /* Color utilities — most patients-section blades set colour via inline
       `style=""` so these are belt-and-braces for the few spots that rely on
       the class alone. */
    .text-amber-700 { color: #b45309; }
    .text-blue-700 { color: #1d4ed8; }
    .text-green-700 { color: #15803d; }
    .text-green-800 { color: #166534; }
    .text-gray-400 { color: #9ca3af; }
    .text-gray-500 { color: #6b7280; }
    .text-gray-600 { color: #4b5563; }
    .text-gray-700 { color: #374151; }
    .text-gray-900 { color: #111827; }
    .text-red-600 { color: #dc2626; }
    .text-white { color: #ffffff; }

    .transition-colors { transition-property: color, background-color, border-color, fill, stroke; transition-duration: 150ms; transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1); }
    .select-none { user-select: none; -webkit-user-select: none; }

    .hover\:bg-blue-50:hover { background-color: #eff6ff; }
    .hover\:bg-blue-700:hover { background-color: #1d4ed8; }
    .hover\:text-gray-800:hover { color: #1f2937; }

    .divide-y > :not(:last-child) { border-bottom-width: 1px; border-bottom-style: solid; }
    .divide-gray-100 > :not(:last-child) { border-color: #f3f4f6; }

    @media (min-width: 640px) {
        .sm\:grid-cols-\[1fr_140px_80px_32px\]\! { grid-template-columns: 1fr 140px 80px 32px !important; }
    }

    @media (min-width: 768px) {
        .md\:hidden { display: none; }
        .md\:block { display: block; }
        .md\:flex { display: flex; }
        .md\:table { display: table; }
        .md\:table-cell { display: table-cell; }

        .md\:flex-1 { flex: 1 1 0%; }
        .md\:flex-row { flex-direction: row; }
        .md\:flex-row\! { flex-direction: row !important; }
        .md\:flex-nowrap { flex-wrap: nowrap; }
        .md\:flex-wrap { flex-wrap: wrap; }

        .md\:items-center\! { align-items: center !important; }
        .md\:items-start\! { align-items: flex-start !important; }
        .md\:justify-between\! { justify-content: space-between !important; }
        .md\:justify-end { justify-content: flex-end; }
        .md\:justify-end\! { justify-content: flex-end !important; }

        .md\:gap-0 { gap: 0; }
        .md\:gap-2\.5 { gap: 0.625rem; }
        .md\:gap-3 { gap: 0.75rem; }

        .md\:grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .md\:grid-cols-2\! { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        .md\:grid-cols-3\! { grid-template-columns: repeat(3, minmax(0, 1fr)) !important; }

        .md\:max-w-none { max-width: none; }
        .md\:min-h-0 { min-height: 0; }
        .md\:mx-0 { margin-left: 0; margin-right: 0; }
        .md\:overflow-visible { overflow: visible; }

        .md\:p-6\! { padding: 1.5rem !important; }
        .md\:p-8\! { padding: 2rem !important; }
        .md\:px-8\! { padding-left: 2rem !important; padding-right: 2rem !important; }
        .md\:py-4\! { padding-top: 1rem !important; padding-bottom: 1rem !important; }
        .md\:py-6\! { padding-top: 1.5rem !important; padding-bottom: 1.5rem !important; }

        .md\:text-2xl\! { font-size: 1.5rem !important; line-height: 2rem !important; }
        .md\:text-left { text-align: left; }

        .md\:w-auto { width: auto; }
        .md\:w-auto\! { width: auto !important; }
    }

    @media (min-width: 1280px) {
        .xl\:table-cell { display: table-cell; }
        .xl\:grid-cols-3\! { grid-template-columns: repeat(3, minmax(0, 1fr)) !important; }
    }

    /* Stat cards grid for the patients list page.
       Stacks to a single column on mobile (≤767px) and switches to a
       fixed 3-column row at md+ (≥768px). Lives in the responsive
       partial — not Tailwind — because the Filament panel CSS bundle
       doesn't ship arbitrary utility classes (see the file header
       comment). The card internals use plain inline styles since they
       don't need breakpoints. */
    .stat-cards-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
        margin-bottom: 24px;
    }

    @media (min-width: 768px) {
        .stat-cards-grid {
            grid-template-columns: repeat(3, 1fr);
        }
    }
</style>
@endonce
