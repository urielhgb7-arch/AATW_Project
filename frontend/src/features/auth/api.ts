import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { User } from '@/types';

export const meQueryKey = ['auth', 'me'] as const;

/** Utilisateur connecté et son rôle (GET /auth/me). */
export function useMe() {
  return useQuery({
    queryKey: meQueryKey,
    queryFn: async () => (await api.get<User>('/auth/me')).data,
  });
}
