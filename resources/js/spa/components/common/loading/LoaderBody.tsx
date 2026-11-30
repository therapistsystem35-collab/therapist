import { useT } from '@/lib/i18n/I18nProvider';
import { BrandMark } from './BrandMark';
import { LOADER_INNER, LOADER_LABEL } from './loaderClasses';

/** What the CSS gate and the route loader show: the brand mark and a screen-reader label. */
export function LoaderBody() {
  const { t } = useT();

  return (
    <div className={LOADER_INNER}>
      <BrandMark size="lg" />
      <span className={LOADER_LABEL}>{t('kit.loading_ellipsis')}</span>
    </div>
  );
}
