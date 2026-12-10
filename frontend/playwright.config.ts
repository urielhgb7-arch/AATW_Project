import { defineConfig, devices } from '@playwright/test';

/** US-43 : parcours dans un vrai navigateur, sur les mocks MSW tirés de docs/openapi.yaml. */
export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: process.env.CI ? 1 : 2,
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : [['list']],
  // PW_CHANNEL=chrome joue sur le Chrome déjà installé quand le téléchargement du Chromium de
  // Playwright est indisponible (poste Windows local). En CI la variable est absente : le job
  // installe son propre Chromium.
  use: {
    baseURL: 'http://localhost:5173',
    trace: 'on-first-retry',
    ...(process.env.PW_CHANNEL ? { channel: process.env.PW_CHANNEL } : {}),
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    // US-41 : le parent paie depuis un téléphone de 360 px de large.
    { name: 'mobile-360', use: { ...devices['Desktop Chrome'], viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true } },
  ],
  webServer: {
    command: 'npm run dev',
    url: 'http://localhost:5173',
    reuseExistingServer: !process.env.CI,
    env: { VITE_API_MOCK: 'true' },
    timeout: 120_000,
  },
});
