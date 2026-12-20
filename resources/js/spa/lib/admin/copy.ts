import { copyText } from '@/lib/clipboard';
import { t } from '@/lib/i18n/t';
import { toast } from '@/lib/toast/toast';

export async function copyAdminValue(value: string, success?: string) {
  const copied = await copyText(value);
  if (!copied) toast({ title: t('admin.ui.copy_failed'), status: 'warning' });
  else if (success) toast({ title: success, status: 'success' });
  return copied;
}
