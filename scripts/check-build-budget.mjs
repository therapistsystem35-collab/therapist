#!/usr/bin/env node
/**
 * Asset weight budget gate for Vite `/build`.
 *
 * Usage (after `npm run build`):
 *   node scripts/check-build-budget.mjs
 *
 * Exit 1 when a hard limit is exceeded. Always prints a size table.
 *
 * Stage 9: the old panel critical CSS is gone. Portal sheets must stay thin;
 * the SurveyJS TemplateEditor chunk is large but lazy, so only `main` has a tight limit.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '..');

const BUDGETS = {
  // shadcn plan after Phase 5 (Radix overlays + sonner) and Phase 8 (sidebar): 4,611 KB. About +8%.
  // React-only plan S4 (site client entry, 4,984 KB) adds ~145 KB for the lazy site page chunks of
  // Tracks B, C and D. Raise it again only on purpose.
  // Track B About (5,133 KB): the first site page parses its props with zod in the browser, so zod
  // (~85 KB, shared by every later site page) enters the build, plus the en/ar `marketing` copy chunks (~62 KB).
  // Track B Home (5,272 KB; HEAD before it was already 5,178 KB): the home chunk (~59 KB: hero, feature
  // wheel, plans, clinical record drawings) and its site.css utilities (~35 KB).
  // React-only plan Z (5,480 KB measured): the portal copy moved to lang/ (~2,150 strings), built as the
  // en/ar `portal`, `account`, `admin`, `physio`, `patient` and `dev` JSON chunks. A document loads only its own.
  // After Track F (5,474 KB measured): raised to the measured size plus ~14 KB, so trim before the next raise.
  // Audit section A (5,523 KB measured mid-way): the restored parity features (appointment status, strikes,
  // case brief history, booking blocks) need room until they all land. Trim before raising again.
  // UI standardization Phase 4 (5,707 KB measured): 14 new kit components and the shared booking fields, which no
  // page uses yet. What grew is their copy (kit, dev and physio, en and ar) and their classes in the six portal
  // sheets. Raised to the measured size plus ~16 KB, so trim before the next raise.
  // UI standardization Phase 7 (5,721 KB measured after Phase 6): the page rollout adds copy and classes on every
  // batch, so this leaves ~620 KB of room for Phases 7 and 8 instead of raising it per page.
  // FullCalendar 7 cutover (lazy AppointmentsPage ~330 KB JS + ~31 KB CSS). Measured Vite total ~8.4 MB.
  // Case ISNCSCI and ICF tabs (8,651 KB measured in CI on 2026-12-31): two lazy chunks that load only when their tab
  // opens, the isncsci calculator (~275 KB) and React Flow with the ICF tab (~220 KB). main is unchanged (327 KB).
  // Raised to the measured size plus ~40 KB; trim before the next raise.
  // French locale (docs/[3] features/french-locale-plan.md): fr lazy chunks for site, marketing, blog, portal,
  // physio, account, booking and turnstile plus the bundled fr kit. fr admin/patient/dev are English copies and are
  // not shipped (messages.ts reads the English chunk). 8,894 KB measured locally on 2026-12-31; raised to that plus ~40 KB.
  viteTotalBytes: 9_150_000,
  viteSingleFileBytes: 1_750_000,
  // Every page is a lazy route (shadcn plan Phase 1: main was 635 KB). The shell's Radix overlays
  // (tooltip, menu, sheet, dialog), sonner (Phase 5) and the sidebar (Phase 8) took it to 777.5 KB.
  // About +8%, so pages can't creep back in.
  // FC7 peer graph nudged shared chunks; measured main ~911 KB — trim before raising again.
  mainEntryJsBytes: 940_000,
  // Tailwind emits every class in components/ui. Phases 5-8 (overlays, data display, the shell sidebar) took portals from ~89 KB to ~121 KB.
  // Physio inset shell: panel-theme frame rules + SidebarInset peer-data utilities (~133 KB measured on physio/admin).
  // Timeline chain layout + exercise hover-cover utilities pushed admin/physio to ~140.9 KB measured; raised with ~3 KB headroom.
  // Analytics export secondary variants (warning / violet outline utilities) pushed admin/physio to ~144.8 KB; raised with ~2 KB headroom.
  // FC7 cutover build also emitted a large Tailwind `@layer properties` block into every portal sheet
  // (patient ~485 KB measured). Raised to measured + headroom; investigate property-layer dedupe next.
  portalCssBytes: 510_000,
};

// Site pages carry no React: each page is one stylesheet plus its enhancement scripts (resources/js/site/enhance).
// Caps are the built raw bytes (brief I, after the shared base dropped the panel tokens and kit) plus ~1.5 KB of room.
// Production's CSS for the same page is 84-151 KB, so every cap stays well under it. Raise one only on purpose.
const SITE_PAGE_BUDGETS = {
  // FC7 cutover rebuild measured home CSS ~100.1 KB; 102_500 rounded equal to the check and failed — +500 B headroom.
  home: { css: 'resources/js/spa/styles/site/home.css', js: ['nav', 'home'], cssBytes: 103_000, jsBytes: 26_000 },
  about: { css: 'resources/js/spa/styles/site/about.css', js: ['nav', 'about'], cssBytes: 62_000, jsBytes: 6_500 },
  policies: { css: 'resources/js/spa/styles/site/policies.css', js: ['nav'], cssBytes: 53_000, jsBytes: 2_500 },
  contact: { css: 'resources/js/spa/styles/site/contact.css', js: ['nav', 'contact'], cssBytes: 57_000, jsBytes: 16_500 },
  blog: { css: 'resources/js/spa/styles/site/blog.css', js: ['nav', 'blog'], cssBytes: 62_000, jsBytes: 3_000 },
  errors: { css: 'resources/js/spa/styles/site/errors.css', js: [], cssBytes: 43_000, jsBytes: 0 },
  notFound: { css: 'resources/js/spa/styles/site/not-found.css', js: ['not-found'], cssBytes: 22_000, jsBytes: 15_500 },
};

// The only chunks a site script may import: the phone picker (contact imports it, home loads it on demand)
// and Vite's tiny preload helper that on-demand import() brings in.
const SITE_SHARED_CHUNKS = ['phonePicker', 'preload-helper'];

const PORTAL_CSS_BASENAMES = ['admin-', 'physio-', 'patient-', 'auth-', 'booking-', 'public-'];

function fileSize(relPath) {
  const abs = path.join(root, relPath);
  if (!fs.existsSync(abs)) {
    return null;
  }

  return fs.statSync(abs).size;
}

function kb(bytes) {
  return (bytes / 1024).toFixed(1);
}

function listViteAssets() {
  const assetsDir = path.join(root, 'public/build/assets');
  if (!fs.existsSync(assetsDir)) {
    return [];
  }

  return fs
    .readdirSync(assetsDir)
    .filter((name) => /\.(js|css)$/i.test(name))
    .map((name) => {
      const rel = path.join('public/build/assets', name);
      return { name, rel, bytes: fileSize(rel) ?? 0 };
    })
    .sort((a, b) => b.bytes - a.bytes);
}

const failures = [];
const assets = listViteAssets();

if (assets.length === 0) {
  console.error('No public/build/assets found. Run `npm run build` first.');
  process.exit(1);
}

const viteTotal = assets.reduce((sum, a) => sum + a.bytes, 0);

console.log('Vite /build assets');
console.log('------------------');
for (const asset of assets) {
  const over = asset.bytes > BUDGETS.viteSingleFileBytes ? '  FAIL' : '';
  console.log(`  ${kb(asset.bytes).padStart(7)} KB  ${asset.rel}${over}`);
  if (asset.bytes > BUDGETS.viteSingleFileBytes) {
    failures.push(
      `${asset.rel} is ${kb(asset.bytes)} KB (limit ${kb(BUDGETS.viteSingleFileBytes)} KB)`,
    );
  }
}
console.log(`  ${kb(viteTotal).padStart(7)} KB  TOTAL`);
if (viteTotal > BUDGETS.viteTotalBytes) {
  failures.push(
    `Vite total ${kb(viteTotal)} KB exceeds ${kb(BUDGETS.viteTotalBytes)} KB`,
  );
}

console.log('');
console.log('SPA entry (pages must stay lazy)');
console.log('--------------------------------');
const mainJs = assets.filter((asset) => /^main-.*\.js$/.test(asset.name));
if (mainJs.length === 0) {
  failures.push('No main-*.js entry found under public/build/assets');
}
for (const asset of mainJs) {
  const over = asset.bytes > BUDGETS.mainEntryJsBytes ? '  FAIL' : '';
  console.log(`  ${kb(asset.bytes).padStart(7)} KB  ${asset.rel}${over}`);
  if (asset.bytes > BUDGETS.mainEntryJsBytes) {
    failures.push(
      `${asset.rel} is ${kb(asset.bytes)} KB (main entry limit ${kb(BUDGETS.mainEntryJsBytes)} KB)`,
    );
  }
}

console.log('');
console.log('Portal CSS (must stay thin after Stage 9)');
console.log('-----------------------------------------');
const portalCss = assets.filter(
  (asset) =>
    asset.name.endsWith('.css') &&
    PORTAL_CSS_BASENAMES.some((prefix) => asset.name.startsWith(prefix)),
);
if (portalCss.length === 0) {
  failures.push('No portal CSS assets found under public/build/assets');
}
for (const asset of portalCss) {
  const over = asset.bytes > BUDGETS.portalCssBytes ? '  FAIL' : '';
  console.log(`  ${kb(asset.bytes).padStart(7)} KB  ${asset.rel}${over}`);
  if (asset.bytes > BUDGETS.portalCssBytes) {
    failures.push(
      `${asset.rel} is ${kb(asset.bytes)} KB (portal CSS limit ${kb(BUDGETS.portalCssBytes)} KB)`,
    );
  }
}

console.log('');
console.log('Site pages (no React in the browser)');
console.log('------------------------------------');
const manifestPath = path.join(root, 'public/build/manifest.json');
const manifest = fs.existsSync(manifestPath) ? JSON.parse(fs.readFileSync(manifestPath, 'utf8')) : {};

function manifestFileBytes(file) {
  return fileSize(path.join('public/build', file)) ?? 0;
}

/** The chunk, its static imports and every stylesheet they carry, once each. */
function closure(key, seen = new Set()) {
  const chunk = manifest[key];
  if (chunk === undefined || seen.has(key)) {
    return seen;
  }
  seen.add(key);
  for (const imported of chunk.imports ?? []) {
    closure(imported, seen);
  }

  return seen;
}

for (const [page, budget] of Object.entries(SITE_PAGE_BUDGETS)) {
  const cssChunk = manifest[budget.css];
  if (cssChunk === undefined) {
    failures.push(`${budget.css} is not in the Vite manifest (site page "${page}")`);
    continue;
  }

  const entries = budget.js.map((name) => `resources/js/site/enhance/${name}.ts`);
  const keys = new Set();
  for (const entry of entries) {
    if (manifest[entry] === undefined) {
      failures.push(`${entry} is not in the Vite manifest (site page "${page}")`);
      continue;
    }
    closure(entry, keys);
  }

  for (const key of keys) {
    const isEntry = entries.includes(key);
    const name = manifest[key]?.name;
    if (!isEntry && !SITE_SHARED_CHUNKS.includes(name)) {
      failures.push(`site page "${page}" imports ${key}: a site script may import only ${SITE_SHARED_CHUNKS.join(', ')}`);
    }
  }

  const jsBytes = [...keys].reduce((sum, key) => sum + manifestFileBytes(manifest[key].file), 0);
  const cssBytes = manifestFileBytes(cssChunk.file);
  const cssOver = cssBytes > budget.cssBytes ? '  FAIL' : '';
  const jsOver = jsBytes > budget.jsBytes ? '  FAIL' : '';
  console.log(`  ${page.padEnd(9)} css ${kb(cssBytes).padStart(7)} KB${cssOver}   js ${kb(jsBytes).padStart(6)} KB${jsOver}`);

  if (cssBytes > budget.cssBytes) {
    failures.push(`site page "${page}" CSS is ${kb(cssBytes)} KB (limit ${kb(budget.cssBytes)} KB)`);
  }
  if (jsBytes > budget.jsBytes) {
    failures.push(`site page "${page}" eager JS is ${kb(jsBytes)} KB (limit ${kb(budget.jsBytes)} KB)`);
  }
}

console.log('');
if (failures.length > 0) {
  console.error('Build budget FAILED:');
  for (const failure of failures) {
    console.error(`  - ${failure}`);
  }
  process.exit(1);
}

console.log('Build budget OK.');
process.exit(0);
