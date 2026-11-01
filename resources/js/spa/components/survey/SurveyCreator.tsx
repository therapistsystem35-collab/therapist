/**
 * SurveyCreator — intentionally NOT a shared component.
 *
 * The current template designer is a custom builder, not SurveyJS Creator:
 *   public/js/filament/physio/template-builder.js           (Alpine `templateBuilderDraft`)
 *   public/js/filament/physio/template-questions-sortable.js (pointer drag + FLIP reorder)
 *   public/js/filament/physio/template-survey-preview.js     (designer canvas + preview via SurveyJS core)
 * It is ported with its page, Physio F20 "Template editor" (templates/create), using <SurveyForm> for the
 * live preview. `survey-creator-react` is deliberately not installed.
 */
export {};
