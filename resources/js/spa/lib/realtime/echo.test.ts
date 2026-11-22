// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { spaConfigMock, EchoMock } = vi.hoisted(() => ({
  spaConfigMock: vi.fn(() => ({ echo: null as null | Record<string, unknown> })),
  EchoMock: vi.fn(),
}));

vi.mock('../spaConfig', () => ({ spaConfig: spaConfigMock }));
vi.mock('laravel-echo', () => ({ default: EchoMock }));
vi.mock('pusher-js', () => ({ default: vi.fn() }));

beforeEach(() => {
  vi.resetModules();
  spaConfigMock.mockReset();
  spaConfigMock.mockReturnValue({ echo: null });
  EchoMock.mockReset();
});

describe('listenCalendar', () => {
  it('is a no-op when Reverb is unset', async () => {
    const { listenCalendar } = await import('./echo');
    const stop = listenCalendar('App.Domains.Users.Models.User.1', vi.fn());
    expect(EchoMock).not.toHaveBeenCalled();
    expect(() => stop()).not.toThrow();
  });

  it('listens for calendar.updated and unsubscribes', async () => {
    const listen = vi.fn();
    const stopListening = vi.fn();
    const channel = { listen, stopListening };

    EchoMock.mockImplementation(function FakeEcho(this: { private: (name: string) => typeof channel }) {
      this.private = () => channel;
    });
    spaConfigMock.mockReturnValue({
      echo: { key: 'x', wsHost: 'localhost', wsPort: 8080, wssPort: 8080, forceTLS: false },
    });

    const { CALENDAR_EVENT, listenCalendar } = await import('./echo');
    const onUpdate = vi.fn();
    const stop = listenCalendar('App.Domains.Users.Models.User.9', onUpdate);

    expect(listen).toHaveBeenCalledWith(CALENDAR_EVENT, onUpdate);

    stop();
    expect(stopListening).toHaveBeenCalledWith(CALENDAR_EVENT, onUpdate);
  });
});
