import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { LiveProvider, usePolling } from './live';

const handlers = vi.hoisted(() => new Map<string, (data: unknown) => void>());
vi.mock('pusher-js', () => ({
  default: class {
    connection = { bind: (name: string, handler: (data: unknown) => void) => handlers.set(name, handler) };
    subscribe = () => ({ bind: (name: string, handler: (data: unknown) => void) => handlers.set(name, handler) });
    disconnect = () => handlers.clear();
  },
}));
vi.mock('./session', () => ({ useSession: () => ({ user: null, app: { name: 'Uji', timezone: 'Asia/Jakarta', demo: false, realtime_key: 'kunci' } }) }));

const Polling = () => <output>{usePolling()}</output>;
let client: QueryClient;

beforeEach(() => {
  vi.useFakeTimers();
  client = new QueryClient();
  vi.spyOn(client, 'invalidateQueries').mockResolvedValue();
  render(<QueryClientProvider client={client}><LiveProvider><Polling /></LiveProvider></QueryClientProvider>);
});
afterEach(() => { cleanup(); vi.useRealTimers(); });

const refreshed = () => vi.mocked(client.invalidateQueries).mock.calls.map(([filter]) => filter!.queryKey![0]);

it('menggabungkan perubahan yang datang hampir bersamaan', () => {
  handlers.get('changed')!({ topics: ['floor'] });
  handlers.get('changed')!({ topics: ['floor', 'kitchen'] });
  expect(refreshed()).toEqual([]);
  act(() => { vi.advanceTimersByTime(150); });
  expect(refreshed().sort()).toEqual(['floor', 'guest', 'kitchen', 'status', 'suggestions']);
});

it('bertanya lebih sering selama sambungan terputus, lalu mengejar perubahan saat tersambung lagi', () => {
  expect(screen.getByRole('status').textContent).toBe('10000');
  act(() => handlers.get('state_change')!({ previous: 'connecting', current: 'connected' }));
  expect(screen.getByRole('status').textContent).toBe('60000');
  act(() => handlers.get('state_change')!({ previous: 'connected', current: 'unavailable' }));
  expect(screen.getByRole('status').textContent).toBe('10000');
  act(() => handlers.get('state_change')!({ previous: 'unavailable', current: 'connected' }));
  expect(refreshed()).toContain('reservations');
});
