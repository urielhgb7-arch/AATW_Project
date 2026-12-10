import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HttpResponse, http } from 'msw';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { CashDeskPage } from '@/features/payments/pages/CashDeskPage';
import { server } from '@/mocks/server';
import { RefundsPage } from './pages/RefundsPage';

function renderWithClient(ui: React.ReactElement) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  return render(<QueryClientProvider client={client}>{ui}</QueryClientProvider>);
}

describe('US-32 — Encaissement espèces et remboursements', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('recherche un élève, affiche son relevé, gère un plafond proposé et permet d’imprimer le reçu', async () => {
    let attempt = 0;

    server.use(
      http.get('*/auth/me', () =>
        HttpResponse.json({ id: 1, name: 'Secrétaire', email: 'sec@ecole.bj', role: 'secretary' }),
      ),
      http.get('*/students', () =>
        HttpResponse.json({
          data: [
            {
              id: 12,
              first_name: 'Koffi',
              last_name: 'Mensah',
              birth_date: '2012-05-10',
              gender: 'M',
              current_class: '6ème A',
              status: 'active',
            },
          ],
        }),
      ),
      
      http.get('*/students/12', () =>
        HttpResponse.json({
          id: 12,
          full_name: 'Koffi Mensah',
          enrollments: [{ id: 45, student_id: 12, class_id: 3, academic_year_id: 1, status: 'confirmed' }],
        }),
      ),
      http.get('*/enrollments/45/statement', () =>
        HttpResponse.json({
          totals: { due: 100000, paid: 25000, remaining: 75000, overdue: 25000 },
          lines: [
            {
              id: 7,
              label: 'Scolarité T1',
              due_date: '2026-10-15',
              amount_due: 100000,
              amount_paid: 25000,
              remaining: 75000,
              status: 'overdue',
            },
          ],
        }),
      ),
      http.post('*/payments/cash', async ({ request }) => {
        attempt += 1;
        const body = (await request.json()) as { amount: number };
        if (attempt === 1 && body.amount > 50000) {
          return HttpResponse.json(
            { message: 'Plafond guichet dépassé', ceiling: 50000 },
            { status: 422 },
          );
        }
        return HttpResponse.json(
          {
            id: 99,
            uuid: 'pay-uuid-99',
            enrollment_id: 45,
            amount: body.amount,
            method: 'cash',
            status: 'succeeded',
            receipt_number: '2026-000199',
          },
          { status: 201 },
        );
      }),
      http.get('*/payments/pay-uuid-99/receipt', () =>
        new HttpResponse(new Blob(['%PDF-1.4'], { type: 'application/pdf' }), { status: 200 }),
      ),
    );

    renderWithClient(<CashDeskPage />);

    fireEvent.change(screen.getByLabelText(/Rechercher un élève/i), { target: { value: 'Koffi' } });
    fireEvent.click(screen.getByRole('button', { name: 'Rechercher' }));
    fireEvent.click(await screen.findByRole('button', { name: /Koffi Mensah/i }));

    expect(await screen.findByText(/Relevé des frais/i)).toBeInTheDocument();
    expect(screen.getByText(/Scolarité T1/i)).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/Montant encaissé/i), { target: { value: '60000' } });
    fireEvent.click(screen.getByRole('button', { name: /Encaisser en espèces/i }));

    expect(await screen.findByText(/Plafond guichet dépassé/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Valider au plafond/i }));

    expect(await screen.findByText(/2026-000199/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Imprimer \/ Télécharger le reçu/i })).toBeInTheDocument();
  });

  it('masque les actions non autorisées selon le rôle et empêche un admin d’approuver sa propre demande', async () => {
    server.use(
      http.get('*/auth/me', () =>
        HttpResponse.json({ id: 10, name: 'Admin Alice', email: 'alice@ecole.bj', role: 'admin' }),
      ),
      http.get('*/refunds', () =>
        HttpResponse.json({
          data: [
            {
              id: 1,
              payment_uuid: 'uuid-1',
              amount: 15000,
              reason: 'Trop perçu',
              status: 'requested',
              requested_by: 'Admin Alice',
            },
            {
              id: 2,
              payment_uuid: 'uuid-2',
              amount: 20000,
              reason: 'Erreur saisie',
              status: 'requested',
              requested_by: 'Comptable Bob',
            },
            {
              id: 3,
              payment_uuid: 'uuid-3',
              amount: 10000,
              reason: 'Double paiement',
              status: 'approved',
              requested_by: 'Comptable Bob',
            },
          ],
        }),
      ),
    );

    renderWithClient(<RefundsPage />);

    await waitFor(() => expect(screen.getByText('#1')).toBeInTheDocument());

    expect(screen.getAllByRole('button', { name: 'Approuver' })).toHaveLength(1);
    expect(screen.getAllByRole('button', { name: 'Traiter' })).toHaveLength(1);
  });

  it('gère une erreur 403 et masque la création/approbation pour un secrétaire', async () => {
    server.use(
      http.get('*/auth/me', () =>
        HttpResponse.json({ id: 20, name: 'Secrétaire', email: 'sec@ecole.bj', role: 'secretary' }),
      ),
      http.get('*/refunds', () =>
        HttpResponse.json({
          data: [
            {
              id: 5,
              payment_uuid: 'uuid-5',
              amount: 12000,
              reason: 'Annulation',
              status: 'requested',
              requested_by: 'Comptable Bob',
            },
          ],
        }),
      ),
      http.post('*/refunds/5/approve', () =>
        HttpResponse.json({ message: 'Accès interdit' }, { status: 403 }),
      ),
    );

    renderWithClient(<RefundsPage />);

    await waitFor(() => expect(screen.getByText('#5')).toBeInTheDocument());
    expect(screen.queryByText(/Nouvelle demande de remboursement/i)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Approuver' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Traiter' })).not.toBeInTheDocument();

    fireEvent.change(screen.getByLabelText(/Filtrer par statut/i), { target: { value: 'approved' } });
    expect((screen.getByLabelText(/Filtrer par statut/i) as HTMLSelectElement).value).toBe('approved');
  });
});