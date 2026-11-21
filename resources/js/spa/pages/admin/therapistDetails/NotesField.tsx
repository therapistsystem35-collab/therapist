import { Field } from '@/components/common/Field';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';

/** An optional note of up to 500 characters with its running count, like the notes of Filament's subscription and quota modals. */
export function NotesField({ id, label, placeholder, value, error, onChange }: {
  id: string;
  label: string;
  placeholder: string;
  value: string;
  error?: string;
  onChange: (value: string) => void;
}) {
  return (
    <Field id={id} label={label} optional error={error} hint={t('admin.therapist_details.notes_count', { count: value.length })}>
      <Textarea rows={3} maxLength={500} invalid={error !== undefined} placeholder={placeholder} value={value} onChange={(event) => onChange(event.target.value)} />
    </Field>
  );
}
