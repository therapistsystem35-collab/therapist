window.tlRunWire = function tlRunWire(ctx, flag, callback) {
    if (! ctx || ctx[flag]) {
        return undefined;
    }

    ctx[flag] = true;

    return Promise.resolve(callback()).finally(() => {
        ctx[flag] = false;
    });
};
