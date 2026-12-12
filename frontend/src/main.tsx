import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { App } from '@/app/App';
import { createQueryClient } from '@/app/queryClient';
import '@/styles/responsive.css';

/** Simulation de l'API : développement uniquement, jamais dans un build. */
async function startMocks(): Promise<void> {
  if (import.meta.env.DEV && import.meta.env.VITE_API_MOCK === 'true') {
    const { worker } = await import('@/mocks/browser');
    const { authHandlers } = await import('@/mocks/authHandlers');
    await worker.start({ onUnhandledRequest: 'bypass' });
    // Comptes de démonstration d'US-08 : dans le navigateur seulement, les tests gardent les handlers du contrat.
    worker.use(...authHandlers);
  }
}

const queryClient = createQueryClient();

void startMocks().then(() => {
  createRoot(document.getElementById('root')!).render(
    <StrictMode>
      <BrowserRouter>
        <App queryClient={queryClient} />
      </BrowserRouter>
    </StrictMode>,
  );
});
