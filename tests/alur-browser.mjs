// Membuka empat layar sekaligus di Chrome dan memastikan perubahan di satu layar muncul di layar lain tanpa dimuat ulang.
// Memakai data contoh yang baru: jalankan setelah `docker compose up -d`.
import assert from 'node:assert/strict';
import { mkdirSync } from 'node:fs';
import { chromium } from 'playwright-core';

const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const FOLDER = 'tangkapan-layar';
mkdirSync(FOLDER, { recursive: true });

const browser = await chromium.launch({ channel: 'chrome', args: ['--no-proxy-server'] });
const errors = [];
const DESKTOP = { width: 1360, height: 860 };
const PHONE = { width: 390, height: 844 };

async function screen(name, viewport) {
  const page = await (await browser.newContext({ viewport, locale: 'id-ID', deviceScaleFactor: viewport === PHONE ? 2 : 1 })).newPage();
  // Lebih pendek dari jeda polling cadangan (10 detik), jadi yang lulus memang datang lewat WebSocket.
  page.setDefaultTimeout(8_000);
  page.on('pageerror', (error) => errors.push(`${name}: ${error.message}`));
  page.on('console', (message) => { if (message.type() === 'error') errors.push(`${name}: ${message.text()}`); });
  return page;
}
const button = (page, name) => page.getByRole('button', { name, exact: typeof name === 'string' });
const text = (page, value) => page.getByText(value).first();
const shot = async (page, name, fullPage = false) => {
  await page.evaluate(() => {
    document.querySelectorAll('img').forEach((image) => { image.loading = 'eager'; });
    return Promise.all([document.fonts.ready, ...[...document.images].map((image) => image.decode().catch(() => {}))]);
  });
  await page.waitForTimeout(500);
  await page.screenshot({ path: `${FOLDER}/${name}.jpg`, type: 'jpeg', quality: 84, fullPage });
};
const staff = async (name, role) => {
  const page = await screen(name, DESKTOP);
  await page.goto(`${BASE}/staf`);
  await button(page, role).click();
  await button(page, 'Keluar').waitFor();
  return page;
};

const publicPage = await screen('calon tamu', DESKTOP);
await publicPage.goto(BASE);
await publicPage.getByRole('heading', { name: '9 dari 14 meja terisi' }).waitFor();
await shot(publicPage, 'beranda');

const kitchen = await staff('dapur', /^Dapur/);
await button(kitchen, 'Masak semua').first().waitFor();
await shot(kitchen, 'dapur');
assert.equal(await kitchen.getByRole('link', { name: 'Denah' }).count(), 0, 'Dapur tidak boleh melihat denah.');

const waiter = await staff('pelayan', /^Pelayan/);
await text(waiter, 'Tersambung langsung').waitFor();
assert.equal(await button(waiter, 'Jalankan simulasi').count(), 0, 'Hanya manajer yang mengatur simulasi.');
await button(waiter, /^Meja B2,/).click();
await text(waiter, 'Makanan terlambat').waitFor();
await shot(waiter, 'denah');
await button(waiter, 'Tutup').click();

// Dua tamu datang. Sistem menyarankan meja kecil, dan halaman publik ikut berubah.
await button(waiter, 'Tamu baru datang').click();
await button(waiter, /^A3 2 kursi/).click();
await publicPage.getByRole('heading', { name: '10 dari 14 meja terisi' }).waitFor();

// Tamu memindai QR meja A3 dan memesan dari HP.
const link = await waiter.evaluate(async () => (await (await fetch('/api/qr-codes')).json()).tables.find((table) => table.code === 'A3').token);
const guest = await screen('tamu', PHONE);
await guest.goto(`${BASE}/meja/${link}`);
await button(guest, 'Tambah Ayam bakar kecap').click();
await button(guest, 'Tambah Teh lemon').click();
await button(guest, 'Tambah Teh lemon').click();
await shot(guest, 'menu-hp');
await button(guest, /Lihat pesanan/).click();
await guest.getByLabel('Catatan untuk Ayam bakar kecap').fill('Sambal dipisah');
await button(guest, /^Kirim ke dapur/).dblclick(); // Ketukan ganda tidak boleh menjadi dua pesanan.
await text(guest, /sedang disiapkan/).waitFor();

// Dapur memasak; pelayan mengantar; tamu melihat kemajuannya.
const ticket = kitchen.locator('.ticket', { has: kitchen.getByRole('heading', { name: 'A3', exact: true }) });
await ticket.getByText('Sambal dipisah').waitFor();
assert.equal(await ticket.count(), 1, 'Ketukan ganda membuat dua pesanan.');
await ticket.getByRole('button', { name: 'Masak semua' }).click();
await text(guest, 'Dimasak').waitFor();
await ticket.getByRole('button', { name: 'Semua siap' }).click();
const serve = button(waiter, 'Antar');
await serve.nth(1).waitFor();
await serve.first().click();
await serve.nth(1).waitFor({ state: 'detached' });
await serve.click();
await text(guest, /Selamat menikmati/).waitFor();

// Menu habis langsung hilang dari HP tamu.
await kitchen.getByRole('switch', { name: 'Udon udang' }).click();
await button(guest, 'Tambah Udon udang').waitFor({ state: 'detached' });

// Panggilan, bon, pembayaran, dan kebersihan meja.
await button(guest, 'Panggil pelayan').click();
await button(waiter, 'Tamu memanggil, sudah dihampiri').click();
await button(guest, 'Panggil pelayan').waitFor();
await button(guest, 'Minta bon').click();
await guest.getByRole('dialog').getByText('Rp127.050').waitFor(); // (62.000 + 2 x 24.000) + layanan 5% + pajak 10%.
await shot(guest, 'bon-hp');
await button(waiter, 'QRIS').click();
await button(waiter, 'Sudah bersih').click();
await publicPage.getByRole('heading', { name: '9 dari 14 meja terisi' }).waitFor();
await text(guest, /sampaikan nomor meja ini ke pelayan/).waitFor();

// Pindah meja: B2 tidak muat di meja dua kursi, tetapi muat di B3.
await button(waiter, 'Tutup').click();
await button(waiter, /^Meja B2,/).click();
await button(waiter, 'Pindah meja').click();
await text(waiter, 'Ketuk meja tujuan.').waitFor();
assert.equal(await waiter.getByRole('button', { name: /^Meja A4,/ }).getAttribute('aria-disabled'), 'true');
await button(waiter, /^Meja B3,/).click();
await button(waiter, /^Meja B3, Makanan terlambat/).waitFor();
await button(waiter, /^Meja B2, Perlu dibersihkan/).waitFor();

// Reservasi dari halaman publik muncul di layar staf.
await waiter.getByRole('link', { name: 'Reservasi' }).click();
await publicPage.locator('.slots label', { hasText: '19.00' }).click();
await publicPage.getByLabel('Nama').fill('Tamu Uji');
await publicPage.getByLabel('Nomor telepon').fill('0812 0000 9999');
await button(publicPage, 'Pesan meja ini').click();
await publicPage.getByRole('heading', { name: 'Meja Anda sudah dipesan' }).waitFor();
await text(waiter, 'Tamu Uji').waitFor();

// Tidak ada halaman yang melebar di HP.
const manager = await staff('manajer', /^Manajer/);
await manager.setViewportSize(PHONE);
for (const path of ['/', '/staf/denah', '/staf/dapur', '/staf/reservasi', '/staf/qr', `/meja/${link}`]) {
  await manager.goto(BASE + path);
  await manager.locator('h1').waitFor();
  const overflow = await manager.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  assert.ok(overflow <= 0, `${path} melebar ${overflow}px di HP.`);
}

// Simulasi: restoran berjalan sendiri. Bingkainya dipakai untuk GIF di README.
await manager.setViewportSize({ width: 1200, height: 760 });
await manager.goto(`${BASE}/staf/denah`);
await button(manager, 'Ulang dari awal').click();
await text(manager, '29 tamu di 9 dari 14 meja').waitFor();
await button(manager, 'Jalankan simulasi').click();
await button(manager, 'Hentikan').waitFor();
const labels = () => manager.locator('.plan-table').evaluateAll((tables) => tables.map((table) => table.getAttribute('aria-label').replace(/\d+ (mnt|j.*)$/, '')).join());
const before = await labels();
await manager.mouse.move(0, 0);
for (let frame = 0; frame < 45; frame++) {
  await manager.screenshot({ path: `${FOLDER}/simulasi-${String(frame).padStart(2, '0')}.jpg`, type: 'jpeg', quality: 70 });
  await manager.waitForTimeout(500);
}
assert.notEqual(await labels(), before, 'Simulasi tidak mengubah denah.');
await button(manager, 'Hentikan').click();
await button(manager, 'Jalankan simulasi').waitFor();

assert.deepEqual(errors, [], 'Ada kesalahan di konsol browser.');
await browser.close();
console.log('Semua pemeriksaan lolos: empat layar berubah bersama tanpa dimuat ulang.');
