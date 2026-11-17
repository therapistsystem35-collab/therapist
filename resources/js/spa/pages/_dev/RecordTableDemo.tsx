import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Input } from '@/components/common/Input';
import {
  RecordNotes,
  RecordTable,
  RecordTableActions,
  RecordTableButton,
  RecordTableCard,
  RecordTableCell,
  RecordTableEmpty,
  RecordTableField,
  RecordTableQuickAdd,
  RecordTableRow,
} from '@/components/common/RecordTable';
import { RowActions } from '@/components/common/RowActions';
import { HeartIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { t } from '@/lib/i18n/t';

/** Sample record (data, not copy). */
const SAMPLE = {
  name: 'Hypertension',
  since: '01 Mar 2019',
  notes: 'On medication since the first visit; checks blood pressure at home every morning and evening.',
};

/**
 * Showcase of the record table kit (pages/physio/patients/MedicalHistoryPage): RecordTableCard with the header
 * action, a filled table with outlined edit / delete squares and an inline add row with its counter, then the empty
 * table that keeps its headers, the empty row and the dashed quick add.
 */
export function RecordTableDemo() {
  const key = (name: string) => t(`physio.patients_medical_history_page.${name}`);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const columns = [
    { key: 'index', header: '#', width: 'index' as const },
    { key: 'name', header: key('condition_name'), width: '180' as const },
    { key: 'since', header: key('since'), width: '140' as const },
    { key: 'notes', header: key('notes') },
    { key: 'actions', header: '', width: 'actions' as const },
  ];
  const addButton = <Button variant="primary" size="record" icon={<Icon icon={PlusIcon} />} onClick={() => setAdding(true)}>{key('add_condition')}</Button>;

  return (
    <Stack gap="4">
      <RecordTableCard title={key('chronic_conditions')} action={adding ? null : addButton} footer={adding ? null : <RecordTableQuickAdd label={key('add_condition')} onClick={() => setAdding(true)} />}>
        <RecordTable columns={columns} label={key('chronic_conditions')}>
          <RecordTableRow>
            <RecordTableCell label="#" tone="muted">1</RecordTableCell>
            <RecordTableCell label={key('condition_name')}>{SAMPLE.name}</RecordTableCell>
            <RecordTableCell label={key('since')}>{SAMPLE.since}</RecordTableCell>
            <RecordTableCell label={key('notes')}><RecordNotes text={SAMPLE.notes} /></RecordTableCell>
            <RecordTableCell label={key('actions')}>
              <RowActions
                variant="outlined"
                label={SAMPLE.name}
                primary={{ label: key('edit'), icon: <Icon icon={PencilIcon} />, tone: 'view', onSelect: () => undefined }}
                secondary={{ label: key('delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => undefined }}
              />
            </RecordTableCell>
          </RecordTableRow>
          {adding ? (
            <RecordTableRow state="add">
              <RecordTableCell label="#" tone="muted">2</RecordTableCell>
              <RecordTableCell label={key('condition_name')}>
                <RecordTableField count={name.length} max={500}>
                  <Input aria-label={key('condition_name')} placeholder={key('condition_name')} value={name} onChange={(event) => setName(event.target.value)} />
                </RecordTableField>
              </RecordTableCell>
              <RecordTableCell label={key('since')}>—</RecordTableCell>
              <RecordTableCell label={key('notes')}>—</RecordTableCell>
              <RecordTableCell label={key('actions')}>
                <RecordTableActions>
                  <RecordTableButton onClick={() => setAdding(false)}>{key('save')}</RecordTableButton>
                  <RecordTableButton tone="ghost" onClick={() => setAdding(false)}>{t('physio.health_profile_record.cancel')}</RecordTableButton>
                </RecordTableActions>
              </RecordTableCell>
            </RecordTableRow>
          ) : null}
        </RecordTable>
      </RecordTableCard>

      <RecordTableCard title={key('allergies')} action={<Button variant="primary" size="record" icon={<Icon icon={PlusIcon} />}>{key('add_allergy')}</Button>} footer={<RecordTableQuickAdd label={key('add_allergy')} onClick={() => undefined} />}>
        <RecordTable columns={columns} label={key('allergies')}>
          <RecordTableEmpty span={columns.length} icon={HeartIcon} title={key('no_allergies_yet')} />
        </RecordTable>
      </RecordTableCard>
    </Stack>
  );
}
