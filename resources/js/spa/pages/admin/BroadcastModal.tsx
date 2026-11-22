import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Icon, XIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { SettingsSection } from '@/components/common/SettingsSection';
import {
  useBroadcastPlans,
  useBroadcastPreview,
  useBroadcastUsers,
  useSendBroadcast,
  type BroadcastAudience,
  type BroadcastUser,
} from '../../lib/api/admin/broadcast';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { t, tChoice } from '@/lib/i18n/t';

/**
 * Admin broadcast notification modal. Specific-user sends go out immediately. Every other audience opens the confirm modal first.
 */

type Audience = BroadcastAudience;

type SelectedUser = { id: string; name: string; role: string };

const AUDIENCES: { value: Audience; label: string }[] = [
  { value: 'all_users', get label() { return t('admin.broadcast_modal.all_users'); } },
  { value: 'all_therapists', get label() { return t('admin.broadcast_modal.all_therapists'); } },
  { value: 'therapists_by_plan', get label() { return t('admin.broadcast_modal.therapists_on_plan'); } },
  { value: 'all_patients', get label() { return t('admin.broadcast_modal.all_patients'); } },
  { value: 'specific_user', get label() { return t('admin.broadcast_modal.specific_user'); } },
];

type BroadcastFields = { audience: Audience; title: string; message: string; planId: string; selected: SelectedUser[] };

export type BroadcastForm = FormModalState<BroadcastFields, never>;

const EMPTY_ERRORS: Record<string, string> = {};

const suggestionMeta = (suggestion: BroadcastUser): string =>
  [suggestion.role, suggestion.phone_display !== '' ? suggestion.phone_display : suggestion.email].filter((part) => part !== null && part !== '').join(' · ');

const blankBroadcast = (): BroadcastFields => ({ audience: 'all_users', title: '', message: '', planId: '', selected: [] });

/** The broadcast form; the notifications page opens it with `openWith()`. */
export function useBroadcastForm(): BroadcastForm {
  return useFormModal(useSendBroadcast(), {
    empty: blankBroadcast,
    variables: ({ selected, ...fields }) => ({ ...fields, userIds: selected.map((user) => user.id) }),
  });
}

export function BroadcastModal({ form }: { form: BroadcastForm }) {
  const { fields, set } = form;
  const { audience, title, message, planId, selected } = fields;
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useDebouncedValue(search);
  const [localErrors, setLocalErrors] = useState<Record<string, string>>(EMPTY_ERRORS);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const plans = useBroadcastPlans(form.open);
  const userIds = selected.map((user) => user.id);
  const preview = useBroadcastPreview(audience, planId, userIds, form.open);
  const suggestions = useBroadcastUsers(debouncedSearch, userIds, form.open && audience === 'specific_user');
  // The local check runs before every send, so its messages replace the server's from an earlier one.
  const errors = Object.keys(localErrors).length > 0 ? localErrors : form.errors;

  const resetLocal = () => {
    setSearch('');
    setDebouncedSearch('');
    setLocalErrors(EMPTY_ERRORS);
    setConfirmOpen(false);
  };

  const sendNow = () => form.submitWith({ onSuccess: resetLocal, onError: () => setConfirmOpen(false) });

  const closeAll = () => {
    if (form.pending || confirmOpen) return;
    resetLocal();
    form.close();
  };

  const changeAudience = (next: Audience) => {
    setLocalErrors(EMPTY_ERRORS);
    if (next !== 'specific_user') {
      setSearch('');
      setDebouncedSearch('');
    }
    set({
      audience: next,
      ...(next !== 'specific_user' ? { selected: [] } : {}),
      ...(next !== 'therapists_by_plan' ? { planId: '' } : {}),
    });
  };

  const submit = () => {
    const next = { ...EMPTY_ERRORS };
    if (title.trim() === '') next.title = t('admin.broadcast_modal.enter_a_title');
    if (message.trim() === '') next.message = t('admin.broadcast_modal.enter_a_message');
    if (audience === 'specific_user' && selected.length === 0) next.user_ids = t('admin.broadcast_modal.select_at_least_one_user');
    if (audience === 'therapists_by_plan' && planId === '') next.plan_id = t('admin.broadcast_modal.select_a_subscription_plan');
    setLocalErrors(next);
    if (Object.keys(next).length > 0) return;
    if (audience === 'specific_user') {
      sendNow();
      return;
    }
    setConfirmOpen(true);
  };

  const count = preview.data ?? 0;
  const planName = plans.data?.find((plan) => plan.id === planId)?.name ?? null;
  const locked = form.pending || confirmOpen;

  return (
    <>
      <FormModal
        title={t('admin.broadcast_modal.broadcast_notification')}
        subtitle={t('admin.broadcast_modal.send_an_in_app_notification_to_the_selected')}
        dialogId="spa-broadcast"
        busyLabel={t('admin.broadcast_modal.sending')}
        submitLabel={audience === 'specific_user' ? t('admin.broadcast_modal.send_notification') : t('admin.broadcast_modal.review_send')}
        {...form.modal}
        locked={locked}
        busy={form.pending && audience === 'specific_user'}
        onClose={closeAll}
        onSubmit={submit}
      >
        <fieldset className="flex flex-col gap-4" disabled={locked}>
          <SettingsSection title={t('admin.broadcast_modal.audience')}>
            <div className="flex flex-col gap-3" aria-label={t('admin.broadcast_modal.broadcast_audience')}>
              <RadioGroup
                name="broadcast_audience"
                value={audience}
                options={AUDIENCES.map((option) => ({ value: option.value, label: option.label }))}
                onChange={(value) => changeAudience(value as Audience)}
              />
              {errors.audience !== undefined ? <Text>{errors.audience}</Text> : null}

              {audience === 'therapists_by_plan' && plans.isError && plans.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void plans.refetch()} retrying={plans.isFetching} />
              ) : audience === 'therapists_by_plan' ? (
                <Field id="spa-broadcast-plan" label={t('admin.broadcast_modal.subscription_plan')} required hint={t('admin.broadcast_modal.targets_active_therapists_whose_current_subscription_matches_the')} error={errors.plan_id}>
                  <Select id="spa-broadcast-plan" invalid={errors.plan_id !== undefined} value={planId} onChange={(event) => set({ planId: event.target.value })}>
                    <option value="">{t('admin.broadcast_modal.select_a_plan')}</option>
                    {(plans.data ?? []).map((plan) => (
                      <option key={plan.id} value={plan.id}>{plan.name}</option>
                    ))}
                  </Select>
                </Field>
              ) : null}

              {audience === 'all_patients' ? (
                <Text>{t('admin.broadcast_modal.guardians_who_also_have_a_patient_role_may')}</Text>
              ) : null}
            </div>
          </SettingsSection>

          {audience === 'specific_user' ? (
            <SettingsSection title={t('admin.broadcast_modal.specific_users')}>
              <div className="flex flex-col gap-3">
                {selected.length > 0 ? (
                  <ul className="flex flex-wrap gap-2" aria-label={t('admin.broadcast_modal.selected_users')}>
                    {selected.map((user) => (
                      <li key={user.id} className="flex items-center gap-2">
                        <Badge tone="neutral">{user.name} · {user.role}</Badge>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          iconOnly
                          aria-label={t('admin.broadcast_modal.remove_name', { name: user.name })}
                          icon={<Icon icon={XIcon} />}
                          onClick={() => set({ selected: selected.filter((item) => item.id !== user.id) })}
                        />
                      </li>
                    ))}
                  </ul>
                ) : null}
                <Field id="spa-broadcast-user-search" label={t('admin.broadcast_modal.search_by_name_or_phone')} required={selected.length === 0} error={errors.user_ids}>
                  <Combobox
                    id="spa-broadcast-user-search"
                    invalid={errors.user_ids !== undefined}
                    options={debouncedSearch.trim() === '' ? [] : (suggestions.data ?? [])}
                    getKey={(suggestion) => String(suggestion.id)}
                    value=""
                    onChange={(suggestion) => {
                      if (!selected.some((item) => item.id === suggestion.id)) {
                        set({ selected: [...selected, { id: suggestion.id, name: suggestion.name, role: suggestion.role }] });
                      }
                      setSearch('');
                      setDebouncedSearch('');
                    }}
                    onQueryChange={setSearch}
                    loading={suggestions.isFetching}
                    renderValue={(suggestion) => suggestion.name}
                    renderOption={(suggestion) => <ComboboxOption title={suggestion.name} meta={suggestionMeta(suggestion)} />}
                    placeholder={selected.length === 0 ? t('admin.broadcast_modal.add_a_recipient') : t('admin.broadcast_modal.add_another_recipient')}
                    searchPlaceholder={t('admin.broadcast_modal.search_placeholder')}
                    emptyText={search.trim() === '' ? t('admin.broadcast_modal.type_a_name_phone_or_email') : t('admin.broadcast_modal.no_users_match')}
                  />
                </Field>
                {suggestions.isError && suggestions.data === undefined ? (
                  <ErrorState size="compact" onRetry={() => void suggestions.refetch()} retrying={suggestions.isFetching} />
                ) : null}
              </div>
            </SettingsSection>
          ) : null}

          <SettingsSection title={t('admin.broadcast_modal.message')}>
            <div className="flex flex-col gap-3">
              <Field id="spa-broadcast-title" label={t('admin.broadcast_modal.title')} required error={errors.title}>
                <Input id="spa-broadcast-title" type="text" maxLength={200} invalid={errors.title !== undefined} placeholder={t('admin.broadcast_modal.title_placeholder')} value={title} onChange={(event) => set({ title: event.target.value })} />
              </Field>
              <Field id="spa-broadcast-message" label={t('admin.broadcast_modal.message')} required error={errors.message}>
                <Textarea id="spa-broadcast-message" rows={6} maxLength={5000} invalid={errors.message !== undefined} placeholder={t('admin.broadcast_modal.message_placeholder')} value={message} onChange={(event) => set({ message: event.target.value })} />
              </Field>
            </div>
          </SettingsSection>

          {preview.isError && preview.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void preview.refetch()} retrying={preview.isFetching} />
          ) : (
            <p aria-live="polite">{t('admin.broadcast_modal.recipients')}{' '}
              {audience === 'specific_user' && selected.length === 0
                ? t('admin.broadcast_modal.select_at_least_one_user_to_preview')
                : audience === 'therapists_by_plan' && planId === ''
                  ? t('admin.broadcast_modal.select_a_plan_to_preview')
                  : tChoice('admin.broadcast_modal.recipient_count', count)}
            </p>
          )}
        </fieldset>
      </FormModal>

      <ConfirmModal
        title={t('admin.broadcast_modal.send_broadcast')}
        subtitle={t('admin.broadcast_modal.this_cannot_be_undone_recipients_will_see_this')}
        dialogId="spa-broadcast-confirm"
        open={confirmOpen}
        locked={form.pending}
        onClose={() => {
          if (!form.pending) setConfirmOpen(false);
        }}
        onConfirm={sendNow}
        confirmLabel={t('admin.broadcast_modal.send_broadcast_2')}
        busy={form.pending}
        busyLabel={t('admin.broadcast_modal.sending')}
        confirmDisabled={form.pending}
        impact={<Text weight="medium">{t('admin.broadcast_modal.impact', { count: tChoice('admin.broadcast_modal.recipient_count', count) })}</Text>}
      >
        <Text>{t('admin.broadcast_modal.send')}<strong>{title.trim() !== '' ? title.trim() : t('admin.broadcast_modal.this_notification')}</strong>{t('admin.broadcast_modal.to')}{' '}
          {audience === 'therapists_by_plan' && planName !== null ? (
            <>
              <strong>{count}</strong> {tChoice('admin.broadcast_modal.therapist_noun', count)}{t('admin.broadcast_modal.on_the')}<strong>{planName}</strong>{t('admin.broadcast_modal.plan')}</>
          ) : (
            <>
              <strong>{count}</strong> {tChoice('admin.broadcast_modal.recipient_noun', count)}
            </>
          )}
          ?
        </Text>
      </ConfirmModal>
    </>
  );
}
