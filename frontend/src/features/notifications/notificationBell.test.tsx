import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HttpResponse, http } from 'msw';
import { describe, expect, it } from 'vitest';
import { server } from '@/mocks/server';
import { NotificationBell } from './components/NotificationBell';

const url = import.meta.env.VITE_API_URL;

function renderBell() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <NotificationBell />
    </QueryClientProvider>,
  );
}

function mockList() {
  const state = [
    { id: '11111111-1111-4111-8111-111111111111', title: 'Paiement confirmé', body: 'Paiement de 25 000 FCFA reçu pour Koffi.', link: null, read_at: null, created_at: '2026-12-12T10:00:00Z' },
    { id: '22222222-2222-4222-8222-222222222222', title: 'Remboursement effectué', body: 'Un remboursement a été traité.', link: null, read_at: null, created_at: '2026-12-11T10:00:00Z' },
    { id: '33333333-3333-4333-8333-333333333333', title: 'Paiement échoué', body: 'Ancienne notification.', link: null, read_at: '2026-12-10T10:00:00Z', created_at: '2026-12-10T09:00:00Z' },
  ];
  const patched: string[] = [];
  server.use(
    http.get(`${url}/notifications`, () =>
      HttpResponse.json({ data: state, unread_count: state.filter((n) => !n.read_at).length }),
    ),
    http.patch(`${url}/notifications/:id/read`, ({ params }) => {
      const id = String(params.id);
      patched.push(id);
      const item = state.find((n) => n.id === id);
      if (item) item.read_at = '2026-12-12T12:00:00Z';
      return new HttpResponse(null, { status: 204 });
    }),
  );
  return patched;
}

describe('US-42 — cloche de notifications', () => {
  it('affiche le nombre de non-lues et la liste déroulante', async () => {
    mockList();
    renderBell();
    const bell = await screen.findByRole('button', { name: 'Notifications (2 non lues)' });
    expect(bell).toHaveTextContent('2');
    expect(bell).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(bell);
    expect(screen.getByRole('region', { name: 'Liste des notifications' })).toBeInTheDocument();
    expect(screen.getByText('Paiement confirmé')).toBeInTheDocument();
    expect(screen.getByText('12/12/2026')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /^Marquer comme lu/ })).toHaveLength(2);
    fireEvent.keyDown(document, { key: 'Escape' });
    expect(screen.queryByRole('region', { name: 'Liste des notifications' })).not.toBeInTheDocument();
  });

  it('marque une notification comme lue puis met à jour le compteur', async () => {
    const patched = mockList();
    renderBell();
    fireEvent.click(await screen.findByRole('button', { name: 'Notifications (2 non lues)' }));
    fireEvent.click(screen.getByRole('button', { name: 'Marquer comme lu : Paiement confirmé' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Notifications (1 non lue)' })).toBeInTheDocument());
    expect(patched).toEqual(['11111111-1111-4111-8111-111111111111']);
  });

  it('tout marquer comme lu vide le badge', async () => {
    const patched = mockList();
    renderBell();
    fireEvent.click(await screen.findByRole('button', { name: 'Notifications (2 non lues)' }));
    fireEvent.click(screen.getByRole('button', { name: 'Tout marquer comme lu' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Notifications' })).toBeInTheDocument());
    expect(patched.sort()).toEqual(['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222']);
    expect(screen.queryByRole('button', { name: 'Tout marquer comme lu' })).not.toBeInTheDocument();
  });

  it('signale une erreur de chargement', async () => {
    server.use(http.get(`${url}/notifications`, () => HttpResponse.json({ message: 'Erreur' }, { status: 500 })));
    renderBell();
    fireEvent.click(await screen.findByRole('button', { name: 'Notifications' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Impossible de charger les notifications.');
  });
});
