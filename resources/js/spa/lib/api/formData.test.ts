// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { toFormData } from './formData';

describe('toFormData', () => {
  it('writes nested objects and lists in bracket notation, booleans as 1 / 0', () => {
    const form = toFormData({
      intent: 'publish',
      data: { title: 'Knee', hide: true, faqs: [{ question: 'Why?', answer: 'Because' }], draft: false },
    });

    expect([...form.entries()]).toEqual([
      ['intent', 'publish'],
      ['data[title]', 'Knee'],
      ['data[hide]', '1'],
      ['data[faqs][0][question]', 'Why?'],
      ['data[faqs][0][answer]', 'Because'],
      ['data[draft]', '0'],
    ]);
  });

  it('keeps files as files and leaves out null and undefined', () => {
    const file = new File(['x'], 'scan.pdf');
    const form = toFormData({ uploadFile: file, documents: [file], uploadCategory: null, note: undefined, empty: '' });

    expect(form.get('uploadFile')).toBeInstanceOf(File);
    expect(form.get('documents[0]')).toBeInstanceOf(File);
    expect(form.has('uploadCategory')).toBe(false);
    expect(form.has('note')).toBe(false);
    expect(form.get('empty')).toBe('');
  });
});
