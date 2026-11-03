import type { ComponentProps } from 'react';
import { NativeSelect } from '@/components/ui/native-select';

type SelectProps = Omit<ComponentProps<typeof NativeSelect>, 'className' | 'style' | 'size'> & {
  invalid?: boolean;
};

/** Choice field. Native select element, so phones keep their own picker. Same height and focus as Input. */
export function Select({ invalid = false, ...rest }: SelectProps) {
  const ariaInvalid = invalid || rest['aria-invalid'] === true || rest['aria-invalid'] === 'true';

  return <NativeSelect {...rest} aria-invalid={ariaInvalid || undefined} />;
}
