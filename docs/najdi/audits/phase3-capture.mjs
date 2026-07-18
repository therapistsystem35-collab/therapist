import pw from '/home/user/.npm/_npx/e41f203b7505f1fb/node_modules/playwright/index.js';
const { chromium } = pw;
import { mkdirSync } from 'node:fs';

const OUT = '/home/user/myproject/docs/najdi/audits/phase3-stills';
mkdirSync(OUT, { recursive: true });

// Chapter → fraction of the pinned hero timeline (matches config phase bands).
const shots = [
    { key: 'enter',      f: 0.04 },
    { key: 'wall',       f: 0.28 },
    { key: 'workspace',  f: 0.49 },
    { key: 'contact',    f: 0.70 },
    { key: 'connection', f: 0.86 },
    { key: 'final',      f: 0.985 },
];

const browser = await chromium.launch({
    executablePath: '/home/user/.cache/ms-playwright/chromium-1169/chrome-linux/chrome',
});
const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
await page.goto('http://localhost:8080/home', { waitUntil: 'networkidle' });

// Wait for the WebGL scene to report ready.
await page.waitForFunction(() => {
    const h = document.getElementById('tl-hero');
    return h && h.dataset.scene === 'ready';
}, { timeout: 20000 }).catch(() => console.log('scene ready flag not seen; continuing'));

// Pin length ≈ 560% of viewport on desktop (config scrollLength).
const pinLen = 5.6 * 900;

for (const s of shots) {
    await page.evaluate((y) => window.scrollTo(0, y), Math.round(s.f * pinLen));
    // Let GSAP scrub (0.68) settle + a few animation frames.
    await page.waitForTimeout(1400);
    const card = await page.evaluate(() => {
        const c = document.getElementById('tl-copy-card');
        if (!c) return null;
        const r = c.getBoundingClientRect();
        return { pos: c.dataset.position, w: Math.round(r.width), h: Math.round(r.height) };
    });
    await page.screenshot({ path: `${OUT}/phase3-${s.key}.png` });
    console.log(`${s.key.padEnd(11)} card=${JSON.stringify(card)}`);
}

await browser.close();
console.log('done ->', OUT);
