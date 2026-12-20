import { fullCatalog } from '@/lib/i18n/server';
import { setActiveTranslator } from '@/lib/i18n/t';
import { createTranslator } from '@/lib/i18n/translator';

// Components read copy through the static t(); in the browser main.tsx preloads it, here every group does.
setActiveTranslator(createTranslator('en', fullCatalog('en')));
