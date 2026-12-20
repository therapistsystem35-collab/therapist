/**
 * The form builder's question row. The physio template editor's TemplateFieldRow has this shape plus
 * fields the builder never edits (grid config); the builder is generic over the row so those survive
 * every edit, duplicate and move untouched.
 */
export type FormQuestion = {
  /** The saved id, or null for a row that was never saved. */
  id: number | null;
  /** Stable client key: React key, element ids, drag and drop. */
  uid: string;
  label: string;
  type: string;
  required: boolean;
  options: string[];
  scale_min: number;
  scale_max: number;
  scale_step: number;
  /** Deactivated: kept for its answers, left out of new fills. */
  archived?: boolean;
};

export type FormQuestionErrorKey = 'label' | 'type' | 'options' | 'scale_min' | 'scale_max' | 'scale_step';

/** A 422 bag split for the builder: the form-level messages and each question's, by row index. */
export type FormBuilderErrors = {
  title?: string;
  questions?: string;
  byIndex: Record<number, Partial<Record<FormQuestionErrorKey, string>>>;
};

export type FormBuilderTypes = {
  /** The question types a row may switch between (value, label). */
  options: { value: string; label: string }[];
  /** Types answered by picking from a list (dropdown, checkboxes). */
  choice: string[];
  /** Checkboxes: several answers at once. */
  multiChoice: string;
  scale: string;
  section: string;
  text: string;
  textarea: string;
  number: string;
  date: string;
  boolean: string;
};

/** Element ids, so the page can point a 422 or a new row's focus at the right control. */
export const formQuestionInputId = (uid: string, part: 'label' | 'type' | 'option' = 'label', index = 0) =>
  part === 'option' ? `fb-${uid}-option-${index}` : `fb-${uid}-${part}`;

/**
 * Splits a 422 bag keyed `<prefix>.<index>.<key>` (newTemplate_fields.2.label) into the builder's errors.
 * Keys it does not know stay with the page.
 */
export function splitQuestionErrors(bag: Record<string, string>, prefix: string): FormBuilderErrors['byIndex'] {
  const byIndex: FormBuilderErrors['byIndex'] = {};
  const pattern = new RegExp(`^${prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\.(\\d+)\\.(label|type|options|scale_min|scale_max|scale_step)$`);

  for (const [key, message] of Object.entries(bag)) {
    const match = pattern.exec(key);
    if (match === null) continue;
    const index = Number(match[1]);
    byIndex[index] = { ...byIndex[index], [match[2] as FormQuestionErrorKey]: message };
  }

  return byIndex;
}
