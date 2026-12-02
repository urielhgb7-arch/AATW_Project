import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { server } from '@/mocks/server';
import { api, setUnauthorizedHandler, validationErrors } from './api';
import { getToken, setToken } from './token';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;

afterEach(() => setUnauthorizedHandler(() => {}));

describe('client Axios', () => {
  it('appelle VITE_API_URL avec le jeton Bearer', async () => {
    let authorization: string | null = null;
    server.use(
      http.get(url('/auth/me'), ({ request }) => {
        authorization = request.headers.get('Authorization');
        return HttpResponse.json({});
      }),
    );
    setToken('abc');
    const response = await api.get('/auth/me');
    expect(response.config.baseURL).toBe('http://localhost:8000/api/v1');
    expect(authorization).toBe('Bearer abc');
  });

  it("n'envoie pas d'en-tête Authorization sans jeton", async () => {
    let authorization: string | null = 'inchangé';
    server.use(
      http.get(url('/auth/me'), ({ request }) => {
        authorization = request.headers.get('Authorization');
        return HttpResponse.json({});
      }),
    );
    await api.get('/auth/me');
    expect(authorization).toBeNull();
  });

  it('sur une 401, efface le jeton, prévient l’application et rejette', async () => {
    const onUnauthorized = vi.fn();
    setUnauthorizedHandler(onUnauthorized);
    server.use(http.get(url('/auth/me'), () => HttpResponse.json({ message: '' }, { status: 401 })));
    setToken('expiré');
    await expect(api.get('/auth/me')).rejects.toMatchObject({ response: { status: 401 } });
    expect(getToken()).toBeNull();
    expect(onUnauthorized).toHaveBeenCalledOnce();
  });

  it('sur une 403, garde le jeton', async () => {
    const onUnauthorized = vi.fn();
    setUnauthorizedHandler(onUnauthorized);
    server.use(http.get(url('/auth/me'), () => HttpResponse.json({ message: '' }, { status: 403 })));
    setToken('abc');
    await expect(api.get('/auth/me')).rejects.toMatchObject({ response: { status: 403 } });
    expect(getToken()).toBe('abc');
    expect(onUnauthorized).not.toHaveBeenCalled();
  });

  it('extrait les erreurs de champs d’une 422', async () => {
    const error = await api.post('/auth/login', { email: '' }).catch((e: unknown) => e);
    expect(Object.keys(validationErrors(error) ?? {}).sort()).toEqual(['email', 'password']);
    expect(validationErrors(new Error('autre'))).toBeNull();
  });
});
