import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [react()],
  build: { assetsInlineLimit: 0 }, // CSP hanya mengizinkan berkas dari alamat sendiri, bukan data: URI.
  server: {
    proxy: {
      '/api': 'http://127.0.0.1:8000',
      '/app': { target: 'ws://127.0.0.1:8080', ws: true },
    },
  },
  test: { environment: 'jsdom', globals: true },
});
