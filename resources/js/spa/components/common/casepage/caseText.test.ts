import { describe, expect, it } from 'vitest';
import { firstSentence, hoistAlerts, isFilled, parseNotes, splitAliasList, splitMedication, splitParagraphs } from './caseText';
import type { NoteBlock, NoteBlockKind, NoteLabelSets, NoteLine } from './caseText';

const LABELS: NoteLabelSets = {
  precautions: splitAliasList('Precautions|Precaution|Contraindications|Contraindication|الاحتياطات|احتياطات|محاذير|تحذيرات|موانع الاستعمال|موانع'),
  red_flags: splitAliasList('Red flags|Red flag|علامات الخطر|العلامات الحمراء|علامات تحذيرية'),
  goals: splitAliasList('Goals|Goal|الأهداف|أهداف|الهدف'),
  plan: splitAliasList('Plan|Home programme|Home program|الخطة|خطة العلاج|البرنامج المنزلي|التمارين المنزلية'),
};
const EMPTY: NoteLabelSets = {
  precautions: [],
  red_flags: [],
  goals: [],
  plan: [],
};

const plain = (text: string): NoteLine => ({ head: null, text });
const paragraph = (...lines: NoteLine[]): NoteBlock => ({
  type: 'paragraph',
  lines,
});
const labelled = (kind: NoteBlockKind, label: string, ...lines: NoteLine[]): NoteBlock => ({
  type: 'labelled',
  kind,
  label,
  lines,
});
const parse = (text: string | null | undefined): NoteBlock[] => parseNotes(text, LABELS);

describe('parseNotes block body capitalisation', () => {
  it('upper-cases a lowercase first letter of a block body', () => {
    expect(parse('Precautions: avoid sustained flexion')).toEqual([labelled('precautions', 'Precautions', plain('Avoid sustained flexion'))]);
  });

  it('leaves Arabic, digits and already-capital bodies alone', () => {
    expect(parse('Goals: 3 sets daily')).toEqual([labelled('goals', 'Goals', plain('3 sets daily'))]);
    expect(parse('الأهداف: تحسين الحركة')).toEqual([labelled('goals', 'الأهداف', plain('تحسين الحركة'))]);
    expect(parse('Plan: Rest')).toEqual([labelled('plan', 'Plan', plain('Rest'))]);
  });

  it('upper-cases the body of a label found mid-line', () => {
    expect(parse('Pain is mild. Red flags: night pain')).toEqual([paragraph(plain('Pain is mild.')), labelled('red_flags', 'Red flags', plain('Night pain'))]);
  });
});

describe('parseNotes', () => {
  it('returns no blocks for empty input', () => {
    expect(parse('')).toEqual([]);
    expect(parse('   \n  ')).toEqual([]);
    expect(parse(null)).toEqual([]);
    expect(parse(undefined)).toEqual([]);
  });

  it('keeps a plain sentence as one paragraph', () => {
    expect(parse('Warm up first.')).toEqual([paragraph(plain('Warm up first.'))]);
  });

  it('keeps single line breaks inside one paragraph', () => {
    expect(parse('a\nb')).toEqual([paragraph(plain('a'), plain('b'))]);
  });

  it('splits paragraphs on blank lines, whitespace-only ones included', () => {
    expect(parse('a\n\nb')).toEqual([paragraph(plain('a')), paragraph(plain('b'))]);
    expect(parse('a\n  \n\nb')).toEqual([paragraph(plain('a')), paragraph(plain('b'))]);
  });

  it('reads a known label with its text', () => {
    expect(parse('Precautions: avoid deep flexion')).toEqual([labelled('precautions', 'Precautions', plain('Avoid deep flexion'))]);
  });

  it('matches labels case-insensitively and keeps the label as written', () => {
    expect(parse('RED FLAGS: none')).toEqual([labelled('red_flags', 'RED FLAGS', plain('None'))]);
  });

  it('runs a block over the following lines', () => {
    expect(parse('Goals:\nWalk 1 km\nStairs')).toEqual([labelled('goals', 'Goals', plain('Walk 1 km'), plain('Stairs'))]);
  });

  it('ends a block at a blank line', () => {
    expect(parse('Goals: walk\n\nSee next week.')).toEqual([labelled('goals', 'Goals', plain('Walk')), paragraph(plain('See next week.'))]);
  });

  it('ends a block at the next known label', () => {
    expect(parse('Precautions: no running\nRed flags: none\nPlan: HEP')).toEqual([
      labelled('precautions', 'Precautions', plain('No running')),
      labelled('red_flags', 'Red flags', plain('None')),
      labelled('plan', 'Plan', plain('HEP')),
    ]);
  });

  it('closes a paragraph at a known label and keeps following lines in the block', () => {
    expect(parse('Seen today.\nGoals: walk\nShort note')).toEqual([
      paragraph(plain('Seen today.')),
      labelled('goals', 'Goals', plain('Walk'), plain('Short note')),
    ]);
  });

  it('does not split a sentence that merely starts with a label word', () => {
    expect(parse('Red flags (night pain, weight loss) were screened and are negative.')).toEqual([
      paragraph(plain('Red flags (night pain, weight loss) were screened and are negative.')),
    ]);
  });

  it('does not split a label in the middle of a sentence', () => {
    expect(parse('Today we talked about all of his goals: sit longer')).toEqual([paragraph(plain('Today we talked about all of his goals: sit longer'))]);
  });

  it('never reads a time as a label', () => {
    expect(parse('Session at 10:30 went well')).toEqual([paragraph(plain('Session at 10:30 went well'))]);
    expect(parse('10:30 walk')).toEqual([paragraph(plain('10:30 walk'))]);
  });

  it('never reads a URL as a label', () => {
    expect(parse('https://example.org/x')).toEqual([paragraph(plain('https://example.org/x'))]);
  });

  it('gives an unknown short label a head, the rest stays text', () => {
    expect(parse('Link: https://example.org')).toEqual([paragraph({ head: 'Link:', text: ' https://example.org' })]);
  });

  it('needs whitespace or the end of the line after the colon', () => {
    expect(parse('Goals:walk')).toEqual([paragraph(plain('Goals:walk'))]);
  });

  it('opens a block from a label alone on its line', () => {
    expect(parse('Precautions:\nNo running')).toEqual([labelled('precautions', 'Precautions', plain('No running'))]);
  });

  it('reads Arabic precautions, red flags, plan and goals labels', () => {
    expect(parse('الاحتياطات: تجنب الجري')).toEqual([labelled('precautions', 'الاحتياطات', plain('تجنب الجري'))]);
    expect(parse('علامات الخطر: لا يوجد')).toEqual([labelled('red_flags', 'علامات الخطر', plain('لا يوجد'))]);
    expect(parse('الخطة: تمارين منزلية')).toEqual([labelled('plan', 'الخطة', plain('تمارين منزلية'))]);
    expect(parse('البرنامج المنزلي:\nتمرين ١')).toEqual([labelled('plan', 'البرنامج المنزلي', plain('تمرين ١'))]);
  });

  it('folds alef variants when matching', () => {
    expect(parse('الاهداف: المشي')).toEqual([labelled('goals', 'الاهداف', plain('المشي'))]);
  });

  it('gives a short label a head with its text', () => {
    expect(parse('Pain: 4/10')).toEqual([paragraph({ head: 'Pain:', text: ' 4/10' })]);
    expect(parse('Left knee range: full')).toEqual([paragraph({ head: 'Left knee range:', text: ' full' })]);
  });

  it('leaves a long prefix without a head', () => {
    expect(parse('One two three four five: x')).toEqual([paragraph(plain('One two three four five: x'))]);
  });

  it('reads the home programme labels', () => {
    expect(parse('Home programme: quads')).toEqual([labelled('plan', 'Home programme', plain('Quads'))]);
    expect(parse('home program: x')).toEqual([labelled('plan', 'home program', plain('X'))]);
  });

  it('draws no empty box for a known label without text', () => {
    expect(parse('Goals:\n\nNext')).toEqual([paragraph({ head: 'Goals:', text: '' }), paragraph(plain('Next'))]);
  });

  it('normalises Windows line endings', () => {
    expect(parse('Goals: a\r\nb')).toEqual([labelled('goals', 'Goals', plain('A'), plain('b'))]);
  });

  it('keeps indentation in the head', () => {
    expect(parse('  Pain: 4')).toEqual([paragraph({ head: '  Pain:', text: ' 4' })]);
  });

  it('treats known labels as plain heads when no labels are configured', () => {
    expect(parseNotes('Goals: x', EMPTY)).toEqual([paragraph({ head: 'Goals:', text: ' x' })]);
  });
});

describe('parseNotes sentence-start labels', () => {
  it('opens a block at a known label after a sentence end', () => {
    expect(parse('Checked today. Red flags: none')).toEqual([paragraph(plain('Checked today.')), labelled('red_flags', 'Red flags', plain('None'))]);
    expect(parse('He prefers short exercises. Goals: sit for two hours')).toEqual([
      paragraph(plain('He prefers short exercises.')),
      labelled('goals', 'Goals', plain('Sit for two hours')),
    ]);
  });

  it('keeps scanning the rest of the line', () => {
    expect(parse('A. Goals: x. Plan: y')).toEqual([paragraph(plain('A.')), labelled('goals', 'Goals', plain('X.')), labelled('plan', 'Plan', plain('Y'))]);
  });

  it('reads the demo note as precautions, a paragraph and goals', () => {
    const note =
      'Precautions: avoid sustained flexion and heavy lifting from the floor in the early phase, and stop any exercise that sends pain below the knee. Red flags (bladder or bowel change, saddle numbness, progressive leg weakness) were screened and are negative; the patient knows to call the clinic the same day if any appear.\n\nHe prefers short, practical home exercises that fit around a full working day and does not want long-term medication. Goals: sit for two hours without pain, return to cycling and five-a-side football, and manage flare-ups on his own.';
    expect(parse(note)).toEqual([
      labelled(
        'precautions',
        'Precautions',
        plain(
          'Avoid sustained flexion and heavy lifting from the floor in the early phase, and stop any exercise that sends pain below the knee. Red flags (bladder or bowel change, saddle numbness, progressive leg weakness) were screened and are negative; the patient knows to call the clinic the same day if any appear.',
        ),
      ),
      paragraph(plain('He prefers short, practical home exercises that fit around a full working day and does not want long-term medication.')),
      labelled('goals', 'Goals', plain('Sit for two hours without pain, return to cycling and five-a-side football, and manage flare-ups on his own.')),
    ]);
  });
});

describe('hoistAlerts', () => {
  it('puts red flags and precautions first, in source order, and keeps the rest in order', () => {
    const { alerts, rest } = hoistAlerts(parse('Seen.\n\nGoals: x\n\nRed flags: none\n\nPrecautions: y'));
    expect(alerts.map((block) => (block.type === 'labelled' ? block.kind : block.type))).toEqual(['red_flags', 'precautions']);
    expect(rest.map((block) => (block.type === 'labelled' ? block.kind : block.type))).toEqual(['paragraph', 'goals']);
  });
});

describe('firstSentence', () => {
  it('cuts at the first sentence end', () => {
    expect(firstSentence('Back to sport. Review in 6 weeks.')).toBe('Back to sport.');
    expect(firstSentence('عاد إلى الرياضة. مراجعة بعد ٦ أسابيع.')).toBe('عاد إلى الرياضة.');
    expect(firstSentence('هل تحسن؟ نعم')).toBe('هل تحسن؟');
    expect(firstSentence('Pain 2.5 now. Ok')).toBe('Pain 2.5 now.');
  });

  it('returns the whole line without a sentence end, the first non-blank line, or nothing', () => {
    expect(firstSentence('Back to sport')).toBe('Back to sport');
    expect(firstSentence('\n\nLine one\nLine two.')).toBe('Line one');
    expect(firstSentence('')).toBe('');
  });
});

describe('splitMedication', () => {
  it('splits on line breaks and semicolons only', () => {
    expect(splitMedication('Ibuprofen 400mg')).toEqual(['Ibuprofen 400mg']);
    expect(splitMedication('A; B')).toEqual(['A', 'B']);
    expect(splitMedication('A\nB\n\nC')).toEqual(['A', 'B', 'C']);
    expect(splitMedication('أ؛ ب')).toEqual(['أ', 'ب']);
    expect(splitMedication('A;')).toEqual(['A']);
    expect(splitMedication('  ')).toEqual([]);
    expect(splitMedication('A, B')).toEqual(['A, B']);
  });
});

describe('splitAliasList', () => {
  it('splits on pipes, trims and drops empties', () => {
    expect(splitAliasList('Plan| Home programme ||')).toEqual(['Plan', 'Home programme']);
  });
});

describe('splitParagraphs', () => {
  it('splits on blank lines and keeps single breaks', () => {
    expect(splitParagraphs('a\nb\n\n\nc\n')).toEqual(['a\nb', 'c']);
  });
});

describe('isFilled', () => {
  it('is false for null, undefined and whitespace', () => {
    expect(isFilled(null)).toBe(false);
    expect(isFilled(undefined)).toBe(false);
    expect(isFilled('  ')).toBe(false);
    expect(isFilled(' x ')).toBe(true);
  });
});
