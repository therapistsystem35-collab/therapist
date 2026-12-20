import { useState } from 'react';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { ModalBodyPad } from '@/components/common/casepage/ModalBodyPad';
import { Stack } from '@/components/common/layout/layout';
import { FormModal } from '@/components/common/modal/FormModal';
import type { CaseDetail, PainPoint } from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** Place pain points on the body chart (Filament pain-map-modal). Closed cases see it read-only, with Close in the footer. */
export function PainMapModal({ data, painMap }: { data: CaseDetail; painMap: FormModalState<{ points: PainPoint[] }, never> }) {
  const [severity, setSeverity] = useState('mild');
  const points = painMap.fields.points;
  const pending = painMap.pending;

  return (
    <FormModal
      title={text('pain_map_2')}
      subtitle={text('case_info_2')}
      dialogId="pain-map"
      size="md"
      frame="physio"
      mobileFullScreen
      dirty={!data.closed && JSON.stringify(points) !== JSON.stringify(data.pain_points)}
      footer={data.closed ? (
        <SoftButton tone="neutral" size="modal" onClick={painMap.close}>{t('kit.close')}</SoftButton>
      ) : (
        <>
          <SoftButton writes tone="neutral" size="modal" disabled={pending} onClick={() => painMap.set({ points: points.slice(0, -1) })}>{text('undo')}</SoftButton>
          <SoftButton writes tone="neutral" size="modal" disabled={pending} onClick={() => painMap.set({ points: [] })}>{text('clear_all')}</SoftButton>
          <SoftButton writes tone="primary" size="modal" busy={pending} busyLabel={text('saving')} onClick={painMap.submit}>{text('save')}</SoftButton>
        </>
      )}
      {...painMap.modal}
    >
      <ModalBodyPad>
        <Stack gap="4">
          {data.closed ? <Text tone="muted" size="caption">{text('this_case_is_closed_the_pain_map_is_read')}</Text> : (
            <SegmentedControl
              label={text('severity')}
              value={severity}
              onChange={setSeverity}
              options={['mild', 'moderate', 'severe'].map((level) => ({ value: level, label: text(level) }))}
            />
          )}
          <PainMapImage
            variant="full"
            points={points}
            alt={text('pain_map_body_chart')}
            onPlace={data.closed ? undefined : (x, y) => painMap.set({ points: [...points, { x, y, severity }] })}
          />
          {painMap.errors.points ? <Text role="alert" tone="danger">{painMap.errors.points}</Text> : null}
          <Text tone="muted" size="caption">{points.length === 1 ? text('one_point_marked') : text('many_points_marked', { count: points.length })}</Text>
        </Stack>
      </ModalBodyPad>
    </FormModal>
  );
}
