import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { api } from '@/lib/api';
import type { Schemas, User } from '@/types';

export type Refund = Schemas['Refund'];
export type RefundStatus = Schemas['RefundStatus'];

export interface RefundListResponse {
  data: Refund[];
  meta?: Schemas['PageMeta'];
}

export interface RequestRefundInput {
  payment_uuid: string;
  amount: number;
  reason: string;
}

export interface RejectRefundInput {
  id: number;
  reason: string;
}

export interface ProcessRefundInput {
  id: number;
  provider_ref: string;
}

export const refundsQueryKey = (status?: RefundStatus | '') => ['refunds', status || 'all'] as const;

export function useRefunds(status?: RefundStatus | '') {
  return useQuery({
    queryKey: refundsQueryKey(status),
    queryFn: async () =>
      (
        await api.get<RefundListResponse>('/refunds', {
          params: status ? { status } : undefined,
        })
      ).data,
  });
}

export function useRequestRefund() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (body: RequestRefundInput) => (await api.post<Refund>('/refunds', body)).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['refunds'] });
    },
  });
}

export function useApproveRefund() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number) => (await api.post<Refund>(`/refunds/${id}/approve`)).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['refunds'] });
    },
  });
}

export function useRejectRefund() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, reason }: RejectRefundInput) =>
      (await api.post<Refund>(`/refunds/${id}/reject`, { reason })).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['refunds'] });
    },
  });
}

export function useProcessRefund() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, provider_ref }: ProcessRefundInput) =>
      (await api.post<Refund>(`/refunds/${id}/process`, { provider_ref })).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['refunds'] });
    },
  });
}

/** Demander un remboursement : admin et accountant uniquement. */
export function canRequestRefund(role: User['role'] | undefined): boolean {
  return role === 'admin' || role === 'accountant';
}

/** Approuver ou refuser : admin uniquement, et jamais l'auteur de la demande. */
export function canApproveOrRejectRefund(
  role: User['role'] | undefined,
  refund: Refund,
  currentUser: User | undefined,
): boolean {
  if (role !== 'admin') return false;
  if (refund.status !== 'requested') return false;
  if (!refund.requested_by || !currentUser) return true;

  const requester = refund.requested_by.trim().toLowerCase();
  const userIdentifiers = [currentUser.name, currentUser.email, currentUser.id ? String(currentUser.id) : undefined]
    .filter((v): v is string => Boolean(v))
    .map((v) => v.trim().toLowerCase());

  return !userIdentifiers.includes(requester);
}

/** Traiter un remboursement approuvé : admin et accountant uniquement. */
export function canProcessRefund(role: User['role'] | undefined, refund: Refund): boolean {
  return (role === 'admin' || role === 'accountant') && refund.status === 'approved';
}

/** Message lisible d'une erreur d'API (403, 409, 422…), sinon le message par défaut. */
export function refundErrorMessage(error: unknown, fallback: string): string {
  if (!isAxiosError<{ message?: string }>(error)) return fallback;
  if (error.response?.status === 403) {
    return error.response.data?.message ?? 'Accès refusé : action non autorisée pour votre rôle.';
  }
  return error.response?.data?.message ?? fallback;
}

export const refundStatusLabels: Record<RefundStatus, string> = {
  requested: 'Demandé',
  approved: 'Approuvé',
  rejected: 'Refusé',
  processed: 'Traité',
};
