// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { ResizeManager } from 'survey-core';
import { guardResizeManagerDispose } from './resizeManagerGuard';
import { SurveyForm, type SurveySchema } from './SurveyForm';

const schema = (elements: Array<Record<string, unknown>>): SurveySchema => ({ pages: [{ name: 'page1', elements }] });

const pain = schema([
  { type: 'rating', name: 'pain', title: 'Pain today', rateMin: 0, rateMax: 10, rateCount: 3 },
  { type: 'text', name: 'notes', title: 'Notes' },
]);

const radios = (root: HTMLElement) => Array.from(root.querySelectorAll<HTMLInputElement>('input[type="radio"]'));

describe('SurveyForm', () => {
  it('shows a short scale as buttons, ignoring a stale rate count', async () => {
    const page = await renderPage(<SurveyForm schema={pain} />, { panel: null });

    await waitFor(() => hasText(page.root, 'Pain today'), 'the survey');
    expect(radios(page.root)).toHaveLength(11);
    expect(page.root.querySelector('[role="combobox"]')).toBeNull();
  });

  it('shows a wide scale as a dropdown', async () => {
    const page = await renderPage(<SurveyForm schema={schema([{ type: 'rating', name: 'range', title: 'Range of motion', rateMin: 0, rateMax: 180, rateStep: 5 }])} />, { panel: null });

    await waitFor(() => hasText(page.root, 'Range of motion'), 'the survey');
    expect(radios(page.root)).toHaveLength(0);
    expect(page.root.querySelector('[role="combobox"]')).not.toBeNull();
  });

  it('reports each answer with the full data', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<SurveyForm schema={pain} data={{ notes: 'Better' }} onChange={onChange} />, { panel: null });
    await waitFor(() => radios(page.root).length === 11, 'the scale');

    await act(async () => {
      radios(page.root)[7].click();
    });

    expect(onChange).toHaveBeenLastCalledWith({ notes: 'Better', pain: 7 });
  });

  it('shows the server errors on their questions', async () => {
    const page = await renderPage(<SurveyForm schema={pain} errors={{ pain: 'Pick a value between 0 and 10.', missing: 'Ignored' }} />, { panel: null });

    await waitFor(() => hasText(page.root, 'Pick a value between 0 and 10.'), 'the error');
    expect(hasText(page.root, 'Ignored')).toBe(false);
  });

  it('locks every answer when read only', async () => {
    const page = await renderPage(<SurveyForm schema={pain} data={{ pain: 4 }} readOnly />, { panel: null });

    await waitFor(() => radios(page.root).length === 11, 'the scale');
    expect(radios(page.root).every((input) => input.disabled || input.readOnly)).toBe(true);
    expect(radios(page.root)[4].checked).toBe(true);
  });
});

it('reads named matrix cells and focused comments at submit time with a legacy empty array', async () => {
  const reader = { current: null as (() => Record<string, unknown>) | null };
  const form = schema([
    { name: 'field_14', type: 'matrixdropdown', rows: ['neck', 'hip'], columns: [{ name: 'left', cellType: 'text', inputType: 'number' }] },
    { name: 'comment', type: 'comment' },
  ]);
  const page = await renderPage(<SurveyForm schema={form} data={{ field_14: [] }} readAnswers={reader} />, { panel: null });
  const input = await waitFor(() => page.root.querySelector<HTMLInputElement>('input[type=number]'), 'matrix cell');
  const comment = page.root.querySelector('textarea')!;
  for (const [control, value] of [[input, '0'], [comment, 'last answer']] as const) {
    await act(async () => {
      control.focus();
      Object.getOwnPropertyDescriptor(Object.getPrototypeOf(control), 'value')!.set!.call(control, value);
      control.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }
  expect(reader.current?.()).toEqual({ field_14: { neck: { left: 0 } }, comment: 'last answer' });
});

it.each([
  ['neck shoulder elbow wrist hip knee ankle', '°', 360],
  ['deltoid bicep tricep hamstring quadricep gastroc abd', '/5', 5],
] as const)('keeps both sides and saved zeroes in the %s grid', async (keys, unit, max) => {
  const rows = keys.split(' ').map((value) => ({ value, text: value }));
  const columns = ['left', 'right'].map((name) => ({ name, cellType: 'text', inputType: 'number', min: 0, max }));
  const form = schema([{ name: 'measurement', type: 'matrixdropdown', rows, columns }]);
  const data = { measurement: { [rows[0].value]: { left: 0, right: max } } };
  const page = await renderPage(<SurveyForm schema={form} data={data} readOnly />, { panel: null });
  await waitFor(() => page.root.querySelectorAll('.measurement-grid [data-grid-unit]').length === 14, 'paired readings');
  const inputs = Array.from(page.root.querySelectorAll<HTMLInputElement>('input[type=number]'));
  expect(inputs.map((input) => input.value).slice(0, 3)).toEqual(['0', String(max), '']);
  expect(inputs.every((input) => input.readOnly)).toBe(true);
  expect(page.root.querySelector('[data-grid-unit]')?.textContent).toBe(unit);
});

it('keeps decimal ROM and zero readings on their respective sides before blur', async () => {
  const rows = 'neck shoulder elbow wrist hip knee ankle'.split(' ').map((value) => ({ value, text: value }));
  const columns = ['left', 'right'].map((name) => ({ name, cellType: 'text', inputType: 'number', min: 0, max: 360 }));
  const form = schema([{ name: 'rom', type: 'matrixdropdown', rows, columns }]);
  const reader = { current: null as (() => Record<string, unknown>) | null };
  const page = await renderPage(<SurveyForm schema={form} data={{ rom: [] }} readAnswers={reader} />, { panel: null });
  await waitFor(() => page.root.querySelectorAll('[data-grid-unit]').length === 14, 'ROM cells');
  const inputs = page.root.querySelectorAll<HTMLInputElement>('input[type=number]');
  for (const [index, value] of ['0', '128.5'].entries()) {
    const input = inputs[index];
    await act(async () => {
      input.focus();
      Object.getOwnPropertyDescriptor(Object.getPrototypeOf(input), 'value')!.set!.call(input, value);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }
  expect(reader.current?.()).toEqual({ rom: { neck: { left: 0, right: 128.5 } } });
});

describe('SurveyForm: long-text resize handle', () => {
  it('lets a long-text resize handle be disposed twice (StrictMode unmounts the text area twice in development)', () => {
    guardResizeManagerDispose();
    const anchor = document.createElement('div');
    const manager = new ResizeManager(anchor, document.createElement('textarea'), 'vertical');

    manager.dispose();
    expect(() => manager.dispose()).not.toThrow();
  });
});
