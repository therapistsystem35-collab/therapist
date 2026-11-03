import { fullCatalog } from '@/lib/i18n/server';
import { createTranslator, type Locale, type Translator } from '@/lib/i18n/translator';

/** The translator outside a render (a registry entry's `subject`), on the same catalog the templates read. */
export function mailTranslator(locale: Locale): Translator {
  return createTranslator(locale, fullCatalog(locale));
}
