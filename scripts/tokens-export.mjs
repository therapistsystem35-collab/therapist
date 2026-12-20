#!/usr/bin/env node
/**
 * Mail clients have no CSS variables, so React Email templates (resources/js/mail) inline
 * literal values. This resolves the design tokens to resources/js/generated/tokens.json
 * (git-ignored) at build time: styles/*.css stays the only source.
 *
 * Only values that resolve to a literal are written (var() chains are followed; color-mix()
 * and calc() are left out, since mail clients cannot read them either).
 *
 * Run by `npm run build` (`npm run tokens:build`).
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const styles = resolve(root, 'resources/js/spa/styles');
const output = resolve(root, 'resources/js/generated/tokens.json');

function read(sheet) {
    return readFileSync(resolve(styles, `${sheet}.css`), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
}

/** Custom properties declared in the first block whose selector list contains `selector`. */
function declarations(css, selector) {
    const result = {};

    for (const match of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        const selectors = match[1].split(';').pop().split(',').map((part) => part.trim());
        if (!selectors.includes(selector)) {
            continue;
        }

        for (const declaration of match[2].matchAll(/(--[\w-]+)\s*:\s*([^;]+);/g)) {
            result[declaration[1]] = declaration[2].trim().replace(/\s+/g, ' ');
        }

        return result;
    }

    throw new Error(`No "${selector}" block found.`);
}

function resolveAll(values) {
    const resolved = {};

    const resolveOne = (name, seen = new Set()) => {
        const value = values[name];
        if (value === undefined || seen.has(name)) {
            return undefined;
        }
        seen.add(name);

        const reference = /^var\((--[\w-]+)\)$/.exec(value);
        if (reference) {
            return resolveOne(reference[1], seen);
        }

        return /color-mix\(|calc\(|var\(/.test(value) ? undefined : value;
    };

    for (const name of Object.keys(values).sort()) {
        const value = resolveOne(name);
        if (value !== undefined) {
            resolved[name.slice(2)] = value;
        }
    }

    return resolved;
}

const tokens = read('tokens');
const base = { ...declarations(read('palette'), ':root'), ...declarations(tokens, ':root') };
const theme = declarations(tokens, '@theme');

const portals = {
    admin: declarations(read('admin'), '[data-portal="admin"]'),
    physio: declarations(read('physio'), '[data-portal="physio"]'),
    // The panel's accent is the production #0EA5E9 (patient-tokens.css); mail keeps the deeper sky, since white button text must pass AA.
    patient: { ...declarations(read('patient-tokens'), '[data-portal="patient"]'), '--primary': 'var(--brand-patient)' },
    public: declarations(read('public'), "[data-portal='public']"),
    site: declarations(read('site'), "[data-portal='site']"),
};

const result = {
    base: resolveAll(base),
    font: { sans: theme['--font-sans'], radius: base['--radius'] },
    portals: Object.fromEntries(
        Object.entries(portals).map(([portal, values]) => [portal, resolveAll({ ...base, ...values })]),
    ),
};

mkdirSync(dirname(output), { recursive: true });
writeFileSync(output, `${JSON.stringify(result, null, 4)}\n`);
console.log(`Wrote ${output.slice(root.length + 1)}.`);
