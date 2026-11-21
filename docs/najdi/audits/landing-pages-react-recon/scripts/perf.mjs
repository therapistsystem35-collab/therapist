import { chromium } from '/home/user/playwright-verify/node_modules/playwright/index.mjs';
const [base, label] = process.argv.slice(2);
const pages = ['en/home','ar/home','en/about','ar/about','en/policies','ar/policies','en/contact','ar/contact','en/blog','en/this-page-does-not-exist-xyz'];
const RUNS = Number(process.env.RUNS || 1);
const profiles = {
  mobile: { viewport:{width:390,height:844}, deviceScaleFactor:3, isMobile:true, hasTouch:true, cpu:4, net:{latency:150, downloadThroughput:1.6*1024*1024/8, uploadThroughput:750*1024/8} },
  desktop: { viewport:{width:1440,height:900}, deviceScaleFactor:1, isMobile:false, hasTouch:false, cpu:1, net:null },
};
const browser = await chromium.launch();
const rows = [];
for (let run = 1; run <= RUNS; run++) for (const [pname, prof] of Object.entries(profiles)) for (const p of pages) {
  const ctx = await browser.newContext({ viewport: prof.viewport, deviceScaleFactor: prof.deviceScaleFactor, isMobile: prof.isMobile, hasTouch: prof.hasTouch, userAgent: 'Mozilla/5.0 (compatible; parity-recon/1.0) Chrome/130' });
  const page = await ctx.newPage();
  const cdp = await ctx.newCDPSession(page);
  await cdp.send('Network.enable'); await cdp.send('Network.setCacheDisabled',{cacheDisabled:true});
  // IDENTITY=1 asks for uncompressed responses, so byte counts compare like for like with an uncompressed server
  if (process.env.IDENTITY) await cdp.send('Network.setExtraHTTPHeaders',{headers:{'Accept-Encoding':'identity'}});
  if (prof.cpu>1) await cdp.send('Emulation.setCPUThrottlingRate',{rate:prof.cpu});
  if (prof.net) await cdp.send('Network.emulateNetworkConditions',{offline:false, ...prof.net});
  let bytes=0, reqs=0; const urls=[];
  cdp.on('Network.requestWillBeSent', e=>{reqs++; urls.push(e.request.url);});
  cdp.on('Network.loadingFinished', e=>{bytes+=e.encodedDataLength;});
  await page.addInitScript(()=>{ window.__lcp=0; window.__cls=0; window.__tbt=0;
    new PerformanceObserver(l=>{for(const e of l.getEntries()) window.__lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true});
    new PerformanceObserver(l=>{for(const e of l.getEntries()) if(!e.hadRecentInput) window.__cls+=e.value}).observe({type:'layout-shift',buffered:true});
    new PerformanceObserver(l=>{for(const e of l.getEntries()) window.__tbt+=Math.max(0,e.duration-50)}).observe({type:'longtask',buffered:true});
  });
  const t0=Date.now();
  let ok = false;
  for (let i = 0; i < 3 && !ok; i++) {
    try { await page.goto(`${base}/${p}`, { waitUntil:'load', timeout:180000 }); ok = true; }
    catch (e) { console.error('retry', run, pname, p, String(e.message).split('\n')[0]); bytes = 0; reqs = 0; urls.length = 0; }
  }
  if (!ok) { rows.push({label, run, profile:pname, page:p, error:'navigation failed'}); await ctx.close(); continue; }
  await page.waitForTimeout(3000);
  await page.mouse.move(5,5); // stop LCP
  const m = await page.evaluate(()=>({lcp:Math.round(window.__lcp), cls:+window.__cls.toFixed(4), tbt:Math.round(window.__tbt), fcp:Math.round(performance.getEntriesByName('first-contentful-paint')[0]?.startTime||0)}));
  const panel = urls.filter(u=>/\/build\/assets\/(app|main|spa|panel|physio|admin|patient)[-.]/i.test(u));
  const js = urls.filter(u=>/\.js(\?|$)/.test(u)).length;
  rows.push({label, run, profile:pname, page:p, ...m, kb:Math.round(bytes/1024), reqs, js, panelChunks:panel.length, load_ms:Date.now()-t0});
  await ctx.close();
}
await browser.close();
console.log(JSON.stringify(rows));
