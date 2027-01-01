# Arsitektur

```mermaid
flowchart LR
    P[Halaman publik] & M[Menu di meja] & D[Denah] & K[Dapur] -->|HTTP /api| N[nginx]
    P & M & D & K <-->|WebSocket /app| N
    N --> A[API Laravel]
    N <--> R[Laravel Reverb]
    A --> DB[(PostgreSQL)]
    A -->|jenis data yang berubah| R
    S[Penjadwal: reservasi dan simulasi] --> DB
    S --> R
```

## Perubahan dikirim sebagai tanda, bukan data

Setelah sebuah transaksi selesai, API menyiarkan satu pesan kecil seperti `{"topics": ["floor", "kitchen"]}`. Setiap layar lalu mengambil ulang data yang terpengaruh lewat API.

- **Hak akses hanya diperiksa di satu tempat.** Salurannya publik, tetapi isinya tidak pernah memuat nama tamu, pesanan, atau tagihan.
- **Urutan pesan tidak penting.** Pesan yang terlambat atau hilang tidak bisa membuat layar menampilkan keadaan yang salah, karena data selalu diambil utuh.
- **Biayanya** satu permintaan HTTP tambahan per perubahan. Perubahan yang berdekatan (150 milidetik) digabung.

Bila Reverb mati, permintaan pengguna tetap berhasil (`ShouldRescue`) dan layar beralih bertanya tiap 10 detik.

## Kunjungan adalah pusatnya

```mermaid
erDiagram
    DINING_TABLES ||--o{ VISIT_TABLES : dipakai
    VISITS ||--|{ VISIT_TABLES : menempati
    VISITS ||--o{ ORDERS : memesan
    ORDERS ||--|{ ORDER_ITEMS : berisi
    MENU_ITEMS ||--o{ ORDER_ITEMS : disalin
    DINING_TABLES ||--o{ RESERVATIONS : dipesan
    VISITS |o--o| RESERVATIONS : berasal
```

Satu kunjungan adalah satu rombongan, sejak duduk sampai membayar. Pindah meja berarti mengganti baris `visit_tables`, dan menggabung meja berarti menambahnya; pesanan dan tagihan tidak tersentuh.

Status meja tidak disimpan di kolom mana pun. `Visit::status()` menurunkannya dari pesanan dan waktu yang tercatat, jadi tidak ada keadaan seperti "kosong" tetapi masih punya pesanan.

Nama dan harga menu disalin ke `order_items`, sehingga bon yang berjalan tidak berubah saat harga menu diperbarui.

## Aturan yang dijaga database

Pemeriksaan di kode memberi pesan yang jelas. Database menjadi penjaga terakhir ketika dua permintaan datang pada saat yang sama.

| Aturan | Penjaga |
|---|---|
| Satu meja, satu kunjungan yang berjalan | Indeks unik parsial `WHERE released_at IS NULL` |
| Reservasi meja yang sama tidak beririsan | `EXCLUDE USING gist (dining_table_id WITH =, tsrange(starts_at, ends_at) WITH &&)` |
| Satu ketukan, satu pesanan | `client_key` unik dan kunci baris pada kunjungan |
| Total sama dengan jumlah bagiannya | `CHECK (total = subtotal + service + tax)` |

Saat memesan, meja terkecil yang cukup dicoba lebih dulu. Bila PostgreSQL menolaknya (kode `23P01`), meja berikutnya dicoba. Sebelum menyisipkan, baris meja itu dikunci dulu. Tanpa kunci, *exclusion constraint* tetap mencegah pesanan ganda, tetapi sisipan yang serentak bisa saling menunggu sampai PostgreSQL membatalkannya sebagai *deadlock*, dan tamu melihat kesalahan server, bukan pesan bahwa jamnya penuh. Kuncinya per meja, jadi tamu yang memesan meja berbeda tidak saling menunggu.

Kunci meja selalu diambil dalam urutan `id`, supaya dua pelayan yang memindahkan tamu ke arah berlawanan tidak saling mengunci.

## Perkiraan waktu tunggu

1. Ada meja kosong yang cukup dan tidak segera dipakai reservasi: bisa langsung duduk.
2. Selain itu, untuk setiap meja yang cukup besar: rata-rata lama duduk menurut jumlah tamu, dikurangi lama yang sudah berjalan, ditambah 5 menit membersihkan. Meja yang sudah meminta bon dihitung 10 menit.
3. Hasil terkecil dibulatkan ke atas ke kelipatan 5 menit.

Ini perkiraan sederhana, bukan model statistik. Antrean tamu yang sudah berdiri di depan belum ikut dihitung.

## Jam restoran

Semua aturan membaca `App\Support\Clock`, bukan jam server. Biasanya keduanya sama. Saat simulasi, jam ini berjalan 30 sampai 120 kali lebih cepat, sehingga lama duduk, lama memasak, dan jam reservasi tetap saling cocok tanpa mengubah satu pun catatan waktu. Browser menerima waktu dan kecepatannya, lalu menjalankan sendiri durasi di layar.

Simulasi berjalan di proses penjadwal Laravel setiap dua detik dan memanggil `FloorService`, `OrderService`, serta `ReservationService` yang sama dengan tombol di layar. Kunjungan yang dibuat pengguna tidak ditutup olehnya.

## Keamanan

- Staf memakai sesi cookie HttpOnly dengan perlindungan CSRF. Percobaan masuk dibatasi lima kali dalam lima menit.
- Peran diperiksa per tindakan: dapur memasak, pelayan mengantar, hanya manajer yang mengatur simulasi.
- Token QR (40 karakter) hanya membuka kunjungan yang sedang berjalan di meja itu. Karena QR tercetak tetap, orang yang menyimpan fotonya masih bisa membuka kunjungan berikutnya di meja yang sama. Untuk restoran sungguhan, tambahkan kode singkat yang berganti setiap kunjungan.
- Nomor telepon reservasi hanya terlihat oleh staf.
- Mode peragaan ditolak saat `APP_ENV=production`, dan aplikasi menolak menyala dengan kata sandi bawaan.

## Menjalankan untuk dipakai sungguhan

Buat berkas `.env` di folder utama:

```dotenv
APP_ENV=production
DEMO_MODE=false
DB_PASSWORD=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
SESSION_SECURE_COOKIE=true
```

Pasang HTTPS di depan port 8080 dengan dukungan WebSocket, isi meja dan menu, lalu buat akun pertama:

```bash
docker compose exec api php artisan app:create-user nama@restoran.com "Nama Anda" manager
```
