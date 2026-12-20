import { afterEach, describe, expect, it } from 'vitest';
import { createTranslator } from '@/lib/i18n/translator';
import { setActiveTranslator } from '@/lib/i18n/t';
import { levelLabel, levelOptions } from './levelText';

const ar = createTranslator('ar', { physio: { exercises: { level_beginner: 'مبتدئ', level_expert: 'خبير' } } });

describe('levelText', () => {
  afterEach(() => setActiveTranslator(ar));

  it('maps a difficulty code to its translation and keeps an unknown one as sent', () => {
    setActiveTranslator(ar);

    expect(levelLabel('beginner', 'Beginner')).toBe('مبتدئ');
    expect(levelLabel('legacy', 'Legacy')).toBe('Legacy');
    expect(levelLabel(null, 'x')).toBe('x');
    expect(levelOptions([{ value: 'expert', label: 'Expert' }, { value: 'odd', label: 'Odd' }])).toEqual([{ value: 'expert', label: 'خبير' }, { value: 'odd', label: 'Odd' }]);
  });
});
