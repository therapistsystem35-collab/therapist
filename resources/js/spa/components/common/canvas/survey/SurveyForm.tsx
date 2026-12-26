import { useImperativeHandle, type Ref, useEffect, useMemo, useRef } from 'react';
import { Model, settings } from 'survey-core';
import { Survey } from 'survey-react-ui';
import { t } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { disposeLater } from './disposeLater';
import 'survey-core/survey-core.fontless.min.css';
import './surveyjs-physio.css';
import './survey-font.css';

/**
 * SurveyForm — SurveyJS 3.0.2 renderer (survey-core + survey-react-ui) for template preview, response
 * details and fill-out:
 *
 * - settings.ratingMaximumRateValueCount raised to fit the widest allowed scale (-100…1000).
 * - rating ("scale") questions: drop stale rateCount; displayMode 'dropdown' when > 20 items, else 'buttons'.
 * - showCompletedPage / showNavigationButtons false, showQuestionNumbers 'off'.
 * - Theme: the design tokens read from the host → survey.applyTheme().
 * - `errors` (from the API 422) are pushed onto questions like applyErrorsTo().
 *
 * The template designer is a custom builder (pages/physio/TemplateEditorPage.tsx), not SurveyJS Creator.
 */

/** Keep in sync with App\Domains\Templates\Support\TemplateAnswerValidator. */
const SCALE_VALUE_MIN = -100;
const SCALE_VALUE_MAX = 1000;

type SurveyElement = Record<string, unknown> & { type?: string };
export type SurveySchema = { pages?: Array<{ name?: string; elements?: SurveyElement[] }> } & Record<string, unknown>;

function measurementUnit(element?: SurveyElement) {
  if (element?.type !== 'matrixdropdown' || !Array.isArray(element.rows)) return null;
  const keys = element.rows.map((row) => row?.value).join(',');
  if (keys === 'neck,shoulder,elbow,wrist,hip,knee,ankle') return '°';
  if (keys === 'deltoid,bicep,tricep,hamstring,quadricep,gastroc,abd') return '/5';
  return null;
}

function applyLibrarySettings(): void {
  const maxButtons = SCALE_VALUE_MAX - SCALE_VALUE_MIN + 1;
  const current = Number(settings.ratingMaximumRateValueCount || 0);
  settings.ratingMaximumRateValueCount = Math.max(current, maxButtons);
}

function applyScaleDisplayMode(element: SurveyElement): void {
  if (element.type !== 'rating') {
    return;
  }
  const min = Number(element.rateMin ?? 0);
  const max = Number(element.rateMax ?? 10);
  const step = Math.max(1, Number(element.rateStep ?? 1));
  const count = Math.floor((max - min) / step) + 1;
  delete element.rateCount;
  element.displayMode = count > 20 ? 'dropdown' : 'buttons';
}

function themeFrom(host: HTMLElement | null) {
  const styles = getComputedStyle(host ?? document.documentElement);
  const token = (name: string) => styles.getPropertyValue(name).trim();
  const accent = token('--primary');

  return {
    cssVariables: {
      '--sjs2-color-project-brand-600': accent,
      '--sjs2-color-utility-surface-survey': token('--card'),
      '--sjs-primary-backcolor': accent,
      '--sjs-primary-backcolor-dark': accent,
      '--sjs-primary-backcolor-light': `color-mix(in srgb, ${accent} 12%, transparent)`,
      '--sjs-primary-forecolor': token('--primary-foreground'),
      '--sjs-primary-forecolor-light': accent,
      '--sjs-secondary-backcolor': accent,
      '--sjs-general-backcolor': token('--card'),
      '--sjs-general-backcolor-dim': token('--card'),
      '--sjs-questionpanel-backcolor': token('--card'),
      '--sjs-general-forecolor': token('--foreground'),
      '--sjs-general-forecolor-light': token('--muted-foreground'),
      '--sjs-border-default': token('--border'),
      '--sjs-special-red': token('--destructive'),
      // SurveyJS 3 input boxes (.sd-formbox): fill, hover fill, border and icons. Left out, they kept the light
      // gray-100 fill in dark mode. --muted is that same gray in light mode.
      '--sjs2-color-bg-basic-secondary': token('--muted'),
      '--sjs2-color-bg-basic-secondary-dim': token('--muted'),
      '--sjs2-color-border-basic-secondary': token('--input'),
      '--sjs2-color-fg-basic-tertiary': token('--muted-foreground'),
      // The rest of SurveyJS 3's fixed light greys: hover fill (rating buttons, list items), disabled and tertiary
      // fills, and the strong border (gray-900, invisible on a dark card). Light mode stays about the same.
      '--sjs2-color-bg-basic-primary-dim': token('--muted'),
      '--sjs2-color-bg-basic-primary-disabled': token('--muted'),
      '--sjs2-color-bg-basic-tertiary': token('--muted'),
      '--sjs2-color-bg-basic-tertiary-dim': token('--muted'),
      '--sjs2-color-border-basic-primary': token('--foreground'),
      '--sjs2-color-border-basic-secondary-disabled': token('--border'),
      // SurveyJS 3 sets every font through this one variable, default "Open Sans" with no fallback. The fontless
      // stylesheet never loads Open Sans, so titles fell back to the browser's serif. Use the page's own font.
      '--sjs2-typography-font-family-text': styles.fontFamily,
    },
  };
}

// PHP encodes an empty grid as []. SurveyJS needs a keyed object to retain named matrix rows.
export function initialAnswers(model: Model, answers: Record<string, unknown>) {
  const result = { ...answers };
  for (const question of model.getAllQuestions()) {
    if (question.getType() === 'matrixdropdown' && Array.isArray(result[question.name])) {
      result[question.name] = Object.fromEntries(Object.entries(result[question.name] as unknown[]));
    }
  }
  return result;
}

export interface SurveyFormProps {
  readAnswers?: Ref<() => Record<string, unknown>>;
  schema: SurveySchema;
  /** Initial answers (survey.data). */
  data?: Record<string, unknown>;
  /** Server validation errors keyed by question name. */
  errors?: Record<string, string>;
  readOnly?: boolean;
  onChange?: (data: Record<string, unknown>) => void;
  id?: string;
}

export function SurveyForm({ schema, data, errors, readOnly = false, readAnswers, onChange, id }: SurveyFormProps) {
  const elements = schema.pages?.[0]?.elements;
  const field = elements?.[0];
  const columns = Array.isArray(field?.columns) ? field.columns : [];
  const unit = schema.pages?.length === 1 && elements?.length === 1 && columns.length === 2 ? measurementUnit(field) : null;
  const min = columns[0]?.min;
  const max = columns[0]?.max;
  const sharedScale = min != null && max != null && columns.every((column) => column.min === min && column.max === max);
  const hostRef = useRef<HTMLDivElement>(null);
  const { locale } = useLocale();

  const model = useMemo(() => {
    applyLibrarySettings();
    const cloned = JSON.parse(JSON.stringify(schema)) as SurveySchema;
    cloned.pages?.[0]?.elements?.forEach((element) => {
      if (element && typeof element === 'object') {
        applyScaleDisplayMode(element);
      }
    });
    const survey = new Model(cloned);
    if (unit) survey.showTitle = false;
    survey.textUpdateMode = 'onTyping';
    survey.onAfterRenderMatrixCell.add((_, { question, htmlElement }) => {
      const field = cloned.pages?.[0]?.elements?.find((item) => item.name === question.name);
      const suffixText = measurementUnit(field);
      if (!suffixText || htmlElement.querySelector('[data-grid-unit]')) return;
      const input = htmlElement.querySelector('input');
      const container = input?.parentElement ?? htmlElement;
      const suffix = document.createElement('bdi');
      suffix.dataset.gridUnit = '';
      suffix.dir = 'ltr';
      suffix.textContent = suffixText;
      if (unit && input) {
        input.inputMode = 'decimal';
        input.placeholder = '—';
      }
      suffix.className = 'pointer-events-none absolute end-2 top-1/2 -translate-y-1/2 text-sm font-semibold text-foreground';
      container.classList.add('relative');
      input?.classList.add('pe-10!');
      container.append(suffix);
    });
    survey.showCompletedPage = false;
    survey.showNavigationButtons = false;
    survey.showQuestionNumbers = 'off';
    if (data) {
      survey.data = initialAnswers(survey, data);
    }
    survey.readOnly = readOnly;
    return survey;
    // Rebuild only when the schema changes; data/readOnly are synced below.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [schema, unit]);

  useImperativeHandle(readAnswers, () => () => model.data as Record<string, unknown>, [model]);

  useEffect(() => {
    const apply = () => model.applyTheme(themeFrom(hostRef.current));
    apply();
    // The colours are read from the page tokens, so switching light/dark with a form open re-reads them.
    const observer = new MutationObserver(apply);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }, [model]);

  // SurveyJS's own strings (required notice, "Select…", rating hints) follow the app language. English keeps the built-in
  // locale; the Arabic strings load on demand so no other page pays for them.
  useEffect(() => {
    if (locale !== 'ar') {
      return;
    }
    let current = true;
    // @ts-expect-error survey-core ships the locale files without typings.
    void import('survey-core/i18n/arabic').then(() => {
      if (current) {
        model.locale = 'ar';
      }
    });
    return () => {
      current = false;
    };
  }, [model, locale]);

  useEffect(() => {
    model.readOnly = readOnly;
  }, [model, readOnly]);

  useEffect(() => {
    if (!onChange) {
      return;
    }
    const handler = () => onChange(model.data as Record<string, unknown>);
    model.onValueChanged.add(handler);
    return () => model.onValueChanged.remove(handler);
  }, [model, onChange]);

  useEffect(() => {
    if (!errors) {
      return;
    }
    Object.entries(errors).forEach(([name, message]) => {
      const question = model.getQuestionByName(name);
      if (!question) {
        return;
      }
      question.clearErrors();
      question.addError(String(message));
    });
  }, [model, errors]);

  useEffect(() => disposeLater(model), [model]);

  return (
    <div ref={hostRef} id={id} className={unit ? 'measurement-grid' : undefined}>
      {unit && (
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <span className="text-sm font-semibold text-foreground">
            {t(unit === '°' ? 'physio.patients_case_detail_page.progress_rom' : 'physio.patients_case_detail_page.progress_strength')}
          </span>
          {sharedScale && (
            <span className="rounded-md bg-primary-soft px-2 py-1 text-xs font-medium text-primary-ink">
              {t(unit === '°' ? 'physio.patients_case_detail_page.rom_scale' : 'physio.patients_case_detail_page.strength_scale', { min, max })}
            </span>
          )}
        </div>
      )}
      <Survey model={model} />
    </div>
  );
}
