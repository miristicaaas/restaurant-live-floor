# Restaurant Live Floor

Denah meja, pesanan, dan layar dapur restoran yang berubah bersama secara langsung. Saat tamu memesan dari HP, pesanannya muncul di dapur, meja di denah berganti warna, dan halaman publik memperbarui perkiraan waktu tunggu, semuanya tanpa memuat ulang halaman.

![Satu malam di restoran fiktif Selasar, dijalankan oleh mode simulasi](docs/gambar/simulasi.gif)

[![Uji](https://github.com/miristicaaas/restaurant-live-floor/actions/workflows/uji.yml/badge.svg)](https://github.com/miristicaaas/restaurant-live-floor/actions/workflows/uji.yml)

**Laravel 13, Laravel Reverb (WebSocket), React 19, TypeScript, PostgreSQL 17, Docker**

## Empat layar

| Layar | Alamat | Untuk |
|---|---|---|
| Halaman publik | `/` | Calon tamu: seramai apa, berapa lama menunggu, menu, reservasi |
| Menu di meja | `/meja/…` | Tamu: pindai QR, pesan, panggil pelayan, minta bon |
| Denah | `/staf/denah` | Pelayan dan kasir: status meja, pindah dan gabung meja, pembayaran |
| Dapur | `/staf/dapur` | Koki: antrean pesanan dan menu yang habis |

![Halaman publik dengan tingkat keramaian, denah, jam ramai, menu, dan reservasi](docs/gambar/beranda.jpg)

![Menu di meja dan bon, dibuka dari HP](docs/gambar/hp.jpg)

![Layar dapur](docs/gambar/dapur.jpg)

## Mencoba

Membutuhkan Docker.

```bash
git clone https://github.com/miristicaaas/restaurant-live-floor.git
cd restaurant-live-floor
docker compose up -d --build
```

Buka <http://localhost:8080>, lalu **Staf** dan pilih peran **Manajer**. Tekan **Jalankan simulasi** di denah, dan buka halaman publik di jendela lain untuk melihat keduanya berubah bersama.

Akun contoh: `manajer@contoh.test`, `pelayan@contoh.test`, `dapur@contoh.test`, kata sandi `Demo-12345`. Data contoh disusun ulang setiap kali aplikasi dijalankan.

## Yang dikerjakan aplikasi ini

- **Status meja dihitung, bukan disimpan.** Kosong, dipesan, baru duduk, menunggu makanan, makan, minta bon, dan perlu dibersihkan selalu diturunkan dari data kunjungan, jadi tidak bisa saling bertentangan.
- **Satu meja tidak bisa dipesan dua kali.** Reservasi yang waktunya beririsan ditolak oleh PostgreSQL sendiri lewat *exclusion constraint*, termasuk saat banyak permintaan datang bersamaan.
- **Perkiraan waktu tunggu** dihitung dari lama duduk 30 hari terakhir menurut jumlah tamu dan keadaan setiap meja saat ini.
- **Saran meja** memilih kursi tersisa paling sedikit dan menghindari meja yang segera dipakai reservasi. Bila tidak ada yang cukup, dua meja berdekatan ditawarkan untuk digabung.
- **Ketukan ganda aman.** Setiap pesanan membawa kunci unik, sehingga menekan dua kali saat sinyal lambat tetap menjadi satu pesanan.
- **Sambungan putus tidak menghentikan layar.** Aplikasi beralih bertanya ke server tiap 10 detik, lalu mengejar semua perubahan begitu WebSocket tersambung lagi.
- **Mode simulasi** menjalankan tamu, dapur, dan pelayan lewat layanan yang sama dengan tombol di layar, dengan jam restoran yang dipercepat.

Alasan di balik setiap keputusan ada di [docs/ARSITEKTUR.md](docs/ARSITEKTUR.md).

## Pengujian

GitHub Actions menjalankan semuanya pada setiap perubahan:

| Uji | Isi |
|---|---|
| API | Aturan meja, pesanan, reservasi, hak akses, dan simulasi sehari penuh, dengan PostgreSQL asli |
| Web | Sambungan langsung, warna denah, keranjang, dan jam simulasi |
| Empat layar | Chrome membuka empat layar sekaligus dan memeriksa perubahan di satu layar muncul di layar lain |
| Reservasi bersamaan | Lima putaran, 16 permintaan serentak untuk satu meja: tepat satu berhasil, sisanya ditolak dengan pesan yang jelas |

Menjalankan sendiri, setelah `docker compose up -d`:

```bash
node tests/reservasi-bersamaan.mjs
cd tests && npm install --no-save playwright-core@1 && node alur-browser.mjs   # memakai Chrome yang terpasang
```

## Batasan

- Susunan meja dan daftar menu diisi lewat `api/database/seeders`; layar untuk mengubahnya belum ada.
- Pembayaran hanya dicatat, belum terhubung ke penyedia QRIS atau mesin kartu.
- Satu instalasi untuk satu restoran.

## Lisensi

Kode: [MIT](LICENSE). Foto: CC0, lihat [docs/SUMBER-FOTO.md](docs/SUMBER-FOTO.md). Font: SIL Open Font License. Selasar, tamu, dan semua datanya fiktif.
