import { useEffect, useState } from 'react';
import type { Clock } from './types';

/** Waktu restoran saat ini, dihitung dari jam server pada saat data diterima dan kecepatan simulasinya. */
export function restaurantTime(clock: Clock, receivedAt: number, at: number = Date.now()): number {
  return Date.parse(clock.now) + (at - receivedAt) * clock.speed;
}

/** Waktu restoran yang terus berjalan, sehingga semua durasi di layar ikut bertambah tanpa meminta data baru. */
export function useNow(clock: Clock | undefined, receivedAt: number): number {
  const [, tick] = useState(0);
  const interval = (clock?.speed ?? 1) > 1 ? 500 : 1000;
  useEffect(() => {
    const timer = setInterval(() => tick((count) => count + 1), interval);
    return () => clearInterval(timer);
  }, [interval]);
  return clock ? restaurantTime(clock, receivedAt) : Date.now();
}
