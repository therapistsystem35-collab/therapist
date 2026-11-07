import { useState, type ComponentProps } from 'react';
import { Button } from '@/components/common/Button';
import { EyeIcon, EyeOffIcon, Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { useT } from '@/lib/i18n/I18nProvider';

export type PasswordInputProps = Omit<ComponentProps<typeof Input>, 'type' | 'suggestions'>;

/**
 * A password field with a show / hide button. It holds its own "shown" state and passes every other prop to
 * `Input`, so `Field` can name it and mark it invalid like any control. Replaces three hand-built versions.
 */
export function PasswordInput(props: PasswordInputProps) {
  const { t } = useT();
  const [shown, setShown] = useState(false);

  return (
    <div className="flex min-w-0 gap-2">
      <Input {...props} type={shown ? 'text' : 'password'} />
      <Button variant="secondary" iconOnly aria-pressed={shown} icon={<Icon icon={shown ? EyeOffIcon : EyeIcon} size="md" />} onClick={() => setShown((current) => !current)}>
        {shown ? t('kit.password.hide') : t('kit.password.show')}
      </Button>
    </div>
  );
}
