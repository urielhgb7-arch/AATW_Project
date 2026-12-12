import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '@/app/App';
import { createQueryClient } from '@/app/queryClient';
import { formatAmount } from '@/lib/format';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;
/** Le matcher de Testing Library normalise les espaces insécables du format français. */
const money = (amount: number) => formatAmount(amount).replace(/\s/g, ' ');

const senami = { id: 21, first_name: 'Sènami', last_name: 'Houénou', matricule: 'CEG-25-0021', birth_date: '2013-01-01', gender: 'F' };
const kokou = { id: 22, first_name: 'Kokou', last_name: 'Houénou', matricule: 'CEG-25-0022', birth_date: '2011-03-02', gender: 'M' };
const enrollments = [
  { id: 12, student: senami, class: { id: 7, name: '6e A', level: '6e' }, status: 'confirmed', balance: 200000 },
  { id: 13, student: kokou, class: { id: 8, name: '4e B', level: '4e' }, status: 'confirmed', balance: 0 },
  { id: 14, student: { ...kokou, id: 23, first_name: 'Ancien' }, class: { id: 9, name: '3e C', level: '3e' }, status: 'cancelled', balance: 999 },
];
const fee = (id: number, label: string, due_date: string, amount_paid: number, remaining: number, status: string) => ({ id, label, due_date, amount_due: amount_paid + remaining, amount_paid, remaining, status });
const statements: Record<string, object> = {
  '12': {
    enrollment: enrollments[0],
    lines: [fee(44, 'Inscription', '2026-09-07', 35000, 0, 'paid'), fee(45, 'Scolarité – tranche 1', '2026-10-05', 0, 100000, 'overdue'), fee(46, 'Scolarité – tranche 2', '2027-01-05', 0, 100000, 'pending')],
    totals: { due: 235000, paid: 35000, remaining: 200000, overdue: 100000 },
  },
  '13': {
    enrollment: enrollments[1],
    lines: [fee(50, 'Scolarité', '2026-10-05', 150000, 0, 'paid')],
    totals: { due: 150000, paid: 150000, remaining: 0, overdue: 0 },
  },
};
const payments = [
  { id: 1, uuid: 'aaaa0000-0000-4000-8000-000000000001', student_name: 'Sènami Houénou', method: 'momo', amount: 35000, status: 'succeeded', receipt_number: '2026-000154', paid_at: '2026-09-08T09:00:00Z', created_at: '2026-09-08T08:59:00Z' },
  { id: 2, uuid: 'aaaa0000-0000-4000-8000-000000000002', student_name: 'Sènami Houénou', method: 'momo', amount: 50000, status: 'failed', failure_reason: 'Solde insuffisant.', receipt_number: null, paid_at: null, created_at: '2026-10-09T10:00:00Z' },
  { id: 3, uuid: 'aaaa0000-0000-4000-8000-000000000003', student_name: 'Kokou Houénou', method: 'cash', amount: 150000, status: 'pending', receipt_number: null, paid_at: null, created_at: '2026-10-01T10:00:00Z' },
];
const meta = (page: number, last: number) => ({ current_page: page, per_page: 20, total: 40, last_page: last });

interface Options {
  role?: string;
  path?: string;
  enrollments?: object[];
  receipt?: () => Response;
  lastPage?: number;
  failEnrollments?: boolean;
}

function setup(options: Options = {}) {
  const calls = { enrollments: 0, receipts: [] as string[], paymentPages: [] as string[] };
  setToken('jeton');
  server.use(
    http.get(url('/auth/me'), () => HttpResponse.json({ id: 1, name: 'Mawuli Houénou', email: 'mawuli@exemple.test', phone: '+22996104522', role: options.role ?? 'guardian', guardian_id: 9 })),
    http.get(url('/enrollments'), () => {
      calls.enrollments += 1;
      return options.failEnrollments ? HttpResponse.json({ message: 'Accès refusé.' }, { status: 403 }) : HttpResponse.json({ data: options.enrollments ?? enrollments, meta: meta(1, 1) });
    }),
    http.get(url('/enrollments/:id/statement'), ({ params }) => {
      const statement = statements[String(params.id)];
      return statement ? HttpResponse.json(statement) : HttpResponse.json({ message: 'Accès refusé.' }, { status: 403 });
    }),
    http.get(url('/payments'), ({ request }) => {
      const page = new URL(request.url).searchParams.get('page') ?? '1';
      calls.paymentPages.push(page);
      return HttpResponse.json({ data: payments, meta: meta(Number(page), options.lastPage ?? 1) });
    }),
    http.get(url('/payments/:uuid/receipt'), ({ params }) => {
      calls.receipts.push(String(params.uuid));
      return options.receipt ? options.receipt() : new HttpResponse(new Blob(['%PDF-1.4']), { headers: { 'Content-Type': 'application/pdf' } });
    }),
  );
  render(
    <MemoryRouter initialEntries={[options.path ?? '/espace-parent']}>
      <App queryClient={createQueryClient()} />
    </MemoryRouter>,
  );
  return calls;
}

const card = async (name: string) => within(await screen.findByRole('heading', { name })).getByText(name).closest('li') as HTMLElement;

afterEach(() => vi.restoreAllMocks());

describe('US-31 — accueil', () => {
  it('affiche une carte par enfant inscrit, avec classe, solde et prochaine échéance', async () => {
    setup();
    const first = await card('Sènami Houénou');
    await within(first).findByText(/Solde restant/);
    expect(first).toHaveTextContent('6e A');
    expect(first).toHaveTextContent('CEG-25-0021');
    expect(first).toHaveTextContent(`${money(35000)} réglés sur ${money(235000)}`);
    expect(first).toHaveTextContent(`${money(100000)} en retard`);
    expect(first).toHaveTextContent(`Solde restant : ${money(200000)}`);
    expect(first).toHaveTextContent(`Prochaine échéance : 05/10/2026 (Scolarité – tranche 1, ${money(100000)})`);

    const second = await card('Kokou Houénou');
    await within(second).findByText('Tout est réglé.');
    expect(within(second).getByRole('button', { name: /Payer pour Kokou/ })).toBeDisabled();
    expect(screen.queryByText('Ancien Houénou')).not.toBeInTheDocument();
    expect(screen.getByText(/Reste à régler pour la famille/)).toHaveTextContent(`Reste à régler pour la famille : ${money(200000)}`);
  });

  it('ouvre le paiement Mobile Money d’un enfant avec le téléphone du compte', async () => {
    setup();
    const first = await card('Sènami Houénou');
    const pay = await within(first).findByRole('button', { name: /Payer pour Sènami/ });
    await waitFor(() => expect(pay).toBeEnabled());
    fireEvent.click(pay);
    const dialog = await screen.findByRole('dialog', { name: 'Payer par Mobile Money' });
    expect(within(dialog).getByLabelText('Montant (FCFA)')).toHaveValue('200000');
    expect(within(dialog).getByLabelText('Numéro Mobile Money')).toHaveValue('+22996104522');
  });

  it('annonce qu’aucun enfant n’est inscrit', async () => {
    setup({ enrollments: [] });
    expect(await screen.findByText('Aucun enfant inscrit pour le moment.')).toBeInTheDocument();
  });

  it('signale une erreur de chargement des enfants', async () => {
    setup({ failEnrollments: true });
    expect(await screen.findByRole('alert')).toHaveTextContent('Impossible de charger vos enfants');
  });
});

describe('US-31 — relevé', () => {
  it('ouvre le relevé d’un enfant depuis sa carte', async () => {
    setup();
    const first = await card('Sènami Houénou');
    fireEvent.click(await within(first).findByRole('link', { name: 'Relevé de Sènami Houénou' }));

    expect(await screen.findByRole('heading', { name: 'Relevé de Sènami Houénou' })).toBeInTheDocument();
    const table = within(await screen.findByRole('table'));
    expect(table.getByRole('row', { name: /Scolarité – tranche 1.*En retard/ })).toBeInTheDocument();
    expect(table.getByRole('row', { name: /Inscription.*Réglé/ })).toBeInTheDocument();
    expect(table.getByRole('row', { name: /Total/ })).toHaveTextContent(money(200000));
    // Un bouton « Payer » seulement pour les frais encore dus.
    expect(table.getAllByRole('button', { name: /^Payer /u })).toHaveLength(2);
    expect(table.queryByRole('button', { name: 'Payer Inscription' })).not.toBeInTheDocument();
  });

  it('propose de payer une ligne précise, ou tout le solde', async () => {
    setup({ path: '/espace-parent/enfants/12' });
    await screen.findByRole('table');
    fireEvent.click(screen.getByRole('button', { name: 'Payer Scolarité – tranche 1' }));
    const dialog = await screen.findByRole('dialog', { name: 'Payer par Mobile Money' });
    expect(within(dialog).getByLabelText('Montant (FCFA)')).toHaveValue('100000');
    fireEvent.click(within(dialog).getByRole('button', { name: 'Annuler' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());

    fireEvent.click(screen.getByRole('button', { name: 'Payer le solde' }));
    expect(within(await screen.findByRole('dialog')).getByLabelText('Montant (FCFA)')).toHaveValue('200000');
  });

  it('affiche le refus (403) d’un relevé qui n’est pas celui d’un de ses enfants', async () => {
    setup({ path: '/espace-parent/enfants/99' });
    expect(await screen.findByRole('alert')).toHaveTextContent('Ce relevé ne concerne pas l’un de vos enfants.');
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('revient à la liste des enfants', async () => {
    setup({ path: '/espace-parent/enfants/13' });
    await screen.findByRole('table');
    fireEvent.click(screen.getByRole('link', { name: '← Mes enfants' }));
    expect(await screen.findByRole('heading', { name: 'Mes enfants' })).toBeInTheDocument();
  });
});

describe('US-31 — historique et reçus', () => {
  it('liste les paiements, du plus récent au plus ancien, avec un reçu par paiement réussi', async () => {
    setup({ path: '/espace-parent/historique' });
    const rows = within(await screen.findByRole('table')).getAllByRole('row').slice(1);
    expect(rows).toHaveLength(3);
    expect(rows[0]).toHaveTextContent('09/10/2026');
    expect(rows[0]).toHaveTextContent('Échoué (Solde insuffisant.)');
    expect(rows[1]).toHaveTextContent('01/10/2026');
    expect(rows[2]).toHaveTextContent('08/09/2026');
    expect(rows[2]).toHaveTextContent('Mobile Money');
    expect(screen.getAllByRole('button', { name: /^Reçu / })).toHaveLength(1);
    expect(screen.getByRole('button', { name: 'Reçu 2026-000154 de Sènami Houénou' })).toBeInTheDocument();
  });

  it('télécharge le reçu du paiement choisi', async () => {
    URL.createObjectURL = vi.fn(() => 'blob:recu');
    URL.revokeObjectURL = vi.fn();
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    const calls = setup({ path: '/espace-parent/historique' });
    fireEvent.click(await screen.findByRole('button', { name: /Reçu 2026-000154/ }));
    await waitFor(() => expect(click).toHaveBeenCalled());
    expect(calls.receipts).toEqual(['aaaa0000-0000-4000-8000-000000000001']);
  });

  it('explique quand le reçu n’est pas disponible', async () => {
    const calls = setup({ path: '/espace-parent/historique', receipt: () => HttpResponse.json({ message: 'Pas de reçu.' }, { status: 409 }) });
    fireEvent.click(await screen.findByRole('button', { name: /Reçu 2026-000154/ }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Le reçu n’est pas disponible');
    expect(calls.receipts).toHaveLength(1);
  });

  it('pagine l’historique', async () => {
    const calls = setup({ path: '/espace-parent/historique', lastPage: 2 });
    await screen.findByText('Page 1 sur 2');
    expect(screen.getByRole('button', { name: 'Précédent' })).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: 'Suivant' }));
    await screen.findByText('Page 2 sur 2');
    expect(calls.paymentPages).toEqual(['1', '2']);
    expect(screen.getByRole('button', { name: 'Suivant' })).toBeDisabled();
  });
});

describe('US-31 — profil et accès', () => {
  it('montre les coordonnées du parent connecté', async () => {
    setup({ path: '/espace-parent/profil' });
    expect(await screen.findByRole('heading', { name: 'Mon profil' })).toBeInTheDocument();
    // Le nom figure aussi dans l'en-tête (US-42) : on le cherche dans la fiche du profil.
    expect((await screen.findAllByText('Mawuli Houénou')).some((element) => element.tagName === 'DD')).toBe(true);
    expect(screen.getByText('mawuli@exemple.test')).toBeInTheDocument();
    expect(screen.getByText('+22996104522')).toBeInTheDocument();
  });

  it('permet de naviguer entre les pages de l’espace', async () => {
    setup();
    await screen.findByRole('heading', { name: 'Mes enfants' });
    const nav = within(screen.getByRole('navigation', { name: 'Espace parent' }));
    fireEvent.click(nav.getByRole('link', { name: 'Historique' }));
    expect(await screen.findByRole('heading', { name: 'Historique des paiements' })).toBeInTheDocument();
    fireEvent.click(nav.getByRole('link', { name: 'Profil' }));
    expect(await screen.findByRole('heading', { name: 'Mon profil' })).toBeInTheDocument();
    expect(nav.getByRole('link', { name: 'Profil' })).toHaveAttribute('aria-current', 'page');
  });

  it.each(['admin', 'accountant', 'secretary'])('refuse le rôle %s sans charger d’enfants', async (role) => {
    const calls = setup({ role });
    expect(await screen.findByRole('alert')).toHaveTextContent('réservé aux parents');
    await waitFor(() => expect(calls.enrollments).toBe(0));
  });
});
