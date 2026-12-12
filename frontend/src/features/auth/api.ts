import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { setToken } from '@/lib/token';
import type { User } from '@/types';
import type { LoginValues } from './schemas';

export const meQueryKey = ['auth', 'me'] as const;

/** Utilisateur connecté et son rôle (GET /auth/me). */
export function useMe(options?: { enabled?: boolean }) {
  return useQuery({
    queryKey: meQueryKey,
    queryFn: async () => (await api.get<User>('/auth/me')).data,
    enabled: options?.enabled ?? true,
  });
}

export interface LoginResponse {
  token: string;
  user: User;
}

/** POST /auth/login. */
export async function login(values: LoginValues): Promise<LoginResponse> {
  const { data } = await api.post<LoginResponse>('/auth/login', { ...values, device_name: 'web' });
  return data;
}

/** POST /auth/logout : révoque le jeton courant. */
export async function logout(): Promise<void> {
  await api.post('/auth/logout');
}

/** Enregistre le jeton et place l'utilisateur dans le cache de useMe, sans second appel. */
export function useLogin() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: login,
    onSuccess: ({ token, user }) => {
      setToken(token);
      queryClient.setQueryData(meQueryKey, user);
    },
  });
}

export function useLogout() {
  return useMutation({ mutationFn: logout });
}
