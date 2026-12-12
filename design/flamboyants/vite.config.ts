import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Maquette du portail : une seule entrée, l'espace et l'écran se lisent dans l'adresse
// (#/parent, #/comptabilite/impayes...).
export default defineConfig({
  plugins: [react()],
  build: { target: 'es2018' },
  server: { port: 5195, host: true },
})
