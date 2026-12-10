import { http, HttpResponse } from 'msw';
import type { User } from '@/types';

/*
 * Comptes de démonstration pour US-08 (API simulée uniquement, jamais dans un build).
 * Chaque compte a un rôle différent, pour tester la redirection.
 */
interface DemoAccount {
  password: string;
  user: User;
}

const accounts: Record<string, DemoAccount> = {
  'parent@lesflamboyants.bj': {
    password: 'parent2025',
    user: { id: 1, name: 'Mawuli Houénou', email: 'parent@lesflamboyants.bj', role: 'guardian', guardian_id: 1 },
  },
  'secretariat@lesflamboyants.bj': {
    password: 'secretariat2025',
    user: {
      id: 2,
      name: 'Sophie Adéoti',
      email: 'secretariat@lesflamboyants.bj',
      role: 'secretary',
      guardian_id: null,
    },
  },
  'compta@lesflamboyants.bj': {
    password: 'compta2025',
    user: { id: 3, name: 'Armand Gbaguidi', email: 'compta@lesflamboyants.bj', role: 'accountant', guardian_id: null },
  },
  'admin@lesflamboyants.bj': {
    password: 'admin2025',
    user: { id: 4, name: 'Denise Ahouansou', email: 'admin@lesflamboyants.bj', role: 'admin', guardian_id: null },
  },
};

/** Cette adresse déclenche l'erreur 429 (5 tentatives par minute dans le contrat). */
export const tooManyAttemptsEmail = 'essais@lesflamboyants.bj';

const tokenFor = (user: User) => `mock-token-${user.id}`;

export const authHandlers = [
  http.post('*/auth/login', async ({ request }) => {
    const body = (await request.json()) as { email?: string; password?: string };
    const email = (body.email ?? '').trim().toLowerCase();

    // Champs obligatoires : même réponse 422 que le contrat.
    const missing: Record<string, string[]> = {};
    if (!email) missing.email = ['Le champ e-mail est obligatoire.'];
    if (!body.password) missing.password = ['Le champ mot de passe est obligatoire.'];
    if (Object.keys(missing).length > 0) {
      return HttpResponse.json({ message: 'Les données sont invalides.', errors: missing }, { status: 422 });
    }

    if (email === tooManyAttemptsEmail) {
      return HttpResponse.json({ message: 'Too Many Attempts.' }, { status: 429 });
    }

    const account = accounts[email];
    if (!account || account.password !== body.password) {
      return HttpResponse.json(
        { message: 'Les données sont invalides.', errors: { email: ['Identifiants incorrects.'] } },
        { status: 422 },
      );
    }
    return HttpResponse.json({ token: tokenFor(account.user), user: account.user });
  }),

  http.get('*/auth/me', ({ request }) => {
    const token = request.headers.get('Authorization')?.replace('Bearer ', '');
    const account = Object.values(accounts).find((item) => tokenFor(item.user) === token);
    // Jeton inconnu : on laisse le handler généré depuis le contrat répondre.
    if (!account) return;
    return HttpResponse.json(account.user);
  }),

  http.post('*/auth/logout', () => new HttpResponse(null, { status: 204 })),
];
