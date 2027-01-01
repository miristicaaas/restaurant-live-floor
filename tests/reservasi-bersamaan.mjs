// Membuktikan satu meja tidak bisa dipesan dua kali walaupun semua orang menekan tombol pada saat yang sama.
const BASE = process.env.BASE_URL ?? 'http://localhost:8080';
const REQUESTS = 16;
const ROUNDS = 5;
const PARTY_SIZE = 8; // Hanya satu meja yang cukup untuk delapan orang.

async function client() {
  const response = await fetch(`${BASE}/api/session`);
  const cookies = response.headers.getSetCookie().map((cookie) => cookie.split(';')[0]);
  const token = decodeURIComponent(cookies.find((cookie) => cookie.startsWith('XSRF-TOKEN=')).slice('XSRF-TOKEN='.length));
  return (path, body) => fetch(`${BASE}/api/${path}`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', Cookie: cookies.join('; '), 'X-XSRF-TOKEN': token },
    body: JSON.stringify(body),
  });
}

const { clock } = await (await fetch(`${BASE}/api/public/status`)).json();
const clients = await Promise.all(Array.from({ length: REQUESTS }, client));

// Setiap putaran memakai hari lain, jadi mejanya selalu kosong di awal putaran.
for (let round = 1; round <= ROUNDS; round++) {
  const date = new Date(Date.parse(clock.now) + (round + 2) * 86_400_000).toISOString().slice(0, 10);
  const { slots } = await (await fetch(`${BASE}/api/public/slots?date=${date}&party_size=${PARTY_SIZE}`)).json();
  const slot = slots.find((item) => item.available);
  const started = performance.now();
  const responses = await Promise.all(clients.map((send, index) => send('public/reservations', {
    name: `Tamu ${index + 1}`, phone: '0812 0000 0000', party_size: PARTY_SIZE, starts_at: slot.starts_at,
  })));
  const statuses = responses.map((response) => response.status);
  const booked = statuses.filter((status) => status === 201).length;
  const refused = statuses.filter((status) => status === 409).length;
  console.log(`Putaran ${round}: ${REQUESTS} permintaan bersamaan untuk satu meja. Berhasil: ${booked}, ditolak: ${refused} (${Math.round(performance.now() - started)} ms)`);

  // Yang kalah cepat harus menerima penolakan yang jelas (409), bukan kesalahan server.
  if (booked !== 1 || refused !== REQUESTS - 1) {
    console.error('GAGAL: seharusnya tepat satu berhasil dan sisanya ditolak dengan 409.', statuses);
    process.exit(1);
  }
}
