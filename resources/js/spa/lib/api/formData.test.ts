// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import type { AxiosProgressEvent } from 'axios';
import { toFormData, uploadProgress } from './formData';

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

describe('uploadProgress', () => {
  const event = (loaded: number, total?: number) => ({ loaded, total, bytes: loaded, lengthComputable: total !== undefined }) as AxiosProgressEvent;

  it('reports the share of the body sent as a whole percent', () => {
    const seen: number[] = [];
    const config = uploadProgress((percent) => seen.push(percent));

    config.onUploadProgress?.(event(0, 300));
    config.onUploadProgress?.(event(100, 300));
    config.onUploadProgress?.(event(300, 300));

    expect(seen).toEqual([0, 33, 100]);
  });

  it('stays quiet when the size is unknown, and adds nothing without a callback', () => {
    const seen: number[] = [];
    uploadProgress((percent) => seen.push(percent)).onUploadProgress?.(event(50));

    expect(seen).toEqual([]);
    expect(uploadProgress()).toEqual({});
  });
});
