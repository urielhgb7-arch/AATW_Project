import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';

export type AppNotification = Schemas['AppNotification'];

export interface NotificationList {
  data: AppNotification[];
  unread_count: number;
}

export const notificationsQueryKey = ['notifications'] as const;

/** Rafraîchie toutes les 30 s (US-42). */
export function useNotifications(enabled = true) {
  return useQuery({
    queryKey: notificationsQueryKey,
    queryFn: async () => (await api.get<NotificationList>('/notifications')).data,
    refetchInterval: 30_000,
    enabled,
  });
}

/** PATCH /notifications/{id}/read (204). Plusieurs identifiants = « tout marquer comme lu ». */
export function useMarkNotificationsRead() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (ids: string[]) => {
      await Promise.all(ids.map((id) => api.patch(`/notifications/${id}/read`)));
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: notificationsQueryKey });
    },
  });
}
