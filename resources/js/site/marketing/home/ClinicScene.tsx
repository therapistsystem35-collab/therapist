import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The line-art clinic above the closing call to action. The server renders only this frame; enhance/clinic/scene.ts draws a
 * physiotherapist walking a patient through gait training into it (SVG, live) once it nears the viewport. The drawing has no
 * text, so it reads the same in either locale. Without script the frame stays empty and collapses.
 */
export function ClinicScene() {
  const { t } = useT();

  return <figure className="tl-clinic tl-reveal" data-clinic-scene role="img" aria-label={t('marketing.features.close_art_label')} />;
}
