import axios from 'axios';
import { validationErrors } from '@/lib/api';
import type { FieldErrors } from './schemas';

export const messages = {
  tooManyAttempts: "Trop d'essais, réessayez dans une minute.",
  badCredentials: 'Identifiants incorrects.',
  invalid: 'Les données saisies sont invalides.',
  unreachable: 'Impossible de joindre l’API.',
  generic: 'Connexion impossible pour le moment. Réessayez dans quelques instants.',
} as const;

export interface LoginFailure {
  /** Erreurs à afficher sous les champs. */
  fields: FieldErrors;
  /** Message général, au-dessus du bouton. */
  form?: string;
}

/** Traduit l'échec de POST /auth/login (422, 429, réseau…) en messages pour le formulaire. */
export function describeLoginError(error: unknown): LoginFailure {
  const errors = validationErrors(error);
  if (errors) {
    const fields: FieldErrors = {};
    if (errors.email?.[0]) fields.email = errors.email[0];
    if (errors.password?.[0]) fields.password = errors.password[0];
    if (Object.keys(fields).length > 0) return { fields };
    return { fields, form: Object.values(errors).flat()[0] ?? messages.invalid };
  }
  if (axios.isAxiosError(error)) {
    const status = error.response?.status;
    if (status === 429) return { fields: {}, form: messages.tooManyAttempts };
    if (status === 401) return { fields: {}, form: messages.badCredentials };
    if (!error.response) return { fields: {}, form: messages.unreachable };
  }
  return { fields: {}, form: messages.generic };
}
