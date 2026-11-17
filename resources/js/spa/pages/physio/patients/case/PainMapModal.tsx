import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { Cluster } from '@/components/common/layout/layout';
import { FormModal } from '@/components/common/modal/FormModal';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import type { CaseForms } from './caseForms';

/** Place pain points on the body chart. Closed cases see it read-only; Save sits in the body (no footer). */
export function PainMapModal({ data, painMap }: { data: CaseDetail; painMap: CaseForms['painMap'] }) {
  const [severity, setSeverity] = useState('mild');

  return (
    <FormModal
      title={t('physio.patients_case_detail_page.pain_map_2')}
      subtitle={t('physio.patients_case_detail_page.case_info_2')}
      dialogId="pain-map"
      size="md"
      dirty={!data.closed && JSON.stringify(painMap.fields.points) !== JSON.stringify(data.pain_points)}
      {...painMap.modal}
    >
      {data.closed ? <Text>{t('physio.patients_case_detail_page.this_case_is_closed_the_pain_map_is_read')}</Text> : (
        <SegmentedControl
          label={t('physio.patients_case_detail_page.severity')}
          value={severity}
          onChange={setSeverity}
          options={['mild', 'moderate', 'severe'].map((level) => ({ value: level, label: t(`physio.patients_case_detail_page.${level}`) }))}
        />
      )}
      <PainMapImage
        variant="full"
        points={painMap.fields.points}
        alt={t('physio.patients_case_detail_page.pain_map_body_chart')}
        onPlace={data.closed ? undefined : (x, y) => painMap.set({ points: [...painMap.fields.points, { x, y, severity }] })}
      />
      {painMap.errors.points ? <Text role="alert" tone="danger">{painMap.errors.points}</Text> : null}
      <Cluster>
        <Text tone="muted">{painMap.fields.points.length === 1 ? t('physio.patients_case_detail_page.one_point') : t('physio.patients_case_detail_page.many_points', { count: painMap.fields.points.length })}</Text>
        {!data.closed ? (
          <>
            <Button variant="secondary" type="button" onClick={() => painMap.set({ points: painMap.fields.points.slice(0, -1) })}>{t('physio.patients_case_detail_page.undo')}</Button>
            <Button variant="secondary" type="button" onClick={() => painMap.set({ points: [] })}>{t('physio.patients_case_detail_page.clear')}</Button>
            <Button variant="primary" type="button" disabled={painMap.pending} onClick={painMap.submit} busy={painMap.pending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_pain_map')}</Button>
          </>
        ) : null}
      </Cluster>
    </FormModal>
  );
}
