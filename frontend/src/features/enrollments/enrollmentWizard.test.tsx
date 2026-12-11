import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { App } from '@/app/App';
import { createQueryClient } from '@/app/queryClient';
import { formatAmount } from '@/lib/format';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';
import { paths } from '@/routes/paths';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;
const page = <T,>(data: T[]) => HttpResponse.json({ data, meta: { current_page: 1, per_page: 100, total: data.length, last_page: 1 } });

const years = [{ id: 1, label: '2026-2027', start_date: '2026-09-07', end_date: '2027-06-30', is_current: true }];
const classes = [{ id: 7, name: '6e A', level: '6e', capacity: 30, academic_year_id: 1, enrolled_count: 28 }];
const feeType = (id: number, label: string, kind: string, is_mandatory: boolean) => ({ id, code: label.toUpperCase(), label, kind, is_mandatory });
const schedule = (id: number, type: ReturnType<typeof feeType>, amount: number) => ({ id, fee_type_id: type.id, level: '6e', academic_year_id: 1, amount, fee_type: type });
const schedules = [
  schedule(1, feeType(1, 'Inscription', 'registration', true), 35000),
  schedule(2, feeType(2, 'Scolarité', 'tuition', true), 235000),
  schedule(3, feeType(3, 'Assurance', 'general', true), 25000),
  schedule(4, feeType(4, 'Cantine', 'general', false), 45000),
  schedule(5, feeType(5, 'Transport', 'general', false), 30000),
];
const houenou = { id: 21, first_name: 'Sènami', last_name: 'Houénou', matricule: 'CEG-25-0021', birth_date: '2013-01-01', gender: 'F', status: 'active' };
const mawuli = { id: 9, full_name: 'Mawuli Houénou', phone_momo: '+22996104522', email_notifications: true };

interface Calls {
  students: unknown[];
  guardians: unknown[];
  attach: { id: string; body: unknown }[];
  enrollments: unknown[];
  confirm: string[];
  years: number;
}

function setup(options: { role?: string; enrollment?: () => Response; confirm?: () => Response } = {}) {
  const calls: Calls = { students: [], guardians: [], attach: [], enrollments: [], confirm: [], years: 0 };
  setToken('jeton');
  server.use(
    http.get(url('/auth/me'), () => HttpResponse.json({ id: 1, name: 'Sophie', email: 's@exemple.test', role: options.role ?? 'secretary' })),
    http.get(url('/academic-years'), () => {
      calls.years += 1;
      return page(years);
    }),
    http.get(url('/classes'), () => page(classes)),
    http.get(url('/fee-schedules'), () => page(schedules)),
    http.get(url('/students'), ({ request }) => page(new URL(request.url).searchParams.get('q') === 'Hou' ? [houenou] : [])),
    http.get(url('/guardians'), ({ request }) => page(new URL(request.url).searchParams.get('q') === 'Maw' ? [mawuli] : [])),
    http.post(url('/students'), async ({ request }) => {
      calls.students.push(await request.json());
      return HttpResponse.json({ ...houenou, id: 50 }, { status: 201 });
    }),
    http.post(url('/guardians'), async ({ request }) => {
      calls.guardians.push(await request.json());
      return HttpResponse.json({ ...mawuli, id: 60 }, { status: 201 });
    }),
    http.post(url('/students/:id/guardians'), async ({ request, params }) => {
      calls.attach.push({ id: String(params.id), body: await request.json() });
      return HttpResponse.json({ ...houenou, guardians: [] });
    }),
    http.post(url('/enrollments'), async ({ request }) => {
      calls.enrollments.push(await request.json());
      return options.enrollment ? options.enrollment() : HttpResponse.json({ id: 70, status: 'pending', academic_year_id: 1 }, { status: 201 });
    }),
    http.post(url('/enrollments/:id/confirm'), ({ params }) => {
      calls.confirm.push(String(params.id));
      return options.confirm ? options.confirm() : HttpResponse.json({ lines: [], totals: {} });
    }),
  );
  render(
    <MemoryRouter initialEntries={[paths.newEnrollment]}>
      <App queryClient={createQueryClient()} />
    </MemoryRouter>,
  );
  return calls;
}

/** Le matcher de Testing Library normalise les espaces insécables du format français. */
const money = (amount: number) => formatAmount(amount).replace(/\s/g, ' ');
const type = (label: string | RegExp, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const click = (name: string | RegExp, role: 'button' | 'radio' | 'checkbox' = 'button') => fireEvent.click(screen.getByRole(role, { name }));
const next = () => click('Continuer');
/** Les résultats de recherche arrivent après la saisie. */
const pick = async (name: RegExp) => fireEvent.click(await screen.findByRole('button', { name }));
const stepHeading = (n: number) => screen.findByRole('heading', { name: new RegExp(`Étape ${n} sur 3`) });

function fillNewStudent() {
  click('Nouvel élève', 'radio');
  type('Nom', 'Lokossou');
  type('Prénoms', 'Nadège');
  type('Date de naissance', '2012-05-04');
  type('Sexe', 'F');
}

function fillNewGuardian() {
  click('Nouveau parent', 'radio');
  type('Nom du parent / tuteur', 'Barnabé Lokossou');
  type('Téléphone Mobile Money', '01 97 00 00 00');
}

async function chooseClass() {
  await screen.findByRole('option', { name: /6e A/ });
  type('Classe', '7');
}

describe('US-20 — étape 1', () => {
  it('demande un élève et un parent avant de continuer', async () => {
    setup();
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    next();
    expect(screen.getByLabelText(/Rechercher un élève/)).toHaveAccessibleDescription('Recherchez et sélectionnez un élève.');
    expect(screen.getByLabelText(/Rechercher un parent/)).toHaveAccessibleDescription('Recherchez et sélectionnez le parent payeur.');
    click('Nouvel élève', 'radio');
    next();
    expect(screen.getByLabelText('Nom')).toHaveAccessibleDescription('Ce champ est obligatoire.');
    expect(screen.getByLabelText('Sexe')).toHaveAccessibleDescription('Choisissez le sexe.');
    expect(screen.getByRole('heading', { name: /Étape 1 sur 3/ })).toBeInTheDocument();
  });

  it('recherche un élève par nom ou matricule', async () => {
    setup();
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    type(/Rechercher un élève/, 'Hou');
    await pick(/Houénou Sènami/);
    expect(await screen.findByText(/Houénou Sènami · CEG-25-0021/)).toBeInTheDocument();
    click('Changer');
    expect(screen.getByLabelText(/Rechercher un élève/)).toBeInTheDocument();
  });
});

describe('US-20 — parcours complet', () => {
  it('crée l’élève, le parent payeur et l’inscription avec les frais facultatifs cochés', async () => {
    const calls = setup();
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    fillNewStudent();
    fillNewGuardian();
    type('Lien avec l’élève', 'mother');
    next();

    await stepHeading(2);
    await chooseClass();
    fireEvent.click(await screen.findByRole('checkbox', { name: /Cantine/ }));
    expect(screen.getByRole('checkbox', { name: /Transport/ })).not.toBeChecked();
    expect(screen.queryByRole('checkbox', { name: /Assurance/ })).not.toBeInTheDocument();
    next();

    await stepHeading(3);
    const table = within(await screen.findByRole('table'));
    expect(table.getByText('Cantine (facultatif)')).toBeInTheDocument();
    expect(table.getByText(money(340000))).toBeInTheDocument();
    expect(screen.getByText('Lokossou Nadège')).toBeInTheDocument();
    click('Valider l’inscription');

    expect(await screen.findByRole('heading', { name: 'Inscription créée' })).toBeInTheDocument();
    expect(calls.students).toEqual([{ last_name: 'Lokossou', first_name: 'Nadège', birth_date: '2012-05-04', gender: 'F' }]);
    expect(calls.guardians).toEqual([{ full_name: 'Barnabé Lokossou', phone_momo: '+2290197000000', email_notifications: true }]);
    expect(calls.attach).toEqual([{ id: '50', body: { guardian_id: 60, relationship: 'mother', is_payer: true } }]);
    expect(calls.enrollments).toEqual([{ student_id: 50, academic_year_id: 1, class_id: 7, optional_fee_type_ids: [4] }]);
    expect(screen.getByRole('status')).toHaveTextContent(/n° 70/);
  });

  it('inscrit un élève existant sans le recréer, son parent étant déjà rattaché', async () => {
    const calls = setup();
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    type(/Rechercher un élève/, 'Hou');
    await pick(/Houénou Sènami/);
    click('Déjà rattaché à l’élève', 'radio');
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    expect(await screen.findByText(money(295000))).toBeInTheDocument();
    click('Valider l’inscription');

    expect(await screen.findByRole('heading', { name: 'Inscription créée' })).toBeInTheDocument();
    expect(calls.students).toHaveLength(0);
    expect(calls.guardians).toHaveLength(0);
    expect(calls.attach).toHaveLength(0);
    expect(calls.enrollments).toEqual([{ student_id: 21, academic_year_id: 1, class_id: 7, optional_fee_type_ids: [] }]);
  });

  it('rattache un parent existant comme payeur', async () => {
    const calls = setup();
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    fillNewStudent();
    type(/Rechercher un parent/, 'Maw');
    await pick(/Mawuli Houénou/);
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    await screen.findByRole('table');
    click('Valider l’inscription');
    await screen.findByRole('heading', { name: 'Inscription créée' });
    expect(calls.guardians).toHaveLength(0);
    expect(calls.attach).toEqual([{ id: '50', body: { guardian_id: 9, relationship: 'father', is_payer: true } }]);
  });
});

describe('US-20 — erreurs du serveur', () => {
  it('rouvre l’étape de la classe sur une 422 et ne recrée ni l’élève ni le parent au nouvel essai', async () => {
    let attempts = 0;
    const calls = setup({
      enrollment: () => {
        attempts += 1;
        return attempts === 1
          ? HttpResponse.json({ message: 'Données invalides.', errors: { class_id: ['La classe est complète.'] } }, { status: 422 })
          : HttpResponse.json({ id: 70, status: 'pending' }, { status: 201 });
      },
    });
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    fillNewStudent();
    fillNewGuardian();
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    await screen.findByRole('table');
    click('Valider l’inscription');

    await stepHeading(2);
    expect(await screen.findByLabelText('Classe')).toHaveAccessibleDescription('La classe est complète.');
    next();
    await stepHeading(3);
    click('Valider l’inscription');
    expect(await screen.findByRole('heading', { name: 'Inscription créée' })).toBeInTheDocument();
    expect(calls.students).toHaveLength(1);
    expect(calls.guardians).toHaveLength(1);
    expect(calls.attach).toHaveLength(1);
    expect(calls.enrollments).toHaveLength(2);
  });

  it('affiche l’erreur 422 d’un champ de l’élève à l’étape 1', async () => {
    const calls = setup();
    server.use(
      http.post(url('/students'), () => HttpResponse.json({ message: 'Données invalides.', errors: { birth_date: ['La date est incohérente.'] } }, { status: 422 })),
    );
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    fillNewStudent();
    fillNewGuardian();
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    await screen.findByRole('table');
    click('Valider l’inscription');

    await stepHeading(1);
    expect(await screen.findByLabelText('Date de naissance')).toHaveAccessibleDescription('La date est incohérente.');
    expect(calls.enrollments).toHaveLength(0);
  });

  it('signale un élève déjà inscrit cette année (409) à l’étape de la classe', async () => {
    setup({ enrollment: () => HttpResponse.json({ message: 'L’élève est déjà inscrit pour cette année.' }, { status: 409 }) });
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    type(/Rechercher un élève/, 'Hou');
    await pick(/Houénou Sènami/);
    click('Déjà rattaché à l’élève', 'radio');
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    await screen.findByRole('table');
    click('Valider l’inscription');

    await stepHeading(2);
    expect(await screen.findByRole('alert')).toHaveTextContent('L’élève est déjà inscrit pour cette année.');
  });
});

describe('US-20 — confirmation et accès', () => {
  async function createEnrollment() {
    await screen.findByRole('heading', { name: 'Inscrire un élève' });
    type(/Rechercher un élève/, 'Hou');
    await pick(/Houénou Sènami/);
    click('Déjà rattaché à l’élève', 'radio');
    next();
    await stepHeading(2);
    await chooseClass();
    next();
    await stepHeading(3);
    await screen.findByRole('table');
    click('Valider l’inscription');
    await screen.findByRole('heading', { name: 'Inscription créée' });
  }

  it('explique que les frais d’inscription doivent être réglés quand la confirmation est refusée (409)', async () => {
    const calls = setup({ confirm: () => HttpResponse.json({ message: 'Frais d’inscription impayés.' }, { status: 409 }) });
    await createEnrollment();
    click('Confirmer l’inscription');
    expect(await screen.findByRole('alert')).toHaveTextContent(/frais d’inscription doivent d’abord être réglés/);
    expect(calls.confirm).toEqual(['70']);
    expect(screen.getByRole('button', { name: 'Confirmer l’inscription' })).toBeInTheDocument();
  });

  it('confirme l’inscription quand les frais sont réglés', async () => {
    setup();
    await createEnrollment();
    click('Confirmer l’inscription');
    expect(await screen.findByText('Inscription confirmée.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Confirmer l’inscription' })).not.toBeInTheDocument();
  });

  it('repart d’un assistant vierge pour une nouvelle inscription', async () => {
    setup();
    await createEnrollment();
    click('Inscrire un autre élève');
    expect(await screen.findByRole('heading', { name: /Étape 1 sur 3/ })).toBeInTheDocument();
    expect(screen.getByLabelText(/Rechercher un élève/)).toHaveValue('');
  });

  it.each(['guardian', 'accountant'])('refuse le rôle %s sans rien charger', async (role) => {
    const calls = setup({ role });
    expect(await screen.findByRole('alert')).toHaveTextContent('réservée au secrétariat et à l’administration');
    await waitFor(() => expect(calls.years).toBe(0));
  });

  it('est ouvert à l’administrateur', async () => {
    setup({ role: 'admin' });
    expect(await screen.findByRole('heading', { name: /Étape 1 sur 3/ })).toBeInTheDocument();
  });
});
