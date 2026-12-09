import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { useMe } from '@/features/auth/api';
import { api, validationErrors } from '@/lib/api';
import type { Schemas } from '@/types';

export type AcademicYear = Schemas['AcademicYear'];
export type AcademicYearInput = Schemas['AcademicYearInput'];
export type SchoolClass = Schemas['SchoolClass'];
export type SchoolClassInput = Schemas['SchoolClassInput'];
export type FeeType = Schemas['FeeType'];
export type FeeTypeInput = Schemas['FeeTypeInput'];
export type FeeSchedule = Schemas['FeeSchedule'];
export type FeeScheduleInput = Schemas['FeeScheduleInput'];
export type InstallmentPlan = Schemas['InstallmentPlan'];
export type InstallmentPlanInput = Schemas['InstallmentPlanInput'];
export type FeeKind = Schemas['FeeKind'];

export type Resource = 'academic-years' | 'classes' | 'fee-types' | 'fee-schedules' | 'installment-plans';

const settingsKey = ['settings'] as const;
const MAX_PER_PAGE = 100;

interface Page<T> {
  data: T[];
  meta?: { last_page?: number };
}

/** Toutes les pages d'une liste (100 éléments par page, maximum du contrat). */
async function fetchAll<T>(resource: Resource): Promise<T[]> {
  const rows: T[] = [];
  for (let page = 1; ; page += 1) {
    const { data } = await api.get<Page<T>>(`/${resource}`, { params: { page, per_page: MAX_PER_PAGE } });
    rows.push(...data.data);
    if (!data.meta?.last_page || page >= data.meta.last_page) return rows;
  }
}

export function useList<T>(resource: Resource) {
  return useQuery({ queryKey: [...settingsKey, resource], queryFn: () => fetchAll<T>(resource) });
}

export function useSave<Input>(resource: Resource) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, body }: { id?: number; body: Input }) =>
      id === undefined ? api.post(`/${resource}`, body) : api.put(`/${resource}/${id}`, body),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: settingsKey }),
  });
}

export function useRemove(resource: Resource) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => api.delete(`/${resource}/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: settingsKey }),
  });
}

/** Les rôles autorisés en écriture sur les référentiels (x-roles du contrat). */
export function useCanEdit(): boolean {
  return useMe().data?.role === 'admin';
}

export type FieldErrors = Record<string, string>;

/** Traduit une erreur d'API en erreurs par champ (422) ou en message général. */
export function describeError(error: unknown): { fields: FieldErrors; message: string | null } {
  const errors = validationErrors(error);
  if (errors) {
    const fields = Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0] ?? '']));
    return { fields, message: Object.keys(fields).length ? null : 'Les données envoyées sont invalides.' };
  }
  if (axios.isAxiosError<{ message?: string }>(error)) {
    if (error.response?.status === 409) return { fields: {}, message: error.response.data?.message || 'Action impossible dans l’état actuel.' };
    if (error.response?.status === 403) return { fields: {}, message: 'Votre rôle ne permet pas cette action.' };
  }
  return { fields: {}, message: 'Une erreur est survenue. Réessayez.' };
}

/** Message affiché quand le serveur refuse une suppression (409). */
export function deleteErrorMessage(error: unknown): string {
  if (axios.isAxiosError<{ message?: string }>(error) && error.response?.status === 409) {
    return `Suppression impossible : ${error.response.data?.message || 'cet élément est encore utilisé.'}`;
  }
  return describeError(error).message ?? 'La suppression a échoué.';
}

export const KIND_LABELS: Record<FeeKind, string> = {
  registration: 'Inscription',
  tuition: 'Scolarité',
  general: 'Frais général',
};

/** « 33,33 » ou « 33.33 » en centièmes entiers, ou null si la valeur n'est pas un multiple de 0,01. */
export function percentToCents(value: string): number | null {
  const text = value.trim().replace(',', '.');
  if (!/^\d+(\.\d{1,2})?$/.test(text)) return null;
  const [units, decimals = ''] = text.split('.');
  return Number(units) * 100 + Number(decimals.padEnd(2, '0'));
}
