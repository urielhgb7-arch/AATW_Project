import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router-dom';
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '@/app/App';
import { createQueryClient } from '@/app/queryClient';
import { formatAmount as format } from '@/lib/format';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;
const overview = {
  amount_due: 42730000,
  amount_paid: 22640000,
  collection_rate: 0.5298,
  amount_overdue: 1286500,
  students_overdue: 15,
  enrolled_students: 150,
  refunds_processed: 15000,
  by_method: { momo: 16300800, cash: 6339200 },
  by_fee_kind: { tuition: 13905000 },
};
const years = [{ id: 1, label: '2026-2027' }, { id: 2, label: '2025-2026' }];
const classes = [
  { id: 7, name: '6e A', academic_year_id: 1 },
  { id: 9, name: '5e B', academic_year_id: 2 },
];

let calls: Record<string, URLSearchParams[]>;

function mockApi(role = 'admin') {
  calls = {};
  const record = (name: string, request: Request) => (calls[name] ??= []).push(new URL(request.url).searchParams);
  server.use(
    http.get(url('/auth/me'), () => HttpResponse.json({ id: 1, name: 'Test', role })),
    http.get(url('/academic-years'), () => HttpResponse.json({ data: years })),
    http.get(url('/classes'), () => HttpResponse.json({ data: classes })),
    http.get(url('/stats/overview'), ({ request }) => (record('overview', request), HttpResponse.json(overview))),
    http.get(url('/stats/payments-timeline'), ({ request }) => (
      record('timeline', request),
      HttpResponse.json({ data: [{ period: '2026-11-16', amount: 3220000, count: 64 }] })
    )),
    http.get(url('/stats/collection-by-class'), ({ request }) => (
      record('byClass', request),
      HttpResponse.json({ data: [{ class_id: 7, class_name: '6e A', amount_due: 7700000, amount_paid: 4158000, collection_rate: 0.54 }] })
    )),
    http.get(url('/stats/export'), ({ request }) => (
      record('export', request),
      new HttpResponse(new Blob(['xlsx']), { headers: { 'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } })
    )),
  );
}

function renderDashboard() {
  setToken('jeton');
  render(
    <MemoryRouter initialEntries={['/tableau-de-bord']}>
      <App queryClient={createQueryClient()} />
    </MemoryRouter>,
  );
}

/** Montant tel que lu après normalisation des espaces par Testing Library. */
const formatAmount = (amount: number) => format(amount).replace(/\s/g, ' ');
const last = (name: string) => calls[name]?.at(-1);
const card = (title: string) => screen.getByRole('article', { name: title });

// Précharge la page (React.lazy + Recharts) : le premier import dépasse sinon le délai d'un test.
beforeAll(() => import('./pages/DashboardPage'), 30_000);
beforeAll(() => {
  globalThis.ResizeObserver ??= class {
    observe() {}
    unobserve() {}
    disconnect() {}
  } as unknown as typeof ResizeObserver;
});
beforeEach(() => mockApi());

describe('US-40 — cartes', () => {
  it('affiche les indicateurs de /stats/overview', async () => {
    renderDashboard();
    await screen.findByRole('article', { name: 'Encaissé' });
    await waitFor(() => expect(card('Encaissé')).toHaveTextContent(formatAmount(22640000)));
    expect(card('Taux de recouvrement')).toHaveTextContent('53 %');
    expect(card('Reste à encaisser')).toHaveTextContent(formatAmount(42730000 - 22640000));
    expect(card('En retard')).toHaveTextContent(formatAmount(1286500));
    expect(card('En retard')).toHaveTextContent('15 élèves');
  });
});

describe('US-40 — graphiques Recharts', () => {
  it('affiche les trois graphiques et leurs données', async () => {
    renderDashboard();
    for (const title of ['Recettes dans le temps', 'Recouvrement par classe', 'Répartition par mode de paiement']) {
      const section = await screen.findByRole('region', { name: title });
      await waitFor(() => expect(section.querySelector('.recharts-responsive-container')).not.toBeNull());
    }
    expect(within(screen.getByRole('region', { name: 'Recettes dans le temps' })).getByText(formatAmount(3220000))).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Recouvrement par classe' })).getByText('54 %')).toBeInTheDocument();
    expect(within(screen.getByRole('region', { name: 'Répartition par mode de paiement' })).getByText('Mobile Money')).toBeInTheDocument();
  });

  it('change le pas de la série temporelle', async () => {
    renderDashboard();
    fireEvent.change(await screen.findByLabelText('Pas'), { target: { value: 'month' } });
    await waitFor(() => expect(last('timeline')?.get('granularity')).toBe('month'));
  });
});

describe('US-40 — filtres année, classe, période', () => {
  it('transmet les filtres aux indicateurs et aux graphiques', async () => {
    renderDashboard();
    await screen.findByRole('option', { name: '2025-2026' });
    fireEvent.change(screen.getByLabelText('Année'), { target: { value: '2' } });
    expect(within(screen.getByLabelText('Classe')).queryByRole('option', { name: '6e A' })).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Classe'), { target: { value: '9' } });
    fireEvent.change(screen.getByLabelText('Du'), { target: { value: '2025-10-01' } });
    fireEvent.change(screen.getByLabelText('Au'), { target: { value: '2025-10-31' } });
    await waitFor(() => expect(last('overview')?.toString()).toBe('academic_year_id=2&class_id=9&from=2025-10-01&to=2025-10-31'));
    await waitFor(() => expect(last('byClass')?.get('academic_year_id')).toBe('2'));
    expect(last('timeline')?.get('from')).toBe('2025-10-01');
  });

  it('refuse une période inversée', async () => {
    renderDashboard();
    fireEvent.change(await screen.findByLabelText('Du'), { target: { value: '2026-11-30' } });
    fireEvent.change(screen.getByLabelText('Au'), { target: { value: '2026-11-01' } });
    expect(screen.getByText('La date de début doit précéder la date de fin.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Exporter (.xlsx)' })).toBeDisabled();
  });
});

describe('US-40 — export', () => {
  it('télécharge GET /stats/export avec les filtres actifs', async () => {
    URL.createObjectURL = vi.fn(() => 'blob:export');
    URL.revokeObjectURL = vi.fn();
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    renderDashboard();
    await screen.findByRole('option', { name: '6e A' });
    fireEvent.change(screen.getByLabelText('Classe'), { target: { value: '7' } });
    fireEvent.change(screen.getByLabelText('Rapport'), { target: { value: 'overdue' } });
    fireEvent.click(screen.getByRole('button', { name: 'Exporter (.xlsx)' }));
    await waitFor(() => expect(last('export')?.toString()).toBe('report=overdue&format=xlsx&class_id=7'));
    expect(click).toHaveBeenCalled();
  });

  it('signale un export en échec', async () => {
    server.use(http.get(url('/stats/export'), () => HttpResponse.json({ message: '' }, { status: 500 })));
    renderDashboard();
    fireEvent.click(await screen.findByRole('button', { name: 'Exporter (.xlsx)' }));
    expect(await screen.findByText('L’export a échoué. Réessayez.')).toBeInTheDocument();
  });
});

describe('US-40 — droits', () => {
  it('accountant accède au tableau de bord', async () => {
    mockApi('accountant');
    renderDashboard();
    await waitFor(() => expect(card('Encaissé')).toHaveTextContent(formatAmount(22640000)));
  });

  it.each(['secretary', 'guardian'])('%s n’y accède pas et aucune statistique n’est demandée', async (role) => {
    mockApi(role);
    renderDashboard();
    expect(await screen.findByText('Le tableau de bord est réservé à l’administration et à la comptabilité.')).toBeInTheDocument();
    expect(calls.overview).toBeUndefined();
  });
});
