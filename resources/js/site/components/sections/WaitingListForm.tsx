import { useState } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { FormModal } from '@/components/common/modal/FormModal';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { api } from '@/lib/api/client';
import { axiosFieldErrors, axiosMessage } from '@/lib/api/errors';
import { useT } from '@/lib/i18n/I18nProvider';
import type { PhoneCountryOption } from '@/lib/phone';

export interface WaitingListLimits {
  fullName: number;
  phone: number;
  email: number;
}

type Values = { full_name: string; phone: string; email: string };

const EMPTY: Values = { full_name: '', phone: '', email: '' };

/**
 * The waiting-list dialog (public/partials/waiting-list-section), Pattern A: always mounted,
 * posts JSON to `action` (route('waiting-list.store')), keeps the dialog open on 422 with the
 * server's messages under each field, and shows the confirmation in place on success.
 * Copy is `marketing.waitlist.*`; the page loads the `marketing` group.
 */
export function WaitingListForm({
  open,
  onClose,
  action,
  limits,
  phoneOptions,
}: {
  open: boolean;
  onClose: () => void;
  action: string;
  limits: WaitingListLimits;
  phoneOptions: PhoneCountryOption[];
}) {
  const { t } = useT();
  const [values, setValues] = useState<Values>(EMPTY);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [failure, setFailure] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [confirmedName, setConfirmedName] = useState<string | null>(null);

  const set = (field: keyof Values) => (value: string) => setValues((current) => ({ ...current, [field]: value }));

  const close = () => {
    onClose();
    if (confirmedName !== null) {
      setValues(EMPTY);
      setConfirmedName(null);
    }
  };

  const submit = async () => {
    setSubmitting(true);
    setFailure('');
    setErrors({});

    try {
      await api.post(action, { ...values, email: values.email.trim() === '' ? null : values.email }, { baseURL: '' });
      setConfirmedName(values.full_name.trim().split(/\s+/)[0] ?? '');
    } catch (error) {
      const fieldErrors = axiosFieldErrors(error);
      setErrors(fieldErrors);
      if (Object.keys(fieldErrors).length === 0) {
        setFailure(axiosMessage(error) || t('marketing.waitlist.failure_message'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const confirmed = confirmedName !== null;

  return (
    <FormModal
      dialogId="waiting-list-dialog"
      open={open}
      onClose={close}
      title={t('marketing.waitlist.modal_heading')}
      subtitle={t('marketing.waitlist.launch_copy')}
      submitLabel={confirmed ? undefined : t('marketing.waitlist.join_cta')}
      busyLabel={t('marketing.waitlist.submitting')}
      busy={submitting}
      onSubmit={() => void submit()}
    >
      {confirmed ? (
        <div className="grid gap-4" role="status">
          <Alert tone="success" title={confirmedName === '' ? t('marketing.waitlist.success_headline') : t('marketing.waitlist.success_headline_named', { name: confirmedName })}>
            {t('marketing.waitlist.confirmed_copy')}
          </Alert>
          <div className="flex justify-end">
            <Button onClick={close}>{t('marketing.waitlist.got_it')}</Button>
          </div>
        </div>
      ) : (
        <div className="grid gap-4">
          {failure !== '' ? <Alert tone="danger">{failure}</Alert> : null}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="waiting-list-full-name" label={t('marketing.waitlist.full_name_label')} required error={errors.full_name}>
              <Input
                name="full_name"
                autoComplete="name"
                minLength={2}
                maxLength={limits.fullName}
                required
                value={values.full_name}
                onChange={(event) => set('full_name')(event.target.value)}
              />
            </Field>
            <Field id="waiting-list-phone" label={t('marketing.waitlist.phone_label')} required error={errors.phone}>
              <PhoneCountryInput
                id="waiting-list-phone"
                name="phone"
                options={phoneOptions}
                value={values.phone}
                onChange={set('phone')}
                placeholder={t('marketing.waitlist.phone_default_placeholder')}
                lebaneseDigitsError={t('marketing.waitlist.lebanese_digits_error')}
              />
            </Field>
            <Field id="waiting-list-email" label={t('marketing.waitlist.email_label')} hint={t('marketing.waitlist.optional_label')} error={errors.email} full>
              <Input
                type="email"
                name="email"
                autoComplete="email"
                maxLength={limits.email}
                value={values.email}
                onChange={(event) => set('email')(event.target.value)}
              />
            </Field>
          </div>
        </div>
      )}
    </FormModal>
  );
}
