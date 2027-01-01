/** Kesalahan dari server, lengkap dengan pesan per kolom dan rincian aturan bisnis. */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    message: string,
    readonly errors: Record<string, string[]> = {},
    readonly details: unknown[] = [],
  ) {
    super(message);
  }
}

function csrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
  return match?.[1] ? decodeURIComponent(match[1]) : '';
}

const FALLBACK: Record<number, string> = {
  0: 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.',
  401: 'Sesi Anda sudah berakhir. Silakan masuk kembali.',
  403: 'Anda tidak memiliki akses ke tindakan ini.',
  404: 'Data tidak ditemukan.',
  413: 'Berkas terlalu besar.',
  419: 'Halaman terlalu lama terbuka. Muat ulang lalu coba lagi.',
  429: 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
};

async function send(method: string, path: string, body?: unknown): Promise<Response> {
  try {
    return await fetch(`/api/${path}`, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': csrfToken() }),
        // Untuk FormData, browser sendiri yang mengisi Content-Type beserta pembatasnya.
        ...(method === 'GET' || body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
      },
      body: body === undefined || body instanceof FormData ? body : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, FALLBACK[0]!);
  }
}

export async function request<T>(method: 'GET' | 'POST' | 'PUT', path: string, body?: unknown): Promise<T> {
  let response = await send(method, path, body);
  if (response.status === 419) {
    // Token CSRF kedaluwarsa: ambil yang baru, lalu ulangi satu kali.
    await send('GET', 'session');
    response = await send(method, path, body);
  }
  const json = await response.json().catch(() => null);
  if (!response.ok) {
    // Pesan bawaan framework berbahasa Inggris, jadi status umum memakai pesan sendiri.
    const useServerMessage = [403, 409, 422, 429].includes(response.status) && json?.message && !/^(This action|Too Many)/.test(json.message);
    const message = useServerMessage ? json.message : (FALLBACK[response.status] ?? 'Terjadi kesalahan pada server. Coba lagi nanti.');
    throw new ApiError(response.status, message, json?.errors, json?.details);
  }
  return json as T;
}

export const get = <T>(path: string, params: Record<string, string | number | undefined> = {}) => {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') query.set(key, String(value));
  }
  const text = query.toString();
  return request<T>('GET', text ? `${path}?${text}` : path);
};
export const post = <T>(path: string, body: unknown = {}) => request<T>('POST', path, body);
export const put = <T>(path: string, body: unknown) => request<T>('PUT', path, body);
