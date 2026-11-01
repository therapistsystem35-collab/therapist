import { useEffect, useMemo, useRef } from 'react';
import { Model, settings } from 'survey-core';
import { Survey } from 'survey-react-ui';
import 'survey-core/survey-core.min.css';
import '../../../../../public/css/filament/Physio/Pages/surveyjs-physio.css';
import './survey-font.css';

/**
 * SurveyForm — SurveyJS 3.0.2 renderer (survey-core + survey-react-ui), same version as the Blade's
 * self-hosted public/js/vendor/survey-js/3.0.2. Port of `mountInto()` in
 * public/js/filament/physio/template-survey-preview.js (template preview, response details, fill-out):
 *
 * - settings.ratingMaximumRateValueCount raised to fit the widest allowed scale (-100…1000).
 * - rating ("scale") questions: drop stale rateCount; displayMode 'dropdown' when > 20 items, else 'buttons'.
 * - showCompletedPage / showNavigationButtons false, showQuestionNumbers 'off'.
 * - Theme: CSS variables read from the host (`--sjs-form-*`, `--physio-*` tokens) → survey.applyTheme().
 * - `errors` (from the API 422) are pushed onto questions like applyErrorsTo().
 *
 * The template DESIGNER is a custom builder (template-builder.js), not SurveyJS Creator — see SurveyCreator.tsx.
 */

/** Keep in sync with App\Domains\Templates\Support\TemplateAnswerValidator (FIELD_LIMITS in the Blade JS). */
const SCALE_VALUE_MIN = -100;
const SCALE_VALUE_MAX = 1000;

type SurveyElement = Record<string, unknown> & { type?: string };
export type SurveySchema = { pages?: Array<{ name?: string; elements?: SurveyElement[] }> } & Record<string, unknown>;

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
  const root =
    host ??
    document.querySelector<HTMLElement>('.tpl-survey-preview, .tpl-designer') ??
    document.querySelector<HTMLElement>('[data-portal="physio"], [data-portal="admin"]') ??
    document.documentElement;
  const styles = getComputedStyle(root);
  const token = (name: string, fallback: string) => {
    const value = styles.getPropertyValue(name).trim();
    return value !== '' ? value : fallback;
  };
  const accent = token('--sjs-form-accent', '#1a6b9e');
  const accentHover = token('--sjs-form-accent-hover', '#155a7f');
  const accentSoft = token('--sjs-form-accent-soft', 'rgba(26, 107, 158, 0.12)');
  const onAccent = token('--sjs-primary-forecolor', '#ffffff');

  return {
    cssVariables: {
      '--sjs2-color-project-brand-600': accent,
      '--sjs2-color-utility-surface-survey': token('--sjs-form-surface', '#e8f2f8'),
      '--sjs-primary-backcolor': accent,
      '--sjs-primary-backcolor-dark': accentHover,
      '--sjs-primary-backcolor-light': accentSoft,
      '--sjs-primary-forecolor': onAccent,
      '--sjs-primary-forecolor-light': accent,
      '--sjs-secondary-backcolor': accent,
      '--sjs-general-backcolor': token('--sjs-general-backcolor', token('--physio-surface', '#ffffff')),
      '--sjs-general-backcolor-dim': token('--sjs-form-surface', '#e8f2f8'),
      '--sjs-questionpanel-backcolor': token('--sjs-questionpanel-backcolor', '#ffffff'),
      '--sjs-general-forecolor': token('--sjs-general-forecolor', token('--physio-text', '#0f172a')),
      '--sjs-general-forecolor-light': token('--sjs-general-forecolor-light', token('--physio-muted', '#6b7280')),
      '--sjs-border-default': token('--sjs-border-default', token('--physio-border', '#e5e7eb')),
      '--sjs-special-red': token('--physio-danger', '#dc2626'),
    },
  };
}

export interface SurveyFormProps {
  schema: SurveySchema;
  /** Initial answers (survey.data). */
  data?: Record<string, unknown>;
  /** Server validation errors keyed by question name. */
  errors?: Record<string, string>;
  readOnly?: boolean;
  onChange?: (data: Record<string, unknown>) => void;
  className?: string;
  id?: string;
}

export function SurveyForm({ schema, data, errors, readOnly = false, onChange, className, id }: SurveyFormProps) {
  const hostRef = useRef<HTMLDivElement>(null);

  const model = useMemo(() => {
    applyLibrarySettings();
    const cloned = JSON.parse(JSON.stringify(schema)) as SurveySchema;
    cloned.pages?.[0]?.elements?.forEach((element) => {
      if (element && typeof element === 'object') {
        applyScaleDisplayMode(element);
      }
    });
    const survey = new Model(cloned);
    survey.showCompletedPage = false;
    survey.showNavigationButtons = false;
    survey.showQuestionNumbers = 'off';
    if (data) {
      survey.data = data;
    }
    survey.readOnly = readOnly;
    return survey;
    // Rebuild only when the schema changes; data/readOnly are synced below.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [schema]);

  useEffect(() => {
    model.applyTheme(themeFrom(hostRef.current));
  }, [model]);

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

  useEffect(() => () => model.dispose(), [model]);

  return (
    <div ref={hostRef} id={id} className={className}>
      <Survey model={model} />
    </div>
  );
}
