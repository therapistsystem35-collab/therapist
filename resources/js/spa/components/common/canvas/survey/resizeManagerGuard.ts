import { ResizeManager } from 'survey-core';

/**
 * SurveyJS 3.0.2: a long-text question's resize handle (ResizeManager) clears its anchor in dispose(), and the React
 * TextAreaComponent disposes the same manager again when StrictMode unmounts it twice in development. The second call
 * read `undefined.removeEventListener` and took the page down. A repeat dispose is now a no-op.
 */
export function guardResizeManagerDispose(): void {
  type Disposable = { anchor?: HTMLElement; dispose(): void };
  const proto = ResizeManager.prototype as unknown as Disposable & { __guarded?: true };
  if (proto.__guarded) {
    return;
  }
  const dispose = proto.dispose;
  proto.dispose = function (this: Disposable) {
    if (this.anchor) {
      dispose.call(this);
    }
  };
  proto.__guarded = true;
}
