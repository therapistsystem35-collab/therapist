import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';
import { useSaveSleepPattern } from '@/lib/api/physio/patientProfile';

const MAX_LENGTH = 5000;

/** Clinical free text on the health profile. The case brief reads it too. The page keys the card by the saved text, so a save remounts it. */
export function SleepPatternCard({ patientId, saved }: { patientId: string; saved: string | null }) {
  const [draft, setDraft] = useState<string | null>(null);
  const value = draft ?? saved ?? '';
  const save = useSaveSleepPattern(patientId);

  return (
    <Card
      title={t('physio.sleep_pattern.title')}
      actions={(
        <Button variant="primary" type="button" disabled={save.isPending || draft === null} busy={save.isPending} onClick={() => save.mutate(value)}>{t('physio.sleep_pattern.save')}</Button>
      )}
    >
      <Textarea
        rows={3}
        maxLength={MAX_LENGTH}
        aria-label={t('physio.sleep_pattern.title')}
        placeholder={t('physio.sleep_pattern.placeholder')}
        value={value}
        onChange={(event) => setDraft(event.target.value)}
      />
      <FormFieldError field="sleepPatternForm" error={save.fieldErrors.sleepPatternForm ?? ''} />
    </Card>
  );
}
