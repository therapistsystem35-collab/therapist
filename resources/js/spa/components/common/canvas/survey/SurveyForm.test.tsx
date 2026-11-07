// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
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
