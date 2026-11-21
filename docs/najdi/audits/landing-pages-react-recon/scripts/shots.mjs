// Full-page screenshots of the public pages. Usage: node shots.mjs <baseUrl> <outDir> [pageFilter]
// Read-only: GET navigation, menu clicks and blur-only validation. Never submits a form.
import { chromium } from '/home/user/playwright-verify/node_modules/playwright/index.mjs';
import fs from 'node:fs';
const [base, out, filter] = process.argv.slice(2);
fs.mkdirSync(out, { recursive: true });
const pages = ['en/home','ar/home','en/about','ar/about','en/policies','ar/policies','en/contact','ar/contact','en/blog','en/this-page-does-not-exist-xyz','ar/this-page-does-not-exist-xyz'].filter(p => !filter || p.includes(filter));
const widths = [390, 768, 1024, 1080, 1081, 1440];
const TOGGLE = '[data-nav-toggle]';
const browser = await chromium.launch();
const shot = async (page, name) => { await page.screenshot({ path: `${out}/${name}.png`, fullPage: true, animations: 'disabled' }); };
for (const p of pages) for (const w of widths) {
  const slug0 = p.replace(/\//g, '_').replace('this-page-does-not-exist-xyz', '404');
  if (fs.existsSync(`${out}/${slug0}-${w}.png`)) continue;
  const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, reducedMotion: 'reduce', userAgent: 'Mozilla/5.0 (compatible; parity-recon/1.0) Chrome/130' });
  const page = await ctx.newPage();
  const slug = p.replace(/\//g, '_').replace('this-page-does-not-exist-xyz', '404');
  let res;
  for (let i = 0; i < 4 && !res; i++) {
    try { res = await page.goto(`${base}/${p}`, { waitUntil: 'load', timeout: 90000 }); }
    catch (e) { console.error('retry', p, w, String(e.message).split('\n')[0]); await new Promise(r => setTimeout(r, 5000)); }
  }
  if (!res) { await ctx.close(); continue; }
  await page.waitForTimeout(2500);
  // HIDE="sel1,sel2" removes approved or data-driven blocks so the rest compares like for like
  if (process.env.HIDE) await page.addStyleTag({ content: `${process.env.HIDE} { display: none !important; }` });
  // scroll through so lazy images and reveal-on-scroll settle, then back to top
  await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 60)); } window.scrollTo(0, 0); });
  await page.waitForTimeout(800);
  await shot(page, `${slug}-${w}`);
  if (w <= 1080 && await page.locator(TOGGLE).first().isVisible().catch(() => false)) {
    await page.locator(TOGGLE).first().click(); await page.waitForTimeout(400);
    await page.screenshot({ path: `${out}/${slug}-${w}-menu.png`, animations: 'disabled' });
    await page.keyboard.press('Escape');
  }
  if (p.endsWith('contact')) {
    for (const sel of ['#contact-name, [name=name]', '[name=email]', '[name=enquiry_type]', '[name=subject]', '[name=message]']) {
      const f = page.locator(sel).first(); if (await f.count()) { await f.focus(); await f.blur(); }
    }
    await page.waitForTimeout(300);
    await shot(page, `${slug}-${w}-errors`);
  }
  console.log(slug, w, res?.status());
  await ctx.close();
}
await browser.close();
