#!/usr/bin/env node
/**
 * Asset weight budget gate for Vite `/build`.
 *
 * Usage (after `npm run build`):
 *   node scripts/check-build-budget.mjs
 *
 * Exit 1 when a hard limit is exceeded. Always prints a size table.
 *
 * Stage 9: Filament critical CSS is gone. Portal sheets must stay thin;
 * SurveyJS / TemplateEditor chunks are large until a later code-split pass.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '..');

const BUDGETS = {
  viteTotalBytes: 4_500_000,
  viteSingleFileBytes: 1_750_000,
  portalCssBytes: 120_000,
};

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
if (failures.length > 0) {
  console.error('Build budget FAILED:');
  for (const failure of failures) {
    console.error(`  - ${failure}`);
  }
  process.exit(1);
}

console.log('Build budget OK.');
process.exit(0);
