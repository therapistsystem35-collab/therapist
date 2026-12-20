import axios, { AxiosError, type AxiosAdapter, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { api } from '@/lib/api/client';

/*
 * A stub for the SPA's axios client (`lib/api/client.ts`). It replaces the adapter, so the real
 * client, its interceptors and every page's own request code run; only the network is faked.
 * It covers the global axios too, which the panel export helper uses. Tests then assert on what the page asked for (method, url, params, payload) and feed it answers.
 */

export interface RecordedRequest {
  method: string;
  url: string;
  params: Record<string, unknown> | undefined;
  /** The JSON body, parsed. FormData and other bodies come through untouched. */
  data: unknown;
}

export interface Reply {
  readonly status: number;
  readonly data: unknown;
}

/** An answer with a status. Anything else a handler returns is a 200 with that body. */
export function reply(status: number, data: unknown = {}): Reply {
  return { status, data };
}

/** A 422 with the Laravel error bag (`{ field: ['message'] }`). */
export function invalid(errors: Record<string, string[]>, message = 'The given data was invalid.'): Reply {
  return reply(422, { message, errors });
}

/** The JSON body of a request a test expects to exist; fails with a clear message when it was never made. */
export function bodyOf<T = Record<string, unknown>>(request: RecordedRequest | undefined): T {
  if (request === undefined) {
    throw new Error('The page never sent this request.');
  }
  return request.data as T;
}

export type Handler = unknown | ((request: RecordedRequest) => unknown | Promise<unknown>);

type Route = { method: string; pattern: RegExp; source: string; handler: Handler };

function compile(key: string): { method: string; pattern: RegExp; source: string } {
  const [method, ...rest] = key.trim().split(/\s+/);
  const path = rest.join(' ');
  const body = path
    .split('/')
    .map((part) => (part.startsWith(':') ? '[^/]+' : part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')))
    .join('/');
  return { method: method.toUpperCase(), pattern: new RegExp(`^${body}$`), source: path };
}

function isReply(value: unknown): value is Reply {
  return typeof value === 'object' && value !== null && 'status' in value && 'data' in value && Object.keys(value).length === 2;
}

function parse(data: unknown): unknown {
  if (typeof data === 'string') {
    try {
      return JSON.parse(data);
    } catch {
      return data;
    }
  }
  return data;
}

export interface ApiStub {
  /** Every request the page made, in order. */
  readonly requests: RecordedRequest[];
  /** Requests no route answered (the stub answers them 404). A page test should end with none. */
  readonly unmatched: RecordedRequest[];
  /** Requests for a route key such as `POST /physio/patients/search` (`:id` matches one segment). */
  calls: (key: string) => RecordedRequest[];
  last: (key: string) => RecordedRequest | undefined;
  /** Changes or adds the answer for a route; later routes win. */
  on: (key: string, handler: Handler) => void;
  restore: () => void;
}

/**
 * Installs the stub. `routes` maps `'GET /physio/patients'` to a body, an `ApiReply`, or a function
 * of the request returning either. Paths are relative to `/api`, as the pages write them.
 */
export function stubApi(routes: Record<string, Handler> = {}): ApiStub {
  const table: Route[] = [];
  const requests: RecordedRequest[] = [];
  const unmatched: RecordedRequest[] = [];
  const previous = api.defaults.adapter;
  const previousGlobal = axios.defaults.adapter;

  const add = (key: string, handler: Handler) => table.unshift({ ...compile(key), handler });
  for (const [key, handler] of Object.entries(routes)) add(key, handler);

  const adapter: AxiosAdapter = async (config: InternalAxiosRequestConfig) => {
    const url = (config.url ?? '').split('?')[0];
    const method = (config.method ?? 'get').toUpperCase();
    const request: RecordedRequest = { method, url, params: config.params as Record<string, unknown> | undefined, data: parse(config.data) };
    requests.push(request);

    const route = table.find((candidate) => candidate.method === method && candidate.pattern.test(url));
    let answer: unknown;
    if (route === undefined) {
      unmatched.push(request);
      answer = reply(404, { message: `No stub for ${method} ${url}` });
    } else {
      answer = typeof route.handler === 'function' ? await (route.handler as (r: RecordedRequest) => unknown)(request) : route.handler;
    }

    const { status, data } = isReply(answer) ? answer : { status: 200, data: answer };
    const response: AxiosResponse = { data, status, statusText: String(status), headers: {}, config };
    if (config.validateStatus === undefined || config.validateStatus === null || config.validateStatus(status)) {
      return response;
    }
    throw new AxiosError(`Request failed with status code ${status}`, status >= 500 ? AxiosError.ERR_BAD_RESPONSE : AxiosError.ERR_BAD_REQUEST, config, null, response);
  };

  // Panel exports (lib/api/queuePanelExport.ts) post with the global axios, outside `/api`.
  api.defaults.adapter = adapter;
  axios.defaults.adapter = adapter;

  return {
    requests,
    unmatched,
    calls: (key) => {
      const { method, pattern } = compile(key);
      return requests.filter((request) => request.method === method && pattern.test(request.url));
    },
    last: (key) => {
      const { method, pattern } = compile(key);
      return [...requests].reverse().find((request) => request.method === method && pattern.test(request.url));
    },
    on: add,
    restore: () => {
      api.defaults.adapter = previous;
      axios.defaults.adapter = previousGlobal;
    },
  };
}
