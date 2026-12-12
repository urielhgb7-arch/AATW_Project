import { render, screen } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { getToken, setToken } from '@/lib/token';
import { server } from '@/mocks/server';
import { App } from './App';
import { createQueryClient } from './queryClient';

const renderApp = (url: string) =>
  render(
    <MemoryRouter initialEntries={[url]}>
      <App queryClient={createQueryClient()} />
    </MemoryRouter>,
  );

describe('socle de la SPA', () => {
  it('affiche l’utilisateur renvoyé par l’API', async () => {
    setToken('jeton');
    server.use(
      http.get(`${import.meta.env.VITE_API_URL}/auth/me`, () =>
        HttpResponse.json({ id: 1, name: 'Denise Ahouansou', role: 'admin' }),
      ),
    );
    renderApp('/');
    expect(await screen.findByText('Connecté : Denise Ahouansou (admin)')).toBeInTheDocument();
  });

  it('renvoie à la page de connexion sur une 401', async () => {
    renderApp('/');
    expect(await screen.findByRole('heading', { name: 'Accéder à votre espace' })).toBeInTheDocument();
    expect(getToken()).toBeNull();
  });

  it('affiche une erreur, sans nouvel essai, sur une 403', async () => {
    let calls = 0;
    server.use(
      http.get(`${import.meta.env.VITE_API_URL}/auth/me`, () => {
        calls += 1;
        return HttpResponse.json({ message: 'Interdit' }, { status: 403 });
      }),
    );
    setToken('jeton');
    renderApp('/');
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(calls).toBe(1);
  });

  it('affiche une page introuvable pour une URL inconnue', () => {
    renderApp('/nulle-part');
    expect(screen.getByRole('heading', { name: 'Page introuvable' })).toBeInTheDocument();
  });
});
