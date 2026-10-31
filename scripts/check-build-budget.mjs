#!/usr/bin/env node
/**
 * P9-03 — Asset weight budget gate for Vite `/build` + critical panel CSS.
 *
 * Usage (after `npm run build`):
 *   node scripts/check-build-budget.mjs
 *
 * Exit 1 when a hard limit is exceeded. Always prints a size table.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '..');

/** Soft headroom for Filament panel assets + React SPA main chunk. */
const BUDGETS = {
  viteTotalBytes: 800_000, // React SPA (~312 KB) + FullCalendar (~173 KB) + panel
  viteSingleFileBytes: 350_000, // React SPA + FullCalendar headroom
  formModalCssBytes: 90_000, // N4 watch — currently ~70 KB
  criticalCssTotalBytes: 100_000, // form-modal + loading + page-loader + modal-overlay
};

const CRITICAL_CSS = [
  'public/css/filament/form-modal.css',
  'public/css/filament/loading.css',
  'public/css/filament/page-loader.css',
  'public/css/filament/modal-overlay.css',
];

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
      return { rel, bytes: fileSize(rel) ?? 0 };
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
console.log('Critical panel CSS');
console.log('------------------');
let criticalTotal = 0;
for (const rel of CRITICAL_CSS) {
  const bytes = fileSize(rel);
  if (bytes === null) {
    console.log(`  missing  ${rel}`);
    failures.push(`Missing critical CSS: ${rel}`);
    continue;
  }
  criticalTotal += bytes;
  const tag = rel.endsWith('form-modal.css') && bytes > BUDGETS.formModalCssBytes
    ? '  FAIL'
    : '';
  console.log(`  ${kb(bytes).padStart(7)} KB  ${rel}${tag}`);
  if (rel.endsWith('form-modal.css') && bytes > BUDGETS.formModalCssBytes) {
    failures.push(
      `form-modal.css is ${kb(bytes)} KB (limit ${kb(BUDGETS.formModalCssBytes)} KB)`,
    );
  }
}
console.log(`  ${kb(criticalTotal).padStart(7)} KB  TOTAL`);
if (criticalTotal > BUDGETS.criticalCssTotalBytes) {
  failures.push(
    `Critical CSS total ${kb(criticalTotal)} KB exceeds ${kb(BUDGETS.criticalCssTotalBytes)} KB`,
  );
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
