import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';

const MAX_LENGTH = 5000;

/** Clinical free text on the health profile. The case brief reads it too. */
export function SleepPatternCard({ patientId, saved }: { patientId: string; saved: string | null }) {
  const client = useQueryClient();
  const [draft, setDraft] = useState<string | null>(null);
  const [error, setError] = useState('');
  const value = draft ?? saved ?? '';
  const save = useMutation({
    mutationFn: async () => api.put(`/physio/patients/${encodeURIComponent(patientId)}/sleep-pattern`, { sleepPatternForm: value }),
    onSuccess: async () => {
      setError('');
      toast({ title: t('physio.sleep_pattern.saved'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.medicalHistory(patientId) });
      setDraft(null);
    },
    onError: (reason) => {
      setError(axiosFieldErrors(reason).sleepPatternForm ?? axiosMessage(reason));
    },
  });

  return (
    <Card
      title={t('physio.sleep_pattern.title')}
      actions={(
        <Button variant="primary" type="button" disabled={save.isPending || draft === null} busy={save.isPending} onClick={() => save.mutate()}>{t('physio.sleep_pattern.save')}</Button>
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
      <FormFieldError field="sleepPatternForm" error={error} />
    </Card>
  );
}
