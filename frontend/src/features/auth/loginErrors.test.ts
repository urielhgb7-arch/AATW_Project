import { AxiosError, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { describeLoginError, messages } from './loginErrors';

const httpError = (status: number, data: unknown = {}) =>
  new AxiosError('Erreur', 'ERR_BAD_REQUEST', undefined, undefined, { status, data } as AxiosResponse);

describe('describeLoginError', () => {
  it('place les erreurs 422 sous les champs concernés', () => {
    const error = httpError(422, {
      message: 'Les données sont invalides.',
      errors: { email: ['Identifiants incorrects.'], password: ['Mot de passe trop court.'] },
    });
    expect(describeLoginError(error)).toEqual({
      fields: { email: 'Identifiants incorrects.', password: 'Mot de passe trop court.' },
    });
  });

  it('affiche en général une erreur 422 sur un champ inconnu', () => {
    const error = httpError(422, { message: 'Invalide.', errors: { device_name: ['Nom d’appareil invalide.'] } });
    expect(describeLoginError(error)).toEqual({ fields: {}, form: 'Nom d’appareil invalide.' });
  });

  it('explique l’erreur 429', () => {
    expect(describeLoginError(httpError(429))).toEqual({ fields: {}, form: messages.tooManyAttempts });
  });

  it('signale une API injoignable', () => {
    const error = new AxiosError('Network Error', 'ERR_NETWORK');
    expect(describeLoginError(error)).toEqual({ fields: {}, form: messages.unreachable });
  });

  it('retombe sur un message général pour les autres erreurs', () => {
    expect(describeLoginError(httpError(500))).toEqual({ fields: {}, form: messages.generic });
    expect(describeLoginError(new Error('boom'))).toEqual({ fields: {}, form: messages.generic });
  });
});
