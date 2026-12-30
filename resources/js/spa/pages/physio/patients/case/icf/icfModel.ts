import type { IcfChartPayload, IcfChartRecord, IcfItemRecord, IcfSource } from '../../../../../lib/api/physio/caseIcf';

/**
 * The ICF chart editor's model: the six WHO boxes, items and their qualifiers, the form a chart is edited in, what
 * a save sends, which case fields are already in a box, and how two charts' items are matched for comparison.
 * Mirrors the server (App\Domains\Injuries\Support\IcfItems, IcfChartPrint).
 */

export const ICF_BOXES = ['health_condition', 'body', 'activities', 'participation', 'environmental', 'personal'] as const;
export type IcfBox = (typeof ICF_BOXES)[number];

/** The boxes whose items take a 0-4 qualifier. */
export const RATED_BOXES: readonly IcfBox[] = ['body', 'activities', 'participation', 'environmental'];

export const QUALIFIERS = [0, 1, 2, 3, 4] as const;
export type Qualifier = (typeof QUALIFIERS)[number];
export type Polarity = 'barrier' | 'facilitator';

export const MAX_ITEMS = 200;
export const MAX_TEXT = 500;
export const MAX_CODE = 16;

export interface IcfItem {
  id: string;
  box: IcfBox;
  text: string;
  qualifier: Qualifier | null;
  polarity: Polarity | null;
  code: string;
  /** The case field it was prefilled from; a label only. */
  source: string | null;
}

export interface ChartForm {
  chartDate: string;
  title: string;
  notes: string;
  items: IcfItem[];
}

export const isBox = (value: string): value is IcfBox => (ICF_BOXES as readonly string[]).includes(value);
export const isRated = (box: IcfBox): boolean => RATED_BOXES.includes(box);

const toQualifier = (value: number | null | undefined): Qualifier | null =>
  value !== null && value !== undefined && Number.isInteger(value) && value >= 0 && value <= 4 ? (value as Qualifier) : null;

const toPolarity = (value: string | null | undefined): Polarity | null => (value === 'barrier' || value === 'facilitator' ? value : null);

let counter = 0;
/** A new item id, unique within a chart (the server only checks it is distinct). */
export function newItemId(): string {
  counter += 1;
  const random = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
  return `i-${counter}-${random}`.slice(0, 64);
}

/** A new item of `box`: an environmental one starts as a barrier, the usual case. */
export function newItem(box: IcfBox, text = '', source: string | null = null): IcfItem {
  return { id: newItemId(), box, text, qualifier: null, polarity: box === 'environmental' ? 'barrier' : null, code: '', source };
}

export function newForm(chartDate: string): ChartForm {
  return { chartDate, title: '', notes: '', items: [] };
}

export function itemFromRecord(record: IcfItemRecord): IcfItem | null {
  if (!isBox(record.box)) return null;
  return {
    id: record.id,
    box: record.box,
    text: record.text,
    qualifier: isRated(record.box) ? toQualifier(record.qualifier) : null,
    polarity: record.box === 'environmental' ? toPolarity(record.polarity) : null,
    code: record.code ?? '',
    source: record.source,
  };
}

export function formFromChart(chart: IcfChartRecord): ChartForm {
  return {
    chartDate: chart.chart_date,
    title: chart.title ?? '',
    notes: chart.notes ?? '',
    items: chart.items.map(itemFromRecord).filter((item): item is IcfItem => item !== null),
  };
}

/** Everything a save would send, as one string: equal signatures mean nothing to save. */
export function formSignature(form: ChartForm): string {
  return JSON.stringify(toPayload(form));
}

/** What a save sends: trimmed text (an empty item is dropped), a qualifier and polarity only where the box takes them. */
export function toPayload(form: ChartForm): IcfChartPayload {
  return {
    chart_date: form.chartDate,
    title: form.title.trim(),
    notes: form.notes.trim(),
    items: form.items
      .map((item) => ({ ...item, text: item.text.trim(), code: item.code.trim() }))
      .filter((item) => item.text !== '')
      .map((item) => ({
        id: item.id,
        box: item.box,
        text: item.text.slice(0, MAX_TEXT),
        qualifier: isRated(item.box) ? item.qualifier : null,
        polarity: item.box === 'environmental' ? item.polarity : null,
        code: item.code === '' ? null : item.code.slice(0, MAX_CODE),
        source: item.source,
      })),
  };
}

export const itemsOf = (items: IcfItem[], box: IcfBox): IcfItem[] => items.filter((item) => item.box === box);

/** Adds items at the end of their box (after its last item), keeping the other boxes' order. */
export function addItems(items: IcfItem[], added: IcfItem[]): IcfItem[] {
  let next = [...items];
  for (const item of added) {
    let last = -1;
    next.forEach((other, index) => {
      if (other.box === item.box) last = index;
    });
    next = last === -1 ? [...next, item] : [...next.slice(0, last + 1), item, ...next.slice(last + 1)];
  }
  return next;
}

export const updateItem = (items: IcfItem[], id: string, patch: Partial<Omit<IcfItem, 'id' | 'box'>>): IcfItem[] =>
  items.map((item) => (item.id === id ? { ...item, ...patch } : item));

export const removeItem = (items: IcfItem[], id: string): IcfItem[] => items.filter((item) => item.id !== id);

/** Moves an item one place up (-1) or down (1) within its box; at an end of the box nothing moves. */
export function moveItem(items: IcfItem[], id: string, step: -1 | 1): IcfItem[] {
  const index = items.findIndex((item) => item.id === id);
  const item = items[index];
  if (item === undefined) return items;
  let target = index + step;
  while (target >= 0 && target < items.length && items[target]?.box !== item.box) target += step;
  if (target < 0 || target >= items.length) return items;
  const next = [...items];
  next[index] = next[target] as IcfItem;
  next[target] = item;
  return next;
}

/** The case fields that prefill `box`, in the server's order. */
export const sourcesOf = (sources: IcfSource[], box: IcfBox): IcfSource[] => sources.filter((source) => source.box === box);

/** The case fields already copied into `box` (an item there still carries the field's name). */
export function addedSources(items: IcfItem[], box: IcfBox): Set<string> {
  return new Set(itemsOf(items, box).map((item) => item.source).filter((source): source is string => source !== null));
}

/** A qualifier as the chart writes it: `3`, a facilitator `+3`, a barrier `−3`; null for none. */
export function qualifierText(qualifier: number | null, polarity: Polarity | null): string | null {
  if (qualifier === null) return null;
  if (polarity === 'facilitator') return `+${qualifier}`;
  if (polarity === 'barrier') return `−${qualifier}`;
  return String(qualifier);
}

export type QualifierTone = 'success' | 'info' | 'warning' | 'danger' | 'neutral';

/** The badge tone of a qualifier: a facilitator is always good; otherwise 0 is fine and 3-4 are severe. */
export function qualifierTone(qualifier: number | null, polarity: Polarity | null): QualifierTone {
  if (qualifier === null) return 'neutral';
  if (polarity === 'facilitator') return qualifier === 0 ? 'neutral' : 'success';
  if (qualifier === 0) return 'success';
  if (qualifier === 1) return 'info';
  if (qualifier === 2) return 'warning';
  return 'danger';
}

/** How many rated items of a box have no qualifier yet. */
export const unratedCount = (items: IcfItem[], box: IcfBox): number =>
  isRated(box) ? itemsOf(items, box).filter((item) => item.qualifier === null && item.text.trim() !== '').length : 0;

const normal = (text: string): string => text.trim().replace(/\s+/g, ' ').toLowerCase();

/**
 * Pairs [earlier item, later item] of the rated boxes, in the later chart's order: same box, then the same text
 * (case and spaces ignored), else the same prefill source. An earlier item pairs once.
 */
export function matchItems(earlier: IcfItem[], later: IcfItem[]): [IcfItem, IcfItem][] {
  const used = new Set<number>();
  const pairs: [IcfItem, IcfItem][] = [];
  const find = (item: IcfItem, same: (other: IcfItem) => boolean): number =>
    earlier.findIndex((other, index) => !used.has(index) && other.box === item.box && same(other));

  for (const item of later) {
    if (!isRated(item.box)) continue;
    let found = find(item, (other) => normal(other.text) === normal(item.text));
    if (found === -1 && item.source !== null) found = find(item, (other) => other.source === item.source);
    if (found !== -1) {
      used.add(found);
      pairs.push([earlier[found] as IcfItem, item]);
    }
  }
  return pairs;
}

/** Signed change of a qualifier pair, for colouring: below 0 is better (a smaller problem, or a bigger facilitator). */
export function changeDirection(from: IcfItem, to: IcfItem): 'better' | 'worse' | 'same' | 'unknown' {
  if (from.qualifier === null || to.qualifier === null) return 'unknown';
  const signed = (item: IcfItem): number => (item.polarity === 'facilitator' ? -(item.qualifier ?? 0) : item.qualifier ?? 0);
  const delta = signed(to) - signed(from);
  return delta < 0 ? 'better' : delta > 0 ? 'worse' : 'same';
}
