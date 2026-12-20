import fs from 'node:fs/promises';
import puppeteer from 'puppeteer-core';

const base = process.env.BASE_URL ?? 'http://nginx';
const active = '9CPN-3T5U';
const inactive = 'V9H2-EXDA';
const out = 'docs/najdi/audits/booking-test';
const browser = await puppeteer.launch({
  executablePath: '/usr/bin/chromium',
  headless: true,
  args: [
    '--no-sandbox', '--disable-dev-shm-usage',
    ...(process.env.NGINX_IP ? [`--host-resolver-rules=MAP localhost ${process.env.NGINX_IP}`] : []),
  ],
});

const evidence = { providerRequests: [], consoleErrors: [], failedRequests: [], pages: {} };

function monitor(page, label) {
  page.setRequestInterception(true);
  page.on('request', (request) => {
    if (/graph\.facebook\.com|api\.twilio\.com|twilio\.com/i.test(request.url())) {
      evidence.providerRequests.push({ label, url: request.url(), method: request.method() });
      request.abort();
      return;
    }
    request.continue();
  });
  page.on('console', (message) => {
    if (message.type() === 'error') evidence.consoleErrors.push({ label, text: message.text() });
  });
  page.on('requestfailed', (request) => evidence.failedRequests.push({ label, method: request.method(), url: request.url(), error: request.failure()?.errorText ?? '' }));
}

async function snap(page, name) {
  await new Promise((resolve) => setTimeout(resolve, 500));
  const state = await page.evaluate(() => ({
    url: location.href,
    title: document.title,
    lang: document.documentElement.lang,
    dir: document.documentElement.dir,
    text: document.body.innerText,
    viewport: { width: innerWidth, scrollWidth: document.documentElement.scrollWidth },
    buttons: [...document.querySelectorAll('button')].map((el) => ({ text: el.innerText.trim(), disabled: el.disabled })).filter((x) => x.text),
    inputs: [...document.querySelectorAll('input')].map((el) => ({ name: el.name, type: el.type, value: el.value, placeholder: el.placeholder })),
  }));
  evidence.pages[name] = state;
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: true });
  return state;
}

async function clickChoice(page, index) {
  await page.evaluate((choice) => {
    const buttons = [...document.querySelectorAll('button')].filter((el) => el.type !== 'submit' && !/^EN$|^AR$/.test(el.innerText.trim()));
    buttons[choice]?.click();
  }, index);
  await page.waitForFunction(() => location.pathname.endsWith('/time'));
}

async function chooseFirstTime(page) {
  await page.waitForSelector('input[name="time"]');
  await page.click('input[name="time"]');
  await page.evaluate(() => [...document.querySelectorAll('button')].find((el) => el.innerText.trim() === 'Continue' || el.innerText.trim() === 'متابعة')?.click());
  await page.waitForFunction(() => location.pathname.endsWith('/details'));
}

// A1/A2: live, unknown, and disabled booking links.
{
  const page = await browser.newPage(); monitor(page, 'A-links');
  await page.setViewport({ width: 1440, height: 1000 });
  await page.goto(`${base}/book/${active}`, { waitUntil: 'networkidle2' }); await snap(page, 'A1-active-link');
  await page.goto(`${base}/book/NOTA-LINK`, { waitUntil: 'networkidle2' }); await snap(page, 'A1-wrong-link');
  await page.goto(`${base}/book/${inactive}`, { waitUntil: 'networkidle2' }); await snap(page, 'A2-disabled-link');
  await page.close();
}

// A3/A5 and the reachable part of B1/B4: one offered location, real slots, then Turnstile gate.
{
  const page = await browser.newPage(); monitor(page, 'new-en');
  await page.setViewport({ width: 1440, height: 1000 });
  await page.goto(`${base}/book/${active}`, { waitUntil: 'networkidle2' });
  await clickChoice(page, 0); await snap(page, 'A5-new-time');
  await chooseFirstTime(page); await snap(page, 'B-new-details');
  await page.type('input[name="full_name"]', 'Nour Browser Test');
  await page.type('input[type="tel"]', '123');
  await page.evaluate(() => [...document.querySelectorAll('button')].find((el) => /Send code|إرسال الرمز/.test(el.innerText))?.click());
  await new Promise((resolve) => setTimeout(resolve, 2500));
  await snap(page, 'B1-turnstile-block');
  await page.close();
}

// Returning flow through the reachable details screen.
{
  const page = await browser.newPage(); monitor(page, 'returning-en');
  await page.setViewport({ width: 1440, height: 1000 });
  await page.goto(`${base}/book/${active}`, { waitUntil: 'networkidle2' });
  await clickChoice(page, 1); await chooseFirstTime(page); await snap(page, 'D-returning-details');
  await page.close();
}

// G1/G2: Arabic and 390 px, one new and one returning flow up to the Turnstile boundary.
for (const [kind, choice] of [['new', 0], ['returning', 1]]) {
  const page = await browser.newPage(); monitor(page, `ar-mobile-${kind}`);
  await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
  await page.goto(`${base}/book/${active}?lang=ar`, { waitUntil: 'networkidle2' }); await snap(page, `G-${kind}-ar-390-landing`);
  await clickChoice(page, choice); await snap(page, `G-${kind}-ar-390-time`);
  await page.$eval('input[name="time"]', (el) => el.click());
  await new Promise((resolve) => setTimeout(resolve, 500));
  await page.evaluate(() => [...document.querySelectorAll('button')].find((el) => el.innerText.trim() === 'متابعة')?.click());
  await new Promise((resolve) => setTimeout(resolve, 2000));
  await snap(page, locationPath(await page) === 'details' ? `G-${kind}-ar-390-details` : `G-${kind}-ar-390-time-stuck`);
  await page.close();
}

await fs.writeFile(`${out}/browser-evidence.json`, `${JSON.stringify(evidence, null, 2)}\n`);
console.log(JSON.stringify({
  providerRequests: evidence.providerRequests.length,
  consoleErrors: evidence.consoleErrors,
  failedRequests: evidence.failedRequests,
  pages: Object.fromEntries(Object.entries(evidence.pages).map(([name, page]) => [name, {
    url: page.url, title: page.title, lang: page.lang, dir: page.dir,
    overflow: page.viewport.scrollWidth > page.viewport.width,
    text: page.text.slice(0, 500),
  }])),
}, null, 2));

await browser.close();

async function locationPath(page) {
  return page.evaluate(() => location.pathname.split('/').filter(Boolean).at(-1) ?? '');
}
