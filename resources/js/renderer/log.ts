export interface Logger {
    info(event: string, fields?: Record<string, unknown>): void;
    error(event: string, fields?: Record<string, unknown>): void;
}

/** One JSON line per event: `docker compose logs renderer` stays greppable. */
export const consoleLogger: Logger = {
    info: (event, fields = {}) => console.log(JSON.stringify({ level: 'info', event, ...fields })),
    error: (event, fields = {}) => console.error(JSON.stringify({ level: 'error', event, ...fields })),
};

export const silentLogger: Logger = {
    info: () => undefined,
    error: () => undefined,
};
