import { IconCircleButton } from '@/components/common/IconCircleButton';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import {
  CaseBlock,
  CaseBlockGrid,
  CaseBlockText,
  CaseFact,
  CaseFactHint,
  CaseFactOngoing,
  CaseFactSeparator,
  CaseFactValue,
  CaseFacts,
  CaseInfoCard,
  CaseInfoMain,
  CasePainPanel,
  PainMapThumbButton,
} from '@/components/common/casepage/CaseInfo';
import { EyeIcon, PencilIcon } from '@/components/common/icons';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** CaseStatus / CaseSeverity values → their labels; the server's label is the fallback. */
const STATUS_KEYS: Record<string, string> = { active: 'active', on_hold: 'status_on_hold', closed: 'closed' };
const SEVERITY_KEYS: Record<string, string> = { mild: 'mild', moderate: 'moderate', severe: 'severe' };

/** The case info card: the facts row, Notes and Discharge summary, and the pain map column (Filament #case-info-section). */
/** The API's "May 1, 2026" as Filament's `M d, Y` ("May 01, 2026"): the day is zero-padded (Arabic dates pass through). */
const timelineDate = (value: string): string => value.replace(/^([A-Za-z]{3}) (\d),/, '$1 0$2,');

export function CaseInfoSection({
  data,
  onEditNotes,
  onEditDischarge,
  onPreview,
  onPainMap,
}: {
  data: CaseDetail;
  onEditNotes: () => void;
  onEditDischarge: () => void;
  onPreview: (title: string, body: string) => void;
  onPainMap: () => void;
}) {
  const { locale } = useLocale();
  const statusText = STATUS_KEYS[data.status] ? text(STATUS_KEYS[data.status]) : data.status_label;
  const severityText = data.severity && SEVERITY_KEYS[data.severity] ? text(SEVERITY_KEYS[data.severity]) : data.severity_label;
  const start = data.injury_date_label ? timelineDate(formatServerDay(data.injury_date_label, locale, data.injury_date)) : null;
  const end = data.end_date_label ? timelineDate(formatServerDay(data.end_date_label, locale, data.end_date)) : null;
  const hasPoints = data.pain_points.length > 0;
  const thumbLabel = hasPoints ? text('view_pain_map') : text('open_pain_map');
  const thumbCaption = hasPoints ? text('pain_map') : text('not_yet_assessed');
  const plain = (value: string | null | undefined) => (value ? <CaseFactValue>{value}</CaseFactValue> : <CaseFactValue tone="empty">—</CaseFactValue>);

  return (
    <CaseInfoCard id="case-info-section" label={text('case_info')}>
      <CaseInfoMain>
        <CaseFacts>
          <CaseFact label={text('case_type')}>{plain(data.injury_type)}</CaseFact>
          <CaseFact label={text('cause')}>{plain(data.cause)}</CaseFact>
          <CaseFact label={text('diagnosis')} wide>
            {data.diagnose ? (
              <CaseFactValue tone="pre">{data.diagnose}</CaseFactValue>
            ) : (
              <>
                <CaseFactValue tone="empty">{text('no_diagnosis_yet')}</CaseFactValue>
                {!data.assessment_completed ? <CaseFactHint>{text('assign_and_fill_a_physical_examination')}</CaseFactHint> : null}
              </>
            )}
          </CaseFact>
          <CaseFact label={text('status')}>{plain(statusText)}</CaseFact>
          <CaseFact label={text('severity')}>{plain(severityText)}</CaseFact>
          <CaseFact label={text('body_area')}>{plain(data.body_area)}</CaseFact>
          <CaseFact label={text('timeline')}>
            <CaseFactValue>
              {start ?? '—'}
              {end ? (
                <>
                  {' '}
                  <CaseFactSeparator>→</CaseFactSeparator> {end}
                </>
              ) : (
                <>
                  {' '}
                  <CaseFactSeparator>·</CaseFactSeparator> <CaseFactOngoing>{text('ongoing')}</CaseFactOngoing>
                </>
              )}
            </CaseFactValue>
          </CaseFact>
        </CaseFacts>

        <CaseBlockGrid layout="notes">
          <CaseBlock
            label={text('notes')}
            actions={(
              <>
                {data.closed ? null : <IconCircleButton label={text('edit_notes')} icon={PencilIcon} onClick={onEditNotes} />}
                <IconCircleButton label={text('view_notes')} icon={EyeIcon} onClick={() => onPreview(text('notes'), data.notes || text('no_notes'))} />
              </>
            )}
          >
            <CaseBlockText clamp tone={data.notes ? 'value' : 'empty'}>{data.notes || text('no_notes')}</CaseBlockText>
          </CaseBlock>
          <CaseBlock
            label={text('discharge_summary')}
            actions={(
              <>
                {data.closed ? null : <IconCircleButton label={text('edit_discharge')} icon={PencilIcon} onClick={onEditDischarge} />}
                <IconCircleButton label={text('view_discharge')} icon={EyeIcon} onClick={() => onPreview(text('discharge_summary'), data.discharge_summary || '—')} />
              </>
            )}
          >
            <CaseBlockText clamp tone={data.discharge_summary ? 'value' : 'empty'}>{data.discharge_summary || '—'}</CaseBlockText>
          </CaseBlock>
        </CaseBlockGrid>
      </CaseInfoMain>

      <CasePainPanel label={text('pain_map')}>
        <PainMapThumbButton label={thumbLabel} caption={thumbCaption} onClick={onPainMap}>
          <PainMapImage variant="thumb" points={data.pain_points} alt="" />
        </PainMapThumbButton>
      </CasePainPanel>
    </CaseInfoCard>
  );
}
