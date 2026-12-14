import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  base: './',
  server: { host: '127.0.0.1', port: 5173, strictPort: true, // Host is kept as the browser sees it so the API's Origin check passes in dev
    proxy: { '/api': { target: 'http://127.0.0.1:8773', headers: { host: '127.0.0.1:5173' } } } },
  test: { include: ['src/**/*.test.ts'] },
});
