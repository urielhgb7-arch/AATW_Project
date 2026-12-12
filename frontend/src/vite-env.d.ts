/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_API_URL: string;
  /** « true » : API simulée par MSW (développement uniquement). */
  readonly VITE_API_MOCK?: string;
}
