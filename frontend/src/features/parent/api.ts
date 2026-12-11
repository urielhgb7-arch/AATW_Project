import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';

export type Enrollment = Schemas['Enrollment'];
export type Statement = Schemas['Statement'];
export type StudentFee = Schemas['StudentFee'];
export type StudentFeeStatus = Schemas['StudentFeeStatus'];
export type Payment = Schemas['Payment'];
export type PageMeta = Schemas['PageMeta'];

export const PAYMENTS_PER_PAGE = 20;

/** Les inscriptions de ses enfants : le serveur ne renvoie que celles du parent connecté. */
export function useChildrenEnrollments() {
  return useQuery({
    queryKey: ['enrollments', 'mine'],
    queryFn: async () => (await api.get<{ data: Enrollment[] }>('/enrollments', { params: { per_page: 100 } })).data.data,
  });
}

/**
 * Relevé d'une inscription. La clé commence par ['enrollments', id] : le paiement Mobile Money réussi
 * (US-30) invalide ce préfixe, donc le relevé et l'accueil se mettent à jour tout seuls.
 */
export function useStatement(enrollmentId: number | undefined) {
  return useQuery({
    queryKey: ['enrollments', enrollmentId, 'statement'],
    queryFn: async () => (await api.get<Statement>(`/enrollments/${enrollmentId}/statement`)).data,
    enabled: enrollmentId !== undefined && Number.isFinite(enrollmentId),
    retry: false,
  });
}

/** Historique des paiements, une page à la fois (le serveur ne renvoie que ceux des enfants du parent). */
export function usePayments(page: number) {
  return useQuery({
    queryKey: ['payments', 'history', page],
    queryFn: async () =>
      (await api.get<{ data: Payment[]; meta?: PageMeta }>('/payments', { params: { page, per_page: PAYMENTS_PER_PAGE } })).data,
    placeholderData: keepPreviousData,
  });
}

/** Message d'erreur d'un relevé : un 403 signifie que l'inscription n'est pas celle d'un de ses enfants. */
export function statementErrorMessage(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 403) return 'Ce relevé ne concerne pas l’un de vos enfants.';
    if (error.response?.status === 404) return 'Relevé introuvable.';
  }
  return 'Impossible de charger le relevé. Réessayez.';
}
