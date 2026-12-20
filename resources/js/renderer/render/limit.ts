/** Runs at most `max` tasks at once; the rest wait in arrival order. */
export class Semaphore {
    private active = 0;

    private readonly waiting: Array<() => void> = [];

    constructor(private readonly max: number) {}

    async run<T>(task: () => Promise<T>): Promise<T> {
        await this.acquire();

        try {
            return await task();
        } finally {
            this.release();
        }
    }

    private acquire(): Promise<void> {
        if (this.active < this.max) {
            this.active++;

            return Promise.resolve();
        }

        return new Promise((resolve) => this.waiting.push(resolve));
    }

    private release(): void {
        const next = this.waiting.shift();

        if (next !== undefined) {
            next();

            return;
        }

        this.active--;
    }
}

export class TimeoutError extends Error {}

export function withTimeout<T>(promise: Promise<T>, ms: number): Promise<T> {
    let timer: ReturnType<typeof setTimeout> | undefined;

    const timeout = new Promise<never>((_, reject) => {
        timer = setTimeout(() => reject(new TimeoutError(`Timed out after ${ms} ms.`)), ms);
    });

    return Promise.race([promise, timeout]).finally(() => clearTimeout(timer));
}
