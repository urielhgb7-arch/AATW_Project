import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [react()],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: {
    port: 5173,
    strictPort: true,
    // Les mocks lisent le contrat dans ../docs/openapi.yaml.
    fs: { allow: ['..'] },
  },
  test: {
    environment: 'jsdom',
    // Node 25+ expose un localStorage global qui masque celui de jsdom.
    poolOptions: { forks: { execArgv: ['--no-experimental-webstorage'] } },
    setupFiles: ['./src/test/setup.ts'],
    include: ['src/**/*.test.{ts,tsx}'],
    env: { VITE_API_URL: 'http://localhost:8000/api/v1' },
  },
});
