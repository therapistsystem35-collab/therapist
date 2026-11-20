/**
 * Pure text helpers for the case page: the notes parser (labelled blocks and "Short label:" heads),
 * paragraph and list splitting. Display only; the stored text is never rewritten. Every `head` and `text` is an exact substring of it,
 * except that a labelled block's first body letter is upper-cased.
 */

export type NoteBlockKind = 'precautions' | 'red_flags' | 'goals' | 'plan';
export type NoteLabelSets = Record<NoteBlockKind, readonly string[]>;
export type NoteBlockTitles = Record<'precautions' | 'red_flags' | 'goals', string>;
export type NoteLine = { head: string | null; text: string };
export type NoteBlock =
  | { type: 'paragraph'; lines: NoteLine[] }
  | {
      type: 'labelled';
      kind: NoteBlockKind;
      label: string;
      lines: NoteLine[];
    };

export type LabelledNoteBlock = Extract<NoteBlock, { type: 'labelled' }>;
export type AlertNoteBlock = LabelledNoteBlock & { kind: 'precautions' | 'red_flags' };

export const isAlertBlock = (block: NoteBlock): block is AlertNoteBlock => block.type === 'labelled' && (block.kind === 'red_flags' || block.kind === 'precautions');

const KINDS: readonly NoteBlockKind[] = ['precautions', 'red_flags', 'goals', 'plan'];
const LABEL_STOPPERS = /[.!?؟,،;؛()[\]"]/;
const MAX_LABEL_LENGTH = 40;
const MAX_LABEL_WORDS = 4;

/** The first character in upper case when it is a letter that has one; Arabic and digits come back unchanged. */
const capitaliseFirst = (text: string): string => {
  const first = String.fromCodePoint(text.codePointAt(0) ?? 0);

  return text === '' ? text : first.toLocaleUpperCase() + text.slice(first.length);
};

const normaliseEndings = (text: string): string => text.replace(/\r\n?/g, '\n');

/** Lower-cased, without Arabic diacritics and tatweel, alef variants folded, whitespace collapsed. */
export const normaliseLabel = (value: string): string =>
  value
    .replace(/[ً-ْـ]/g, '')
    .replace(/[أإآ]/g, 'ا')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase();

type Head = { colon: number; candidate: string };

/** A "Short label:" at the start of the line: 1 to 4 words, a colon, then whitespace or the end. */
const readHead = (line: string): Head | null => {
  const colon = line.indexOf(':');
  if (colon === -1) {
    return null;
  }
  const after = line.charAt(colon + 1);
  if (after !== '' && !/\s/.test(after)) {
    return null;
  }
  const candidate = line.slice(0, colon).trim();
  if (candidate === '' || candidate.length > MAX_LABEL_LENGTH || !/\p{L}/u.test(candidate) || LABEL_STOPPERS.test(candidate)) {
    return null;
  }
  if (candidate.split(/\s+/).length > MAX_LABEL_WORDS) {
    return null;
  }

  return { colon, candidate };
};

const kindOf = (candidate: string, sets: Record<NoteBlockKind, ReadonlySet<string>>): NoteBlockKind | null => {
  const normalised = normaliseLabel(candidate);

  return KINDS.find((kind) => sets[kind].has(normalised)) ?? null;
};

type Opening = { offset: number; colon: number; kind: NoteBlockKind; label: string };

/** Known labels in a line: at its start, or right after a sentence end (. ! ? ؟ ۔ plus whitespace); each needs its colon rule. */
const findOpenings = (line: string, sets: Record<NoteBlockKind, ReadonlySet<string>>): Opening[] => {
  const offsets = [0];
  for (const match of line.matchAll(/[.!?؟۔]\s+/g)) {
    offsets.push(match.index + match[0].length);
  }
  const openings: Opening[] = [];
  let floor = 0;
  for (const offset of offsets) {
    if (offset < floor) {
      continue;
    }
    const head = readHead(line.slice(offset));
    const kind = head === null ? null : kindOf(head.candidate, sets);
    if (head !== null && kind !== null) {
      openings.push({ offset, colon: offset + head.colon, kind, label: head.candidate });
      floor = offset + head.colon + 1;
    }
  }

  return openings;
};

const toLine = (line: string): NoteLine => {
  const head = readHead(line);

  return head === null ? { head: null, text: line } : { head: line.slice(0, head.colon + 1), text: line.slice(head.colon + 1) };
};

export function parseNotes(text: string | null | undefined, labels: NoteLabelSets): NoteBlock[] {
  if (text === null || text === undefined || text.trim() === '') {
    return [];
  }
  const sets = {
    precautions: new Set(labels.precautions.map(normaliseLabel)),
    red_flags: new Set(labels.red_flags.map(normaliseLabel)),
    goals: new Set(labels.goals.map(normaliseLabel)),
    plan: new Set(labels.plan.map(normaliseLabel)),
  };
  const lines = normaliseEndings(text).split('\n');
  const openings = lines.map((line) => (line.trim() === '' ? [] : findOpenings(line, sets)));
  const blocks: NoteBlock[] = [];
  let current: NoteBlock | null = null;

  for (const [index, line] of lines.entries()) {
    if (line.trim() === '') {
      current = null;
      continue;
    }
    const found = openings[index];
    const first = found[0];
    const before = first === undefined ? line : line.slice(0, first.offset).trimEnd();
    if (before.trim() !== '') {
      if (current === null) {
        current = { type: 'paragraph', lines: [] };
        blocks.push(current);
      }
      current.lines.push(toLine(before));
    }
    for (const [i, opening] of found.entries()) {
      const end = found[i + 1]?.offset ?? line.length;
      const raw = line.slice(opening.colon + 1, end);
      const body = i === found.length - 1 ? raw.trimStart() : raw.trim();
      const next = lines[index + 1];
      const nextOpens = next === undefined || next.trim() === '' || openings[index + 1][0]?.offset === 0;
      if (body === '' && (i < found.length - 1 || nextOpens)) {
        current = null;
        blocks.push({ type: 'paragraph', lines: [{ head: line.slice(opening.offset, opening.colon + 1), text: '' }] });
        continue;
      }
      current = { type: 'labelled', kind: opening.kind, label: opening.label, lines: body === '' ? [] : [{ head: null, text: capitaliseFirst(body) }] };
      blocks.push(current);
    }
  }

  return blocks;
}

/** Red flags and precautions first (source order), everything else after (source order). */
export function hoistAlerts(blocks: NoteBlock[]): {
  alerts: NoteBlock[];
  rest: NoteBlock[];
} {
  return {
    alerts: blocks.filter(isAlertBlock),
    rest: blocks.filter((block) => !isAlertBlock(block)),
  };
}

/** Paragraphs split on blank lines; single line breaks stay inside a paragraph. */
export function splitParagraphs(text: string): string[] {
  return normaliseEndings(text)
    .split(/\n(?:[^\S\n]*\n)+/)
    .map((part) => part.replace(/^\n+|\n+$/g, ''))
    .filter((part) => part.trim() !== '');
}

/** A pipe-separated lang value as a list. */
export function splitAliasList(value: string): string[] {
  return value
    .split('|')
    .map((item) => item.trim())
    .filter((item) => item !== '');
}

/** The first non-blank line up to and including its first sentence end; the whole line without one. */
export function firstSentence(text: string): string {
  const line = normaliseEndings(text)
    .split('\n')
    .map((item) => item.trim())
    .find((item) => item !== '');
  if (line === undefined) {
    return '';
  }
  const end = line.search(/[.!?؟۔](?=\s|$)/);

  return end === -1 ? line : line.slice(0, end + 1);
}

/** Medication items split on line breaks and semicolons (; ؛); commas are not separators. */
export function splitMedication(value: string): string[] {
  return value
    .split(/\n|;|؛/)
    .map((item) => item.trim())
    .filter((item) => item !== '');
}

export function isFilled(value: string | null | undefined): value is string {
  return value !== null && value !== undefined && value.trim() !== '';
}
