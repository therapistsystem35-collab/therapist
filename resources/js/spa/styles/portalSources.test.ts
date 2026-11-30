import { describe, expect, it } from 'vitest';
import { parse } from '@babel/parser';

/**
 * Each portal sheet lists `@source not '../<dir>';` for SPA folders that portal never imports. This recomputes the
 * portal's import closure (main.tsx, its shell, the lazy routes of the panels its host serves) and fails when a
 * closure file sits in an excluded folder, because its classes would silently vanish from that sheet.
 * Sources are read through Vite globs (keys are '/resources/js/spa/...'), so no node typings are needed.
 */
const SPA = '/resources/js/spa';
const STYLES = SPA + '/styles';
const sources = import.meta.glob('/resources/js/spa/**/*.{ts,tsx,js}', { query: '?raw', import: 'default', eager: true }) as Record<string, string>;
// Vitest stubs every .css import (even ?raw) to an empty string, so the six sheets are read from disk instead.
// The module name sits in a variable so tsc does not need node typings for it.
const nodeFs = 'node:fs';
const { readFileSync } = (await import(/* @vite-ignore */ nodeFs)) as { readFileSync: (url: URL, encoding: string) => string };
const sheetOf = (portal: string): string => readFileSync(new URL(`./${portal}.css`, import.meta.url), 'utf8');
const EXT = ['', '.tsx', '.ts', '.js', '/index.tsx', '/index.ts'];

const normalize = (p: string): string => {
  const out: string[] = [];
  for (const part of p.split('/')) {
    if (part === '..') out.pop();
    else if (part && part !== '.') out.push(part);
  }
  return '/' + out.join('/');
};
const dirname = (p: string) => p.slice(0, p.lastIndexOf('/'));

type Portal = 'admin' | 'physio' | 'patient' | 'auth' | 'booking' | 'public';
type Group = Portal | 'dev' | 'shared';
const SHELL: Record<'admin' | 'physio' | 'patient' | 'auth', string> = {
  admin: SPA + '/shells/AdminShell.tsx',
  physio: SPA + '/shells/PhysioShell.tsx',
  patient: SPA + '/shells/PatientShell.tsx',
  auth: SPA + '/shells/AuthLayout.tsx',
};
// Auth, booking and public share one document host (no panel), but the server links a different sheet to each, and no client
// route leads from one of them to another (their links are plain <a href> or stay inside the group), so each closure is its own.
const HOSTS: Record<Portal, { shell: keyof typeof SHELL; lazy: readonly Group[] }> = {
  admin: { shell: 'admin', lazy: ['admin'] },
  physio: { shell: 'physio', lazy: ['physio'] },
  patient: { shell: 'patient', lazy: ['patient'] },
  auth: { shell: 'auth', lazy: ['auth'] },
  booking: { shell: 'auth', lazy: ['booking'] },
  public: { shell: 'auth', lazy: ['public'] },
};

// Only spa files can sit in an excluded spa folder, so aliases that point outside spa (@site/, @mail/, ...) are leaves.
const resolveSpec = (from: string, spec: string): string | null => {
  let base: string | null = null;
  if (spec.startsWith('@/')) base = SPA + '/' + spec.slice(2);
  else if (spec.startsWith('.')) base = normalize(dirname(from) + '/' + spec);
  if (!base) return null;
  base = base.replace(/\?.*$/, '');
  for (const ext of EXT) if (base + ext in sources) return base + ext;
  return null;
};

type Deps = { stat: string[]; dyn: { file: string; pos: number }[] };
const cache = new Map<string, Deps>();

const depsOf = (file: string): Deps => {
  const hit = cache.get(file);
  if (hit) return hit;
  const out: Deps = { stat: [], dyn: [] };
  cache.set(file, out);
  if (!/\.(tsx?|jsx?)$/.test(file)) return out;
  const ast = parse(sources[file] ?? '', { sourceType: 'module', plugins: ['typescript', 'jsx'], errorRecovery: true });
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const walk = (n: any): void => {
    if (!n || typeof n.type !== 'string') return;
    const reexport = n.type === 'ExportNamedDeclaration' || n.type === 'ExportAllDeclaration';
    if ((n.type === 'ImportDeclaration' || reexport) && n.source) {
      // `import type` / `export type`, or `{ type A, type B }` only: erased at build time.
      const specs = n.specifiers ?? [];
      // eslint-disable-next-line @typescript-eslint/no-explicit-any
      const typeOnly = n[reexport ? 'exportKind' : 'importKind'] === 'type' || (specs.length > 0 && specs.every((x: any) => x.importKind === 'type' || x.exportKind === 'type'));
      const r = typeOnly ? null : resolveSpec(file, n.source.value);
      if (r) out.stat.push(r);
    }
    if (n.type === 'CallExpression' && n.callee.type === 'Import' && n.arguments[0]?.type === 'StringLiteral') {
      const r = resolveSpec(file, n.arguments[0].value);
      if (r) out.dyn.push({ file: r, pos: n.start });
    }
    for (const k in n) {
      if (k === 'loc') continue;
      const c = n[k];
      if (Array.isArray(c)) c.forEach(walk);
      else if (c && typeof c.type === 'string') walk(c);
    }
  };
  walk(ast.program);
  return out;
};

// Router: each lazy import belongs to the portal whose route path it sits under.
const ROUTER = SPA + '/router.tsx';
const routerCode = sources[ROUTER];
const groupOfLine: Group[] = [];
let current: Group = 'shared';
routerCode.split('\n').forEach((l: string, i: number) => {
  if (/path: '\/admin-dashboard'/.test(l)) current = 'admin';
  else if (/path: '\/physio-dashboard'/.test(l)) current = 'physio';
  else if (/path: '\/patient-dashboard'/.test(l)) current = 'patient';
  else if (/path: '\/_components'/.test(l)) current = 'dev';
  else if (/path: '\/(login|forgot-password|verify-reset-otp|reset-password|two-factor-challenge|activate|user\/confirm-password|email\/verify)/.test(l)) current = 'auth';
  else if (/path: '\/(book\/|booking\/)/.test(l)) current = 'booking';
  else if (/path: '\/(map|contact|e)\//.test(l)) current = 'public';
  groupOfLine[i] = current;
});
const lazy: Record<Group, string[]> = { admin: [], physio: [], patient: [], auth: [], booking: [], public: [], dev: [], shared: [] };
for (const d of depsOf(ROUTER).dyn) lazy[groupOfLine[routerCode.slice(0, d.pos).split('\n').length - 1]].push(d.file);
const shellFiles = new Set(Object.values(SHELL));
const routerStatic = depsOf(ROUTER).stat.filter((f) => !shellFiles.has(f));

// PanelShell names all three shells in dynamic imports, but a document loads only its own (main.tsx preloads it), so its edges are skipped like the router's.
const PANEL_SHELL = SPA + '/shells/PanelShell.tsx';

const closureOf = (portal: Portal): Set<string> => {
  const h = HOSTS[portal];
  const stack = [SPA + '/main.tsx', ...routerStatic, SHELL[h.shell], ...h.lazy.flatMap((g) => lazy[g])];
  const seen = new Set<string>();
  while (stack.length) {
    const f = stack.pop()!;
    if (seen.has(f)) continue;
    seen.add(f);
    if (f === ROUTER || f === PANEL_SHELL) continue; // router and panel-shell edges are route-specific, handled above
    const d = depsOf(f);
    stack.push(...d.stat, ...d.dyn.map((x) => x.file));
  }
  return seen;
};

// A `@source not '../<path>';` line names a folder, or one file when it ends in an extension.
const isFile = (rel: string): boolean => /\.(tsx?|js)$/.test(rel);
const excludedDirs = (portal: Portal): { rel: string; abs: string }[] => {
  const css = sheetOf(portal);
  const dirs: { rel: string; abs: string }[] = [];
  for (const line of css.split('\n')) {
    const m = /^@source not '\.\.\/([^']+)';/.exec(line);
    if (!m || m[1].startsWith('../') || /[*{}]/.test(m[1])) continue;
    dirs.push({ rel: m[1], abs: normalize(`${STYLES}/../${m[1]}`) });
  }
  return dirs;
};
const covers = (dir: { rel: string; abs: string }, file: string): boolean => (isFile(dir.rel) ? file === dir.abs : file.startsWith(dir.abs + '/'));

const PORTALS = Object.keys(HOSTS) as Portal[];
const closures = Object.fromEntries(PORTALS.map((p) => [p, closureOf(p)])) as Record<Portal, Set<string>>;
const rel = (f: string) => f.slice(1);

describe('per-portal @source not exclusions', () => {
  it.each(PORTALS)('%s: no imported file sits in an excluded folder', (portal) => {
    const problems: string[] = [];
    for (const file of closures[portal]) {
      for (const dir of excludedDirs(portal)) {
        if (covers(dir, file)) {
          problems.push(`${portal}: ${rel(file)} is imported but sits in excluded folder '../${dir.rel}' - remove that \`@source not\` line from ${portal}.css (or move the file) - otherwise its classes are missing from the ${portal} sheet`);
        }
      }
    }
    expect(problems).toEqual([]);
  });

  it.each(PORTALS)('%s: every excluded folder exists', (portal) => {
    const stale = excludedDirs(portal).filter((d) => !Object.keys(sources).some((k) => covers(d, k))).map((d) => `${portal}.css excludes '../${d.rel}' which does not exist - delete the line`);
    expect(stale).toEqual([]);
  });

  // Auth, booking and public each carry only their own utilities: every source file their host does not import is excluded
  // here, so its classes do not land in this sheet for nothing (CSS bytes, not looks). The test lists what to add.
  const SPLIT: Portal[] = ['auth', 'booking', 'public'];
  it.each(SPLIT)('%s: every source file outside its closure is excluded', (portal) => {
    const missing: string[] = [];
    for (const file of Object.keys(sources)) {
      if (closures[portal].has(file) || /\.test\.|\/test\/|\/styles\//.test(file)) continue;
      if (!excludedDirs(portal).some((d) => covers(d, file))) {
        missing.push(`${portal}.css: add @source not '..${file.slice(SPA.length)}'; (the ${portal} host never imports it)`);
      }
    }
    expect(missing).toEqual([]);
  });

  it.each(PORTALS)('%s: closure is sane', (portal) => {
    const set = closures[portal];
    expect(set.has(SPA + '/main.tsx')).toBe(true);
    expect(set.has(SHELL[HOSTS[portal].shell])).toBe(true);
    // The size floor guards against an empty closure. Public is now its own closure (41 files, was 50+ shared with auth and
    // booking), so it gets a lower floor, and every portal must also hold each lazy page of its own group.
    expect(set.size).toBeGreaterThan(portal === 'public' ? 35 : 50);
    for (const group of HOSTS[portal].lazy) for (const file of lazy[group]) expect(set.has(file)).toBe(true);
  });
});

