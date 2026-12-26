/** A disposable's pending dispose, cancelled when the same object's effect runs again. */
const pending = new WeakMap<object, ReturnType<typeof setTimeout>>();

/**
 * Effect body for `useEffect(() => disposeLater(model), [model])`: disposes `model` a tick after the cleanup, unless
 * the effect runs again for the same object first. React StrictMode (development) runs each effect's cleanup once
 * right after mount and then the effect again; disposing the SurveyJS model there emptied its pages, so the form drew
 * its title and no questions. A real unmount, or a new model, still disposes the old one.
 */
export function disposeLater(model: { dispose(): void }): () => void {
  const scheduled = pending.get(model);
  if (scheduled !== undefined) {
    clearTimeout(scheduled);
    pending.delete(model);
  }

  return () => {
    pending.set(model, setTimeout(() => {
      pending.delete(model);
      model.dispose();
    }, 0));
  };
}
