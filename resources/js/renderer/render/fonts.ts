import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import type { Logger } from '../log';

interface FontFace {
    family: string;
    file: string;
    weight: string;
    unicodeRange: string;
}

/** Same faces and ranges as the app (`spa/styles/app.css`). */
const FACES: readonly FontFace[] = [
    {
        family: 'Manrope',
        file: 'manrope/manrope-latin-wght-normal.woff2',
        weight: '200 800',
        unicodeRange:
            'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD',
    },
    // Static font, one file per weight; print uses regular and bold.
    ...(['400', '700'] as const).map((weight) => ({
        family: 'IBM Plex Sans Arabic',
        file: `ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-${weight}-normal.woff2`,
        weight,
        unicodeRange: 'U+0600-06FF, U+0750-077F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF',
    })),
];

/** Installed in the renderer image (fonts-noto-core): used when a face file is missing or broken. */
const SYSTEM_FALLBACKS = ["'Noto Sans Arabic'", 'sans-serif'];

const WOFF2_MAGIC = 'wOF2';

/**
 * `@font-face` rules with the font files inlined as `data:` URLs, so a print page
 * never needs the network (Chromium blocks everything but `data:`), plus a base
 * font stack that PrintLayout may override.
 */
export function loadFontCss(fontsDir: string, log: Logger): string {
    const rules: string[] = [];

    for (const face of FACES) {
        const path = join(fontsDir, face.file);

        try {
            const bytes = readFileSync(path);
            if (bytes.subarray(0, 4).toString('latin1') !== WOFF2_MAGIC) {
                log.error('font_invalid', { file: path, reason: 'not a woff2 file' });
                continue;
            }

            rules.push(
                `@font-face{font-family:'${face.family}';font-style:normal;font-weight:${face.weight};font-display:block;` +
                    `src:url(data:font/woff2;base64,${bytes.toString('base64')}) format('woff2');unicode-range:${face.unicodeRange};}`,
            );
        } catch (error) {
            log.error('font_missing', { file: path, error: String(error) });
        }
    }

    const stack = [...new Set(FACES.map((face) => `'${face.family}'`)), ...SYSTEM_FALLBACKS].join(',');
    rules.push(`html{font-family:${stack};}`);

    return rules.join('');
}
