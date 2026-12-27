import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/*
 * Every admin button is the shared kit (Button, ButtonLink, IconButton, FilterChips, …), drawn as the kit draws it.
 * This guard fails when an admin page adds a raw button element, hands the kit a face override, or restyles a kit button
 * from outside (a CSS rule or a `[&>button]` / `[&_[data-slot=button]]` class).
 *
 * WhatsApp Messages is frozen (CLAUDE.md): it keeps its own controls until it is asked for by name.
 * The raw buttons left are not buttons to the eye: a sortable column header and a lead name that opens its drawer.
 * A new one must be added here on purpose.
 *
 * Stat cards: every summary tile is AdminStatCard inside StatGrid, clickable filter cards included (`onClick` + `pressed`).
 * A page never draws its own tile or uses another StatCard variant.
 */
const ROOT = join(__dirname);
const FROZEN = ['whatsapp-messages/', 'WhatsAppMessage'];
/** The Leads table is its own markup (leads.css); it moves to DataTable when the Leads page is asked for. */
const TABLES_ALLOWED = ['leads/LeadsTable.tsx: raw <table>'];
const RAW_BUTTONS_ALLOWED: Record<string, number> = {
  'leads/LeadsTable.tsx': 2,
};

function files(dir: string, ext: RegExp): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) return files(path, ext);
    return ext.test(name) && !/\.test\.tsx?$/.test(name) ? [path] : [];
  });
}

/** A selector list split on its top-level commas only, so `:is(button, a)` stays one selector. */
function topLevel(list: string): string[] {
  const parts: string[] = [];
  let depth = 0;
  let start = 0;
  for (let index = 0; index < list.length; index += 1) {
    const char = list[index];
    if (char === '(') depth += 1;
    else if (char === ')') depth -= 1;
    else if (char === ',' && depth === 0) {
      parts.push(list.slice(start, index).trim());
      start = index + 1;
    }
  }
  parts.push(list.slice(start).trim());
  return parts;
}

/** The JSX opening tag that starts at `index`, braces and arrow functions included. */
function openingTag(text: string, index: number): string {
  let depth = 0;
  for (let cursor = index + 1; cursor < text.length; cursor += 1) {
    const char = text[cursor];
    if (char === '{') depth += 1;
    else if (char === '}') depth -= 1;
    else if (depth === 0 && char === '>') return text.slice(index, cursor + 1);
  }
  return text.slice(index);
}

const rel = (path: string) => relative(ROOT, path).replaceAll('\\', '/');
const frozen = (path: string) => FROZEN.some((part) => rel(path).includes(part));
const source = files(ROOT, /\.tsx?$/).filter((path) => !frozen(path));
const styles = files(ROOT, /\.css$/).filter((path) => !frozen(path));

// Built from parts, so the design-system guard (which reads this file too) does not see a raw button tag here.
const RAW_BUTTON = new RegExp(`<${'button'}\\b`, 'g');

describe('admin kit', () => {
  it('uses no raw button element outside the allowed clickable cards and headers', () => {
    const found: Record<string, number> = {};
    for (const path of source) {
      const count = (readFileSync(path, 'utf8').match(RAW_BUTTON) ?? []).length;
      if (count > 0) found[rel(path)] = count;
    }
    expect(found).toEqual(RAW_BUTTONS_ALLOWED);
  });

  it('never hands the kit button a face override or restyles it from a wrapper class', () => {
    const offenders = source.filter((path) => /faceClassName=|\[&[^\]]*button|data-slot=button\]/.test(readFileSync(path, 'utf8'))).map(rel);
    expect(offenders).toEqual([]);
  });

  it('has no CSS rule that paints a button, except ones that skip the kit button', () => {
    const offenders: string[] = [];
    for (const path of styles) {
      const css = readFileSync(path, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
      for (const match of css.matchAll(/([^{}]+)\{/g)) {
        for (const selector of topLevel(match[1])) {
          if (selector.startsWith('@')) continue;
          const targetsButton = /(^|[\s>+~(])button\b|data-slot="?button/.test(selector);
          const skipsKit = selector.includes(':not([data-slot="button"])');
          if (targetsButton && !skipsKit) offenders.push(`${rel(path)}: ${selector}`);
        }
      }
    }
    expect(offenders).toEqual([]);
  });

  it('draws every stat card with AdminStatCard, never its own tile or another StatCard variant', () => {
    const offenders = source
      .filter((path) => /<StatCard\b|PeopleSummary|PeopleFact/.test(readFileSync(path, 'utf8')))
      .map(rel);
    expect(offenders).toEqual([]);
  });

  it('draws every table with DataTable in the admin appearance; a raw <table> is only a screen-reader copy of a chart', () => {
    const offenders: string[] = [];
    for (const path of source) {
      const text = readFileSync(path, 'utf8');
      for (const match of text.matchAll(/<DataTable\b/g)) {
        if (!/appearance="admin"/.test(openingTag(text, match.index))) offenders.push(`${rel(path)}: DataTable without appearance="admin"`);
      }
      for (const match of text.matchAll(/<(table|Table)\b/g)) {
        if (!/className="sr-only"/.test(openingTag(text, match.index))) offenders.push(`${rel(path)}: raw <${match[1]}>`);
      }
    }
    expect(offenders).toEqual(TABLES_ALLOWED);
  });
});
