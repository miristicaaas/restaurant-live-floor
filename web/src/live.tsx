import { useQueryClient, type QueryClient } from '@tanstack/react-query';
import Pusher from 'pusher-js';
import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { useSession } from './session';

/** Jenis perubahan dari server dan data mana yang harus diambil ulang. */
const AFFECTED: Record<string, string[]> = {
  floor: ['status', 'floor', 'guest', 'suggestions'],
  kitchen: ['floor', 'kitchen', 'guest'],
  menu: ['menu', 'kitchen', 'guest'],
  reservations: ['floor', 'reservations', 'slots'],
};
const POLL_WHEN_OFFLINE = 10_000;

const LiveContext = createContext(false);
export const useIsLive = () => useContext(LiveContext);

/** Selama WebSocket tersambung data datang sendiri; bila terputus, layar tetap hidup dengan bertanya berkala. */
export const usePolling = () => (useIsLive() ? 60_000 : POLL_WHEN_OFFLINE);

export function refreshTopics(client: QueryClient, topics: Iterable<string>) {
  const keys = new Set([...topics].flatMap((topic) => AFFECTED[topic] ?? []));
  for (const key of keys) void client.invalidateQueries({ queryKey: [key] });
}

export function LiveProvider({ children }: { children: ReactNode }) {
  const client = useQueryClient();
  const key = useSession().app.realtime_key;
  const [isLive, setIsLive] = useState(false);

  useEffect(() => {
    if (!key) return;
    const secure = location.protocol === 'https:';
    const port = Number(location.port) || (secure ? 443 : 80);
    const pusher = new Pusher(key, {
      cluster: '', wsHost: location.hostname, wsPort: port, wssPort: port, forceTLS: secure, enabledTransports: ['ws', 'wss'],
    });
    // Beberapa perubahan yang datang hampir bersamaan cukup memicu satu kali pengambilan data.
    const waiting = new Set<string>();
    let timer: ReturnType<typeof setTimeout> | undefined;
    pusher.subscribe('restaurant').bind('changed', (event: { topics: string[] }) => {
      event.topics.forEach((topic) => waiting.add(topic));
      timer ??= setTimeout(() => {
        refreshTopics(client, waiting);
        waiting.clear();
        timer = undefined;
      }, 150);
    });
    pusher.connection.bind('state_change', ({ previous, current }: { previous: string; current: string }) => {
      setIsLive(current === 'connected');
      // Perubahan selama terputus tidak terkirim, jadi semuanya diambil ulang begitu tersambung lagi.
      if (current === 'connected' && previous !== 'connecting') refreshTopics(client, Object.keys(AFFECTED));
    });
    return () => {
      clearTimeout(timer);
      pusher.disconnect();
    };
  }, [client, key]);

  return <LiveContext value={isLive}>{children}</LiveContext>;
}
