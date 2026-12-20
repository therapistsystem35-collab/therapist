import type { Browser, HTTPRequest } from 'puppeteer-core';
import type { Logger } from '../log';
import type { PdfOptions } from '../registry/types';
import { Semaphore } from './limit';

export type BrowserState = 'up' | 'down';

const LAUNCH_ARGS = ['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu', '--font-render-hinting=none'];

/** Chromium header/footer must be non-empty or it prints its own date and URL. */
const EMPTY_TEMPLATE = '<span></span>';

/** Chromium could not start: the service is degraded, the template is not at fault. */
export class BrowserUnavailableError extends Error {}

/**
 * One headless Chromium for the whole process, a fresh page per job.
 * Pages never reach the network: only `data:` and `about:` requests pass.
 */
export class PdfEngine {
    private browser: Promise<Browser> | null = null;

    private state: BrowserState = 'down';

    private closing = false;

    private readonly slots: Semaphore;

    constructor(
        private readonly executablePath: string | undefined,
        concurrency: number,
        private readonly log: Logger,
    ) {
        this.slots = new Semaphore(concurrency);
    }

    status(): BrowserState {
        return this.state;
    }

    /** Starts the browser in the background so `/health` reflects it before the first job. */
    warm(): void {
        this.getBrowser().catch(() => undefined);
    }

    print(html: string, options: PdfOptions = {}): Promise<Uint8Array> {
        return this.slots.run(async () => {
            const browser = await this.getBrowser();
            const page = await browser.newPage();

            try {
                await page.setJavaScriptEnabled(false);
                await page.setRequestInterception(true);
                page.on('request', (request: HTTPRequest) => {
                    const url = request.url();
                    if (url.startsWith('data:') || url.startsWith('about:')) {
                        void request.continue();
                    } else {
                        void request.abort('blockedbyclient');
                    }
                });

                await page.setContent(html, { waitUntil: 'load' });
                await page.emulateMediaType('print');
                await page.evaluate('document.fonts.ready.then(() => true)');

                const withHeaderFooter = options.headerTemplate !== undefined || options.footerTemplate !== undefined;

                return await page.pdf({
                    format: 'A4',
                    printBackground: true,
                    landscape: options.landscape ?? false,
                    displayHeaderFooter: withHeaderFooter,
                    headerTemplate: options.headerTemplate ?? EMPTY_TEMPLATE,
                    footerTemplate: options.footerTemplate ?? EMPTY_TEMPLATE,
                    margin: options.margin,
                    preferCSSPageSize: true,
                });
            } finally {
                await page.close().catch(() => undefined);
            }
        });
    }

    async close(): Promise<void> {
        this.closing = true;
        const browser = this.browser;
        this.browser = null;
        this.state = 'down';

        if (browser !== null) {
            await (await browser.catch(() => null))?.close().catch(() => undefined);
        }
    }

    private getBrowser(): Promise<Browser> {
        if (this.browser === null) {
            this.browser = this.launch().catch((error: unknown) => {
                this.browser = null;
                this.state = 'down';
                this.log.error('browser_launch_failed', { error: String(error) });
                throw new BrowserUnavailableError(String(error));
            });
        }

        return this.browser;
    }

    private async launch(): Promise<Browser> {
        if (this.executablePath === undefined || this.executablePath === '') {
            throw new Error('PUPPETEER_EXECUTABLE_PATH is not set.');
        }

        const { default: puppeteer } = await import('puppeteer-core');
        const browser = await puppeteer.launch({
            executablePath: this.executablePath,
            headless: true,
            args: LAUNCH_ARGS,
        });

        browser.on('disconnected', () => {
            this.browser = null;
            this.state = 'down';
            if (!this.closing) {
                this.log.error('browser_disconnected');
            }
        });

        this.state = 'up';
        this.log.info('browser_up');

        return browser;
    }
}
