import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import type { Logger } from '../log';
import { loadFontCss } from './fonts';

function recordingLogger(): Logger & { events: string[] } {
    const events: string[] = [];

    return { events, info: (event) => events.push(event), error: (event) => events.push(event) };
}

describe('loadFontCss', () => {
    it('inlines a real woff2 file and skips one that is not', () => {
        const dir = mkdtempSync(join(tmpdir(), 'fonts-'));
        mkdirSync(join(dir, 'manrope'));
        mkdirSync(join(dir, 'ibm-plex-sans-arabic'));
        writeFileSync(join(dir, 'manrope/manrope-latin-wght-normal.woff2'), Buffer.from('wOF2fake-font-bytes'));
        writeFileSync(join(dir, 'ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-400-normal.woff2'), '<!DOCTYPE html>');
        const log = recordingLogger();

        const css = loadFontCss(dir, log);

        expect(css).toContain("font-family:'Manrope'");
        expect(css).toContain(`base64,${Buffer.from('wOF2fake-font-bytes').toString('base64')}`);
        expect(css).not.toContain("@font-face{font-family:'IBM Plex Sans Arabic'");
        expect(log.events).toEqual(['font_invalid', 'font_missing']);
    });

    it('logs a missing file and still sets the base font stack', () => {
        const log = recordingLogger();

        const css = loadFontCss(join(tmpdir(), 'no-such-fonts-dir'), log);

        expect(log.events).toEqual(['font_missing', 'font_missing', 'font_missing']);
        expect(css).toBe("html{font-family:'Manrope','IBM Plex Sans Arabic','Noto Sans Arabic',sans-serif;}");
    });
});
