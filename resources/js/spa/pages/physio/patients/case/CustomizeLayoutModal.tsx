import { useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { RotateCcwIcon, Icon } from '@/components/common/icons';
import { FormModal } from '@/components/common/modal/FormModal';
import { PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SettingsSwitchRow } from '@/components/common/settings/SettingsRows';
import { useSaveCaseTabLayout } from '@/lib/api/physio/caseTabs';
import { t } from '@/lib/i18n/t';
import { ALWAYS_SHOWN_TAB } from './useCaseTab';

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);
const FORM_ID = 'customize-case-layout-form';

/**
 * Customize layout (the case header's More menu): one switch per case tab, all on by default. Switching one off hides
 * it from this therapist's tab rail on every case; Overview always shows. Saves on submit, closes once saved.
 */
export function CustomizeLayoutModal({
  open,
  onClose,
  tabs,
  hidden,
}: {
  open: boolean;
  onClose: () => void;
  /** Every case tab, in rail order, with its label. */
  tabs: ReadonlyArray<{ id: string; label: ReactNode }>;
  /** The tabs saved as switched off. */
  hidden: readonly string[];
}) {
  const save = useSaveCaseTabLayout();
  const [draft, setDraft] = useState<string[]>(() => [...hidden]);
  const [wasOpen, setWasOpen] = useState(open);
  // Each opening starts from what is saved.
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) setDraft([...hidden]);
  }

  const order = tabs.map((tab) => tab.id);
  const sorted = (keys: readonly string[]) => order.filter((id) => keys.includes(id));
  const dirty = sorted(draft).join(',') !== sorted(hidden).join(',');

  const toggle = (id: string, shown: boolean) => setDraft((current) => (shown ? current.filter((key) => key !== id) : [...current, id]));

  const submit = () => {
    if (!dirty) {
      onClose();
      return;
    }
    save.mutate(sorted(draft), { onSuccess: onClose });
  };

  return (
    <FormModal
      title={text('customize_layout')}
      subtitle={text('customize_layout_subtitle')}
      dialogId="customize-case-layout"
      size="narrow"
      frame="physio"
      mobileFullScreen
      submitLabel={text('save_changes')}
      busyLabel={text('saving')}
      formId={FORM_ID}
      busy={save.isPending}
      dirty={dirty}
      open={open}
      onClose={onClose}
    >
      <PhysioModalForm id={FORM_ID} pending={save.isPending} onSubmit={submit}>
        <ModalSection label={text('customize_layout_tabs')} labelId="customize-case-layout-tabs">
          <div className="grid gap-4">
            {tabs.map((tab) =>
              tab.id === ALWAYS_SHOWN_TAB ? (
                <SettingsSwitchRow key={tab.id} title={tab.label} description={text('customize_layout_always_shown')} checked disabled onChange={() => undefined} />
              ) : (
                <SettingsSwitchRow key={tab.id} title={tab.label} checked={!draft.includes(tab.id)} onChange={(shown) => toggle(tab.id, shown)} />
              ),
            )}
            <div className="flex">
              <Button variant="ghost" size="sm" type="button" icon={<Icon icon={RotateCcwIcon} />} disabled={draft.length === 0} onClick={() => setDraft([])}>
                {text('customize_layout_reset')}
              </Button>
            </div>
          </div>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
