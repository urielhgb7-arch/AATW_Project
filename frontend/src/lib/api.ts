import axios from 'axios';
import type { ValidationErrors } from '@/types';
import { clearToken, getToken } from './token';

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  headers: { Accept: 'application/json' },
});

let onUnauthorized: () => void = () => {};

/** Enregistre l'action à mener sur une réponse 401 (retour à la page de connexion). */
export function setUnauthorizedHandler(handler: () => void): void {
  onUnauthorized = handler;
}

api.interceptors.request.use((config) => {
  const token = getToken();
  if (token) config.headers.set('Authorization', `Bearer ${token}`);
  return config;
});

api.interceptors.response.use(undefined, (error: unknown) => {
  if (axios.isAxiosError(error) && error.response?.status === 401) {
    clearToken();
    onUnauthorized();
  }
  return Promise.reject(error);
});

/** Erreurs de champs d'une réponse 422 ({ message, errors }), ou null pour toute autre erreur. */
export function validationErrors(error: unknown): ValidationErrors | null {
  if (!axios.isAxiosError<{ errors?: ValidationErrors }>(error)) return null;
  if (error.response?.status !== 422) return null;
  return error.response.data.errors ?? {};
}
