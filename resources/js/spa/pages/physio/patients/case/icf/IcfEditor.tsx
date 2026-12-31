import { useCallback, useMemo, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { IcfFlow, type IcfCardView } from '@/components/common/canvas/icf/IcfFlow';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { ArrowLeftIcon, DownloadIcon, Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { formatDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { useExportIcfChart, useSaveIcfChart, type CaseIcf, type IcfChartRecord, type IcfSource } from '../../../../../lib/api/physio/caseIcf';
import { useCaseUnsaved } from '../caseUnsaved';
import { today } from '../caseForms';
import { IcfBoxSheet } from './IcfBoxSheet';
import { ICF_BOXES, formFromChart, formSignature, itemsOf, newForm, qualifierText, qualifierTone, toPayload, unratedCount, type ChartForm, type IcfBox, type IcfItem } from './icfModel';
import { boxName, qualifierName, text } from './icfText';

/** How many of a box's items its card lists before "+n more". */
const CARD_LINES = 3;

function cardsFor(items: IcfItem[]): Record<IcfBox, IcfCardView> {
  const cards = {} as Record<IcfBox, IcfCardView>;
  for (const box of ICF_BOXES) {
    const own = itemsOf(items, box).filter((item) => item.text.trim() !== '');
    const unrated = unratedCount(own, box);
    cards[box] = {
      title: boxName(box),
      count: String(own.length),
      lines: own.slice(0, CARD_LINES).map((item) => {
        const value = qualifierText(item.qualifier, item.polarity);
        const polarity = item.polarity === null ? null : text(item.polarity);
        // An environmental factor always says whether it is a barrier or a facilitator, rated or not yet.
        const badge = polarity !== null ? (value !== null ? `${polarity} ${value}` : polarity) : value;
        const meaning = item.qualifier !== null ? qualifierName(item.qualifier) : text('not_rated');
        return {
          key: item.id,
          text: item.text,
          qualifier: badge === null
            ? null
            : {
                value: badge,
                tone: qualifierTone(item.qualifier, item.polarity),
                label: polarity === null ? meaning : `${polarity} · ${meaning}`,
              },
        };
      }),
      more: own.length > CARD_LINES ? text('more', { count: own.length - CARD_LINES }) : null,
      empty: text('node_empty'),
      warning: unrated > 0 ? text('unrated', { count: unrated }) : null,
      openLabel: text('open_box', { box: boxName(box), count: own.length }),
    };
  }
  return cards;
}

/**
 * Creates or edits one ICF chart: its date and title, the six boxes on the canvas (a click zooms onto a box and
 * opens its editor in a sheet), and notes. Saving sends the whole chart. The PDF is of the saved chart.
 */
export function IcfEditor({
  patientId,
  caseId,
  chart,
  sources,
  readOnly,
  onSaved,
  onBack,
}: {
  patientId: string;
  caseId: string;
  chart: IcfChartRecord | null;
  sources: IcfSource[];
  readOnly: boolean;
  onSaved: (list: CaseIcf) => void;
  onBack: () => void;
}) {
  const { locale } = useLocale();
  const initial = useMemo<ChartForm>(() => (chart === null ? newForm(today()) : formFromChart(chart)), [chart]);
  const [form, setForm] = useState<ChartForm>(initial);
  const [open, setOpen] = useState<IcfBox | null>(null);
  const save = useSaveIcfChart(patientId, caseId);
  const pdf = useExportIcfChart(patientId, caseId);
  const errors = save.fieldErrors;

  const dirty = !readOnly && formSignature(form) !== formSignature(initial);
  useCaseUnsaved('icf-chart', dirty);

  const cards = useMemo(() => cardsFor(form.items), [form.items]);
  const setItems = useCallback((items: IcfItem[]) => setForm((current) => ({ ...current, items })), []);
  const itemErrors = Object.entries(errors).filter(([key]) => key === 'items' || key.startsWith('items.')).map(([, message]) => message);

  const submit = () => {
    save.mutate({ id: chart?.id ?? null, payload: toPayload(form) }, { onSuccess: onSaved });
  };

  const date = formatDay(chart?.chart_date ?? form.chartDate, locale) ?? form.chartDate;
  const heading = chart === null ? text('new_chart_title') : text('chart_of', { date });
  const subtitle = chart !== null && chart.author_name !== null ? text('chart_by', { name: chart.author_name }) : undefined;

  return (
    <div className="grid gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Button variant="ghost" size="sm" icon={<Icon icon={ArrowLeftIcon} mirrored />} onClick={onBack}>{text('back_to_charts')}</Button>
        {readOnly ? <Text size="sm" tone="muted">{text('read_only')}</Text> : null}
      </div>

      <Card spacing="relaxed" divided={false} title={heading} subtitle={subtitle}>
        <div className="grid gap-4">
          <div className="grid gap-4 md:grid-cols-2">
            <Field id="icf-chart-date" label={text('date')} error={errors.chart_date}>
              <DatePicker
                id="icf-chart-date"
                value={form.chartDate}
                max={today()}
                disabled={readOnly}
                captionLayout="label"
                onChange={(value) => setForm((current) => ({ ...current, chartDate: value === '' ? current.chartDate : value }))}
              />
            </Field>
            <Field id="icf-chart-title" label={text('title')} optional error={errors.title}>
              <Input maxLength={120} readOnly={readOnly} placeholder={text('title_placeholder')} value={form.title} onChange={(event) => setForm((current) => ({ ...current, title: event.target.value }))} />
            </Field>
          </div>

          <Text size="sm" tone="muted">{readOnly ? text('canvas_hint_read_only') : text('canvas_hint')}</Text>
          <IcfFlow
            cards={cards}
            active={open}
            onOpen={setOpen}
            rtl={locale === 'ar'}
            labels={{ region: text('canvas_label'), context: text('contextual'), zoomIn: text('zoom_in'), zoomOut: text('zoom_out'), fit: text('fit') }}
          />
          <Text size="caption" tone="muted">{text('scale')}</Text>
          {itemErrors.length > 0 ? <Text size="sm" tone="danger" role="alert">{itemErrors[0]}</Text> : null}

          <Field id="icf-chart-notes" label={text('notes')} optional error={errors.notes}>
            <Textarea rows={3} maxLength={5000} readOnly={readOnly} value={form.notes} onChange={(event) => setForm((current) => ({ ...current, notes: event.target.value }))} />
          </Field>

          <div className="flex flex-wrap items-center justify-end gap-2">
            {chart !== null && dirty ? <Text size="sm" tone="muted">{text('save_before_pdf')}</Text> : null}
            {chart !== null ? (
              <Button
                variant="outlined"
                icon={<Icon icon={DownloadIcon} />}
                busy={pdf.isPending}
                busyLabel={text('queuing_pdf')}
                disabled={dirty || pdf.isPending}
                onClick={() => pdf.mutate(chart.id)}
              >
                {text('download_pdf')}
              </Button>
            ) : null}
            {readOnly ? null : (
              <Button writes variant="primary" busy={save.isPending} busyLabel={text('saving')} disabled={save.isPending || (!dirty && chart !== null)} onClick={submit}>
                {chart === null ? text('create_chart') : text('save_chart')}
              </Button>
            )}
          </div>
        </div>
      </Card>

      <IcfBoxSheet box={open} items={form.items} sources={sources} readOnly={readOnly} onChange={setItems} onClose={() => setOpen(null)} />
    </div>
  );
}
