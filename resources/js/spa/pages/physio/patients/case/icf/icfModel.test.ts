import { describe, expect, it } from 'vitest';
import {
  addItems,
  addedSources,
  changeDirection,
  formFromChart,
  formSignature,
  matchItems,
  moveItem,
  newItem,
  qualifierText,
  qualifierTone,
  toPayload,
  unratedCount,
  type IcfItem,
} from './icfModel';

const item = (id: string, box: IcfItem['box'], text: string, qualifier: IcfItem['qualifier'] = null, extra: Partial<IcfItem> = {}): IcfItem => ({
  id,
  box,
  text,
  qualifier,
  polarity: null,
  code: '',
  source: null,
  ...extra,
});

describe('toPayload', () => {
  it('trims, drops empty items and keeps a qualifier and polarity only where the box takes them', () => {
    const payload = toPayload({
      chartDate: '2026-12-20',
      title: '  Initial ',
      notes: ' ',
      items: [
        item('a', 'health_condition', ' Right TKR ', 2, { polarity: 'barrier', code: ' M17.1 ', source: 'diagnose' }),
        item('b', 'activities', 'Stairs', 4, { polarity: 'facilitator' }),
        item('c', 'environmental', 'Walker', 3, { polarity: 'facilitator', code: 'e120' }),
        item('d', 'body', '   ', 1),
        item('e', 'personal', 'Motivated', 0),
      ],
    });

    expect(payload).toEqual({
      chart_date: '2026-12-20',
      title: 'Initial',
      notes: '',
      items: [
        { id: 'a', box: 'health_condition', text: 'Right TKR', qualifier: null, polarity: null, code: 'M17.1', source: 'diagnose' },
        { id: 'b', box: 'activities', text: 'Stairs', qualifier: 4, polarity: null, code: null, source: null },
        { id: 'c', box: 'environmental', text: 'Walker', qualifier: 3, polarity: 'facilitator', code: 'e120', source: null },
        { id: 'e', box: 'personal', text: 'Motivated', qualifier: null, polarity: null, code: null, source: null },
      ],
    });
  });

  it('reads a saved chart back to the same signature', () => {
    const chart = {
      id: 'x',
      chart_date: '2026-12-01',
      title: null,
      notes: 'Note',
      author_name: null,
      updated_at: null,
      items: [
        { id: 'a', box: 'body', text: 'Knee pain', qualifier: 2, polarity: null, code: 'b280', source: null },
        { id: 'b', box: 'mystery', text: 'Dropped', qualifier: null, polarity: null, code: null, source: null },
      ],
    };
    const form = formFromChart(chart);

    expect(form.items.map((one) => one.id)).toEqual(['a']);
    expect(formSignature(form)).toBe(formSignature({ ...form, title: '', notes: 'Note ' }));
    expect(formSignature(form)).not.toBe(formSignature({ ...form, items: [{ ...form.items[0]!, qualifier: 3 }] }));
  });
});

describe('item order', () => {
  const items = [item('a1', 'activities', 'A1'), item('b1', 'body', 'B1'), item('a2', 'activities', 'A2'), item('p1', 'personal', 'P1')];

  it('adds an item after the last one of its box, or at the end', () => {
    expect(addItems(items, [item('a3', 'activities', 'A3'), item('e1', 'environmental', 'E1')]).map((one) => one.id)).toEqual(['a1', 'b1', 'a2', 'a3', 'p1', 'e1']);
  });

  it('moves an item within its box only', () => {
    expect(moveItem(items, 'a2', -1).map((one) => one.id)).toEqual(['a2', 'b1', 'a1', 'p1']);
    expect(moveItem(items, 'a1', -1)).toBe(items);
    expect(moveItem(items, 'a2', 1)).toBe(items);
    expect(moveItem(items, 'nope', 1)).toBe(items);
  });

  it('starts an environmental item as a barrier', () => {
    expect(newItem('environmental', 'Stairs').polarity).toBe('barrier');
    expect(newItem('body').polarity).toBeNull();
    expect(newItem('body').id).not.toBe(newItem('body').id);
  });
});

describe('sources and qualifiers', () => {
  it('knows which case fields a box already holds', () => {
    const items = [item('a', 'participation', 'Teacher', null, { source: 'profession' }), item('b', 'body', 'Pain', null, { source: 'pain_map' })];
    expect([...addedSources(items, 'participation')]).toEqual(['profession']);
    expect(addedSources(items, 'activities').size).toBe(0);
  });

  it('writes and colours qualifiers', () => {
    expect(qualifierText(null, null)).toBeNull();
    expect(qualifierText(3, null)).toBe('3');
    expect(qualifierText(2, 'facilitator')).toBe('+2');
    expect(qualifierText(2, 'barrier')).toBe('−2');
    expect([0, 1, 2, 3, 4].map((q) => qualifierTone(q, null))).toEqual(['success', 'info', 'warning', 'danger', 'danger']);
    expect(qualifierTone(3, 'facilitator')).toBe('success');
    expect(qualifierTone(null, null)).toBe('neutral');
  });

  it('counts rated items still without a qualifier', () => {
    const items = [item('a', 'body', 'Pain'), item('b', 'body', 'Swelling', 1), item('c', 'body', '  '), item('d', 'personal', 'Calm')];
    expect(unratedCount(items, 'body')).toBe(1);
    expect(unratedCount(items, 'personal')).toBe(0);
  });
});

describe('matchItems', () => {
  it('pairs rated items by text, then by source, each earlier item once', () => {
    const first = [
      item('f1', 'activities', 'Climbing  Stairs', 4),
      item('f2', 'participation', 'Work as a teacher', 4, { source: 'profession' }),
      item('f3', 'environmental', 'Walker', 2, { polarity: 'facilitator' }),
      item('f4', 'health_condition', 'Right TKR'),
      item('f5', 'body', 'Knee pain', 3),
    ];
    const latest = [
      item('l1', 'health_condition', 'Right TKR'),
      item('l2', 'activities', 'climbing stairs', 1),
      item('l3', 'participation', 'Back at school part-time', 2, { source: 'profession' }),
      item('l4', 'environmental', 'Walker', 3, { polarity: 'facilitator' }),
      item('l5', 'body', 'Knee pain', 3),
      item('l6', 'body', 'Knee pain', 1),
      item('l7', 'activities', 'Knee pain', 2),
    ];

    expect(matchItems(first, latest).map(([from, to]) => `${from.id}>${to.id}`)).toEqual(['f1>l2', 'f2>l3', 'f3>l4', 'f5>l5']);
  });

  it('says whether a pair got better', () => {
    expect(changeDirection(item('a', 'body', 'x', 3), item('b', 'body', 'x', 1))).toBe('better');
    expect(changeDirection(item('a', 'body', 'x', 1), item('b', 'body', 'x', 2))).toBe('worse');
    expect(changeDirection(item('a', 'body', 'x', 2), item('b', 'body', 'x', 2))).toBe('same');
    expect(changeDirection(item('a', 'body', 'x', null), item('b', 'body', 'x', 2))).toBe('unknown');
    // A stronger facilitator is better.
    expect(changeDirection(item('a', 'environmental', 'x', 1, { polarity: 'facilitator' }), item('b', 'environmental', 'x', 3, { polarity: 'facilitator' }))).toBe('better');
    // A barrier that became a facilitator is better.
    expect(changeDirection(item('a', 'environmental', 'x', 2, { polarity: 'barrier' }), item('b', 'environmental', 'x', 1, { polarity: 'facilitator' }))).toBe('better');
  });
});
