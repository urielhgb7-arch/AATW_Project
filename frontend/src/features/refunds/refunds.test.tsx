import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HttpResponse, http } from 'msw';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';
import { AppRoutes } from '@/routes/AppRoutes';
import { HomePage } from '@/routes/HomePage';
import { RefundsPage } from './pages/RefundsPage';

function renderWithClient(ui: ReactElement, path = '/') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>{ui}</MemoryRouter>
    </QueryClientProvider>,
  );
}

const me = (role: string, name = 'Admin Alice') => http.get('*/auth/me', () => HttpResponse.json({ id: 1, name, email: 'a@ecole.bj', role }));

const list = http.get('*/refunds', () =>
  HttpResponse.json({
    data: [
      { id: 1, payment_uuid: 'uuid-1', amount: 15000, reason: 'Trop perçu', status: 'requested', requested_by: 'Admin Alice' },
      { id: 2, payment_uuid: 'uuid-2', amount: 20000, reason: 'Erreur', status: 'requested', requested_by: 'Comptable Bob' },
      { id: 3, payment_uuid: 'uuid-3', amount: 10000, reason: 'Doublon', status: 'approved', requested_by: 'Comptable Bob' },
      { id: 4, payment_uuid: 'uuid-4', amount: 5000, reason: 'Annulé', status: 'rejected', requested_by: 'Comptable Bob', rejection_reason: 'Sans justificatif' },
    ],
    meta: { current_page: 1, per_page: 20, total: 4, last_page: 1 },
  }),
);

describe('US-32 — écran des remboursements (US-26)', () => {
  it("l'admin n'approuve pas sa propre demande et voit les libellés français", async () => {
    server.use(me('admin'), list);
    renderWithClient(<RefundsPage />);
    await waitFor(() => expect(screen.getByText('#1')).toBeInTheDocument());
    expect(screen.getAllByRole('button', { name: 'Approuver' })).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: 'Traiter' })).toHaveLength(1);
    expect(screen.getAllByText('Refusé')).toHaveLength(2); // option du filtre + ligne #4
    expect(screen.getByText('(Sans justificatif)')).toBeInTheDocument();
  });

  it('le comptable traite avec une référence et voit le message de conflit', async () => {
    let body: unknown;
    server.use(
      me('accountant', 'Comptable Bob'),
      list,
      http.post('*/refunds/3/process', async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({ message: 'Le transfert Mobile Money n’est pas confirmé par l’opérateur.' }, { status: 409 });
      }),
    );
    renderWithClient(<RefundsPage />);
    await waitFor(() => expect(screen.getByText('#3')).toBeInTheDocument());
    expect(screen.queryByRole('button', { name: 'Approuver' })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Traiter' }));
    expect(await screen.findByText('Veuillez saisir la référence de transfert.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Référence transfert #3'), { target: { value: 'MOMO-42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Traiter' }));
    expect(await screen.findByText('Le transfert Mobile Money n’est pas confirmé par l’opérateur.')).toBeInTheDocument();
    expect(body).toEqual({ provider_ref: 'MOMO-42' });
  });

  it('affiche les erreurs de validation de la demande', async () => {
    server.use(
      me('accountant'),
      list,
      http.post('*/refunds', () =>
        HttpResponse.json({ message: 'Invalide', errors: { amount: ['Le montant dépasse ce qui reste remboursable sur ce paiement (100 FCFA).'] } }, { status: 422 }),
      ),
    );
    renderWithClient(<RefundsPage />);
    fireEvent.change(await screen.findByLabelText('UUID du paiement'), { target: { value: 'uuid-1' } });
    fireEvent.change(screen.getByLabelText('Montant (FCFA)'), { target: { value: '500' } });
    fireEvent.change(screen.getByLabelText('Motif'), { target: { value: 'Trop perçu' } });
    fireEvent.click(screen.getByRole('button', { name: 'Demander le remboursement' }));
    expect(await screen.findByText(/dépasse ce qui reste remboursable/)).toBeInTheDocument();
  });

  it("la route est réservée à l'admin et au comptable, et l'accueil y mène", async () => {
    setToken('jeton');
    server.use(me('secretary', 'Secrétaire'), list);
    renderWithClient(<AppRoutes />, '/remboursements');
    await waitFor(() => expect(screen.queryByRole('heading', { name: 'Remboursements' })).not.toBeInTheDocument());

    server.use(me('accountant', 'Comptable Bob'));
    renderWithClient(<HomePage />);
    expect(await screen.findByRole('link', { name: 'Remboursements' })).toHaveAttribute('href', '/remboursements');
  });
});
