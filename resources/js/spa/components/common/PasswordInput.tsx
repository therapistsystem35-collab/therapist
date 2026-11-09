import { useState, type ComponentProps } from 'react';
import { Button } from '@/components/common/Button';
import { EyeIcon, EyeOffIcon, Icon, SparklesIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { useT } from '@/lib/i18n/I18nProvider';

export type PasswordInputProps = Omit<ComponentProps<typeof Input>, 'type' | 'suggestions' | 'end' | 'endWidth'> & {
  /** Shows a "generate" button; it hands back a fresh random password and reveals the field. */
  onGenerate?: (password: string) => void;
};

const LOWER = 'abcdefghijkmnopqrstuvwxyz';
const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const DIGITS = '23456789';
const SYMBOLS = '!@#$%^&*-_=+?';

const pick = (set: string, random: number) => set[random % set.length];

/** A random password with at least one lower, upper, digit and symbol, so it passes `Password::default()` and stricter rules. */
export function generatePassword(length = 16): string {
  const all = LOWER + UPPER + DIGITS + SYMBOLS;
  const random = crypto.getRandomValues(new Uint32Array(length * 2));
  const chars = [pick(LOWER, random[0]), pick(UPPER, random[1]), pick(DIGITS, random[2]), pick(SYMBOLS, random[3])];
  for (let i = chars.length; i < length; i += 1) {
    chars.push(pick(all, random[i]));
  }
  // Fisher–Yates with the second half of the random values, so the required kinds are not always first.
  for (let i = chars.length - 1; i > 0; i -= 1) {
    const j = random[length + i] % (i + 1);
    [chars[i], chars[j]] = [chars[j], chars[i]];
  }
  return chars.join('');
}

/**
 * A password field with a show / hide button inside it at the end, so it is as wide as any other field. It holds its own "shown" state and passes every other prop to
 * `Input`, so `Field` can name it and mark it invalid like any control. With `onGenerate` it also gets a button that makes a random password.
 */
export function PasswordInput({ onGenerate, ...props }: PasswordInputProps) {
  const { t } = useT();
  const [shown, setShown] = useState(false);

  return (
    <Input
      {...props}
      type={shown ? 'text' : 'password'}
      endWidth={onGenerate ? 2 : 1}
      end={(
        <>
          {onGenerate ? (
            <Button
              variant="ghost"
              iconOnly
              title={t('kit.password.generate')}
              icon={<Icon icon={SparklesIcon} />}
              onClick={() => {
                setShown(true);
                onGenerate(generatePassword());
              }}
            >
              {t('kit.password.generate')}
            </Button>
          ) : null}
          <Button variant="ghost" iconOnly aria-pressed={shown} icon={<Icon icon={shown ? EyeOffIcon : EyeIcon} />} onClick={() => setShown((current) => !current)}>
            {shown ? t('kit.password.hide') : t('kit.password.show')}
          </Button>
        </>
      )}
    />
  );
}
