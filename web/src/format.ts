import type { Category, CrowdLevel, ItemStatus, TableStatus } from './types';

let zone = 'Asia/Jakarta';
export const setTimezone = (value: string) => { zone = value; };

const rupiah = new Intl.NumberFormat('id-ID');
export const money = (value: number) => `Rp${rupiah.format(value)}`;

const format = (options: Intl.DateTimeFormatOptions, value: string | number) =>
  new Intl.DateTimeFormat('id-ID', { timeZone: zone, ...options }).format(new Date(value));
export const clockTime = (value: string | number) => format({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }, value);
export const dayName = (value: string | number) => format({ weekday: 'long', day: 'numeric', month: 'long' }, value);
/** Tanggal di zona waktu restoran dalam bentuk YYYY-MM-DD, yaitu bentuk yang dipakai <input type="date">. */
export const isoDate = (value: string | number) =>
  new Intl.DateTimeFormat('sv-SE', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(value));
export const localHour = (value: string | number) => Number(clockTime(value).slice(0, 2));

export const minutesSince = (from: string, now: number) => Math.max(0, Math.floor((now - Date.parse(from)) / 60_000));
export function duration(minutes: number): string {
  if (minutes < 1) return 'baru saja';
  if (minutes < 60) return `${minutes} mnt`;
  const rest = minutes % 60;
  return rest ? `${Math.floor(minutes / 60)} j ${rest} mnt` : `${minutes / 60} jam`;
}

export const CROWD: Record<CrowdLevel, string> = {
  closed: 'Sedang tutup', quiet: 'Lagi sepi', moderate: 'Lumayan ramai', busy: 'Lagi ramai', full: 'Lagi penuh',
};
export const TABLE_STATUS: Record<TableStatus, string> = {
  free: 'Kosong', reserved: 'Dipesan', seated: 'Baru duduk', waiting: 'Menunggu makanan',
  eating: 'Makan', bill: 'Minta bon', dirty: 'Perlu dibersihkan',
};
export const ITEM_STATUS: Record<ItemStatus, string> = {
  queued: 'Antre', cooking: 'Dimasak', ready: 'Siap diantar', served: 'Sudah diantar', cancelled: 'Dibatalkan',
};
export const CATEGORY: Record<Category, string> = { starter: 'Pembuka', main: 'Utama', dessert: 'Penutup', drink: 'Minuman' };

export function waitText(wait: number | null | undefined): string {
  if (wait === undefined || wait === null) return 'Hubungi kami, rombongan sebesar ini perlu meja khusus.';
  return wait === 0 ? 'Bisa langsung duduk.' : `Tunggu sekitar ${wait} menit.`;
}
