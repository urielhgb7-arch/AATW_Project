import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it } from 'vitest';
import { App } from '@/app/App';
import { createQueryClient } from '@/app/queryClient';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';
import { settingsPaths } from '@/routes/paths';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;
const page = <T,>(data: T[]) => HttpResponse.json({ data, meta: { current_page: 1, per_page: 100, total: data.length, last_page: 1 } });

const years = [
  { id: 1, label: '2026-2027', start_date: '2026-09-07', end_date: '2027-06-30', is_current: true },
  { id: 2, label: '2025-2026', start_date: '2025-09-08', end_date: '2026-06-30', is_current: false },
];
const classes = [{ id: 7, name: '6e A', level: '6e', capacity: 30, academic_year_id: 1, enrolled_count: 28 }];
const feeTypes = [{ id: 3, code: 'CANTINE', label: 'Cantine', kind: 'general', is_mandatory: false }];
const schedules = [{ id: 5, fee_type_id: 3, level: '6e', academic_year_id: 1, amount: 45000, fee_type: feeTypes[0] }];
const tranches = [
  { id: 11, academic_year_id: 1, level: '6e', rank: 1, percentage: 40, due_date: '2026-09-30' },
  { id: 12, academic_year_id: 1, level: '6e', rank: 2, percentage: 30, due_date: '2027-01-15' },
  { id: 13, academic_year_id: 1, level: '6e', rank: 3, percentage: 30, due_date: '2027-04-30' },
];

function useRole(role: string) {
  server.use(http.get(url('/auth/me'), () => HttpResponse.json({ id: 1, name: 'Test', email: 't@exemple.test', role })));
}

function renderAt(path: string) {
  setToken('jeton');
  render(
    <MemoryRouter initialEntries={[path]}>
      <App queryClient={createQueryClient()} />
    </MemoryRouter>,
  );
}

const type = (label: string | RegExp, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const dialog = () => screen.getByRole('dialog');
const save = () => fireEvent.click(within(dialog()).getByRole('button', { name: 'Enregistrer' }));

beforeEach(() => {
  useRole('admin');
  server.use(
    http.get(url('/academic-years'), () => page(years)),
    http.get(url('/classes'), () => page(classes)),
    http.get(url('/fee-types'), () => page(feeTypes)),
    http.get(url('/fee-schedules'), () => page(schedules)),
    http.get(url('/installment-plans'), () => page(tranches)),
  );
});

describe('US-19 — 5 listes', () => {
  it.each([
    [settingsPaths.years, 'Années scolaires', '2025-2026'],
    [settingsPaths.classes, 'Classes', '6e A'],
    [settingsPaths.feeTypes, 'Types de frais', 'CANTINE'],
    [settingsPaths.feeSchedules, 'Barèmes', '45 000 FCFA'],
    [settingsPaths.installmentPlans, 'Plans de tranches', '30/04/2027'],
  ])('%s affiche la liste « %s »', async (path, title, cell) => {
    renderAt(path);
    expect(await screen.findByRole('heading', { name: title })).toBeInTheDocument();
    expect(await screen.findByText(cell)).toBeInTheDocument();
  });

  it('/parametres ouvre les années', async () => {
    renderAt('/parametres');
    expect(await screen.findByRole('heading', { name: 'Années scolaires' })).toBeInTheDocument();
  });
});

describe('US-19 — 5 formulaires', () => {
  it('année : erreurs sous chaque champ, puis création', async () => {
    let body: unknown;
    server.use(http.post(url('/academic-years'), async ({ request }) => ((body = await request.json()), HttpResponse.json(years[0], { status: 201 }))));
    renderAt(settingsPaths.years);
    fireEvent.click(await screen.findByRole('button', { name: 'Ajouter une année' }));
    save();
    expect(screen.getByLabelText('Libellé')).toHaveAccessibleDescription('Ce champ est obligatoire.');
    expect(screen.getByLabelText('Début')).toHaveAccessibleDescription('Ce champ est obligatoire.');
    type('Libellé', '2027-2028');
    type('Début', '2027-09-06');
    type('Fin', '2027-06-30');
    save();
    expect(screen.getByLabelText('Fin')).toHaveAccessibleDescription('La fin doit être postérieure au début.');
    type('Fin', '2028-06-30');
    save();
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(body).toEqual({ label: '2027-2028', start_date: '2027-09-06', end_date: '2028-06-30', is_current: false });
  });

  it('classe : affiche sous le champ les erreurs 422 du serveur', async () => {
    server.use(http.post(url('/classes'), () => HttpResponse.json({ message: 'Données invalides.', errors: { name: ['Cette classe existe déjà.'] } }, { status: 422 })));
    renderAt(settingsPaths.classes);
    fireEvent.click(await screen.findByRole('button', { name: 'Ajouter une classe' }));
    type('Nom', '6e A');
    type('Niveau', '6e');
    type('Capacité', '0');
    type('Année scolaire', '1');
    save();
    expect(screen.getByLabelText('Capacité')).toHaveAccessibleDescription('Saisissez un nombre entier supérieur ou égal à 1.');
    type('Capacité', '30');
    save();
    await waitFor(() => expect(screen.getByLabelText('Nom')).toHaveAccessibleDescription('Cette classe existe déjà.'));
  });

  it('classe : modification par PUT', async () => {
    let body: unknown;
    server.use(http.put(url('/classes/7'), async ({ request }) => ((body = await request.json()), HttpResponse.json(classes[0]))));
    renderAt(settingsPaths.classes);
    fireEvent.click(await screen.findByRole('button', { name: 'Modifier 6e A' }));
    type('Capacité', '32');
    save();
    await waitFor(() => expect(body).toEqual({ name: '6e A', level: '6e', academic_year_id: 1, capacity: 32 }));
  });

  it('type de frais : création avec nature et caractère', async () => {
    let body: unknown;
    server.use(http.post(url('/fee-types'), async ({ request }) => ((body = await request.json()), HttpResponse.json(feeTypes[0], { status: 201 }))));
    renderAt(settingsPaths.feeTypes);
    fireEvent.click(await screen.findByRole('button', { name: 'Ajouter un type de frais' }));
    save();
    expect(screen.getByLabelText('Nature')).toHaveAccessibleDescription('Ce champ est obligatoire.');
    type('Code', 'transport');
    type('Libellé', 'Transport');
    type('Nature', 'general');
    fireEvent.click(screen.getByLabelText('Obligatoire'));
    save();
    await waitFor(() => expect(body).toEqual({ code: 'TRANSPORT', label: 'Transport', kind: 'general', is_mandatory: false }));
  });

  it('barème : montant entier en FCFA', async () => {
    let body: unknown;
    server.use(http.post(url('/fee-schedules'), async ({ request }) => ((body = await request.json()), HttpResponse.json(schedules[0], { status: 201 }))));
    renderAt(settingsPaths.feeSchedules);
    fireEvent.click(await screen.findByRole('button', { name: 'Ajouter un barème' }));
    type('Type de frais', '3');
    type('Niveau', '5e');
    type('Année scolaire', '1');
    type('Montant (FCFA)', '45 000,5');
    save();
    expect(screen.getByLabelText('Montant (FCFA)')).toHaveAccessibleDescription('Saisissez un montant entier en FCFA.');
    type('Montant (FCFA)', '45 000');
    save();
    await waitFor(() => expect(body).toEqual({ fee_type_id: 3, level: '5e', academic_year_id: 1, amount: 45000 }));
  });
});

describe('US-19 — plans de tranches', () => {
  it('affiche la somme en direct et bloque l’envoi tant qu’elle ne fait pas 100 %', async () => {
    let body: unknown;
    server.use(http.post(url('/installment-plans'), async ({ request }) => ((body = await request.json()), HttpResponse.json({ data: tranches }, { status: 201 }))));
    renderAt(settingsPaths.installmentPlans);
    fireEvent.click(await screen.findByRole('button', { name: 'Définir un plan' }));
    type('Année scolaire', '1');
    type('Niveau', '5e');
    type('Pourcentage tranche 1', '33,33');
    type('Date limite tranche 1', '2026-09-30');
    expect(screen.getByRole('status')).toHaveTextContent('Total : 33,33 % — le total doit faire 100 % pour enregistrer.');
    expect(within(dialog()).getByRole('button', { name: 'Enregistrer' })).toBeDisabled();

    fireEvent.click(screen.getByRole('button', { name: 'Ajouter une tranche' }));
    fireEvent.click(screen.getByRole('button', { name: 'Ajouter une tranche' }));
    type('Pourcentage tranche 2', '33,33');
    type('Date limite tranche 2', '2027-01-15');
    type('Pourcentage tranche 3', '33,333');
    type('Date limite tranche 3', '2027-04-30');
    expect(within(dialog()).getByRole('button', { name: 'Enregistrer' })).toBeDisabled();

    type('Pourcentage tranche 3', '33,34');
    expect(screen.getByRole('status')).toHaveTextContent('Total : 100 %');
    save();
    await waitFor(() =>
      expect(body).toEqual({
        academic_year_id: 1,
        level: '5e',
        installments: [
          { rank: 1, percentage: 33.33, due_date: '2026-09-30' },
          { rank: 2, percentage: 33.33, due_date: '2027-01-15' },
          { rank: 3, percentage: 33.34, due_date: '2027-04-30' },
        ],
      }),
    );
  });

  it('modifie un plan existant avec ses tranches', async () => {
    renderAt(settingsPaths.installmentPlans);
    fireEvent.click(await screen.findByRole('button', { name: /^Modifier la tranche 1 6e/ }));
    expect(screen.getByLabelText('Pourcentage tranche 3')).toHaveValue('30');
    expect(screen.getByRole('status')).toHaveTextContent('Total : 100 %');
    type('Date limite tranche 2', '2026-09-01');
    save();
    expect(screen.getByLabelText('Date limite tranche 2')).toHaveAccessibleDescription('Doit suivre la tranche précédente.');
  });
});

describe('US-19 — suppression', () => {
  it('affiche un message clair quand la suppression est refusée (409)', async () => {
    server.use(http.delete(url('/classes/7'), () => HttpResponse.json({ message: 'Des élèves sont inscrits dans cette classe.' }, { status: 409 })));
    renderAt(settingsPaths.classes);
    fireEvent.click(await screen.findByRole('button', { name: 'Supprimer 6e A' }));
    fireEvent.click(screen.getByRole('button', { name: 'Confirmer la suppression' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Suppression impossible : Des élèves sont inscrits dans cette classe.');
  });

  it('supprime après confirmation', async () => {
    let deleted = false;
    server.use(http.delete(url('/fee-types/3'), () => ((deleted = true), new HttpResponse(null, { status: 204 }))));
    renderAt(settingsPaths.feeTypes);
    fireEvent.click(await screen.findByRole('button', { name: 'Supprimer Cantine' }));
    expect(deleted).toBe(false);
    fireEvent.click(screen.getByRole('button', { name: 'Confirmer la suppression' }));
    await waitFor(() => expect(deleted).toBe(true));
  });
});

describe('US-19 — droits', () => {
  it.each(['accountant', 'secretary'])('%s consulte sans pouvoir modifier', async (role) => {
    useRole(role);
    renderAt(settingsPaths.classes);
    expect(await screen.findByText('6e A')).toBeInTheDocument();
    expect(await screen.findByText(/Consultation seule/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ajouter une classe' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Modifier|Supprimer/ })).not.toBeInTheDocument();
  });
});
