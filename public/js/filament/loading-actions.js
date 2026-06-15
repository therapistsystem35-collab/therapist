window.tlRunWire = function tlRunWire(ctx, flag, callback) {
    if (! ctx || ctx[flag]) {
        return undefined;
    }

    ctx[flag] = true;

    const invoke = () => Promise.resolve(callback());

    const wire = ctx.$wire;
    const pending = wire && typeof wire.$commit === 'function'
        ? wire.$commit().then(invoke)
        : invoke();

    return pending.finally(() => {
        ctx[flag] = false;
    });
};
