import fs from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { PNG } = require('/tmp/trace/node_modules/pngjs');
const ImageTracer = require('/tmp/trace/node_modules/imagetracerjs');

const src = new URL('../public/Images/Logo-dashboards.png', import.meta.url);
const outPath = new URL('../public/Images/Logo-dashboards.svg', import.meta.url);
const png = PNG.sync.read(fs.readFileSync(src));

let minX = png.width;
let minY = png.height;
let maxX = 0;
let maxY = 0;

for (let y = 0; y < png.height; y++) {
    for (let x = 0; x < png.width; x++) {
        const i = (png.width * y + x) << 2;
        if (png.data[i + 3] > 24) {
            if (x < minX) minX = x;
            if (y < minY) minY = y;
            if (x > maxX) maxX = x;
            if (y > maxY) maxY = y;
        }
    }
}

const pad = 20;
minX = Math.max(0, minX - pad);
minY = Math.max(0, minY - pad);
maxX = Math.min(png.width - 1, maxX + pad);
maxY = Math.min(png.height - 1, maxY + pad);

const w = maxX - minX + 1;
const h = maxY - minY + 1;
const maxDim = 1400;
const scale = Math.min(1, maxDim / Math.max(w, h));
const outW = Math.max(1, Math.round(w * scale));
const outH = Math.max(1, Math.round(h * scale));
const out = Buffer.alloc(outW * outH * 4);

for (let y = 0; y < outH; y++) {
    for (let x = 0; x < outW; x++) {
        const sx = minX + Math.min(w - 1, Math.floor(x / scale));
        const sy = minY + Math.min(h - 1, Math.floor(y / scale));
        const si = (png.width * sy + sx) << 2;
        const di = (outW * y + x) << 2;
        const alpha = png.data[si + 3];
        // Silhouette: opaque logo ink → black; empty → white (tracer ignores white)
        const on = alpha > 40;
        out[di] = on ? 0 : 255;
        out[di + 1] = on ? 0 : 255;
        out[di + 2] = on ? 0 : 255;
        out[di + 3] = 255;
    }
}

let svg = ImageTracer.imagedataToSVG(
    { width: outW, height: outH, data: out },
    {
        ltres: 1,
        qtres: 1,
        pathomit: 8,
        colorsampling: 0,
        numberofcolors: 2,
        mincolorratio: 0,
        colorquantcycles: 1,
        blurradius: 0,
        scale: 1,
        strokewidth: 0,
        linefilter: true,
        desc: false,
        viewbox: true,
    },
);

// Keep only the dark logo path(s); drop white canvas fills
svg = svg
    .replace(/\s+desc="[^"]*"/g, '')
    .replace(/version="1.1"\s*/g, '')
    .replace(/xmlns="http:\/\/www\.w3\.org\/2000\/svg"/g, '')
    .replace(/\s+stroke="[^"]*"\s+stroke-width="0"/g, '');

const pathMatches = [...svg.matchAll(/<path\b[^>]*\/>/g)].map((m) => m[0]);
const inkPaths = pathMatches.filter((p) => {
    const fill = /fill="([^"]+)"/.exec(p)?.[1] ?? '';
    if (/255\s*,\s*255\s*,\s*255/.test(fill) || /#fff/i.test(fill) || /white/i.test(fill)) {
        return false;
    }
    // black / near-black ink
    return /rgb\(\s*0\s*,\s*0\s*,\s*0\s*\)|#000|black/i.test(fill) || /rgb\(\s*\d{1,2}\s*,\s*\d{1,2}\s*,\s*\d{1,2}\s*\)/.test(fill);
});

const pathBody = (inkPaths.length > 0 ? inkPaths : pathMatches)
    .map((p) => p
        .replace(/fill="[^"]*"/, 'fill="url(#logoGrad)"')
        .replace(/opacity="[^"]*"\s*/g, ''))
    .join('\n  ');

const finalSvg = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${outW} ${outH}" role="img" aria-label="TheraLink">
  <defs>
    <linearGradient id="logoGrad" x1="0%" y1="0%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#2281BF"/>
      <stop offset="50%" stop-color="#3597AD"/>
      <stop offset="100%" stop-color="#47AD95"/>
    </linearGradient>
  </defs>
  ${pathBody}
</svg>
`;

fs.writeFileSync(outPath, finalSvg);
console.log({
    outW,
    outH,
    bytes: fs.statSync(outPath).size,
    inkPaths: inkPaths.length,
    out: outPath.pathname,
});
