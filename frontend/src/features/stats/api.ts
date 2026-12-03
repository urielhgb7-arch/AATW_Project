import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';

export type StatsOverview = Schemas['StatsOverview'];
export type Granularity = 'day' | 'week' | 'month';
export type ExportReport = 'payments' | 'overdue' | 'collection_by_class';

/** Filtres communs aux indicateurs, aux graphiques et à l'export. */
export interface StatsFilters {
  academic_year_id?: number;
  class_id?: number;
  from?: string;
  to?: string;
}

export interface TimelinePoint {
  period: string;
  amount: number;
  count?: number;
  by_method?: Record<string, number>;
}

export interface ClassCollection {
  class_id: number;
  class_name: string;
  amount_due: number;
  amount_paid: number;
  collection_rate: number;
}

interface Option {
  id?: number;
  label?: string;
  name?: string;
  academic_year_id?: number;
}

/** Retire les filtres vides pour ne pas envoyer de paramètres inutiles. */
export const params = (filters: object) => Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== undefined && value !== ''));

export function useOverview(filters: StatsFilters) {
  return useQuery({
    queryKey: ['stats', 'overview', filters],
    queryFn: async () => (await api.get<StatsOverview>('/stats/overview', { params: params(filters) })).data,
  });
}

export function useTimeline(filters: StatsFilters, granularity: Granularity) {
  const { academic_year_id, from, to } = filters;
  return useQuery({
    queryKey: ['stats', 'timeline', academic_year_id, from, to, granularity],
    queryFn: async () =>
      (await api.get<{ data: TimelinePoint[] }>('/stats/payments-timeline', { params: params({ academic_year_id, from, to, granularity }) })).data.data,
  });
}

export function useCollectionByClass(academicYearId?: number) {
  return useQuery({
    queryKey: ['stats', 'collection-by-class', academicYearId],
    queryFn: async () =>
      (await api.get<{ data: ClassCollection[] }>('/stats/collection-by-class', { params: params({ academic_year_id: academicYearId }) })).data.data,
  });
}

export function useOptions(resource: 'academic-years' | 'classes') {
  return useQuery({
    queryKey: ['stats', 'options', resource],
    queryFn: async () => (await api.get<{ data: Option[] }>(`/${resource}`, { params: { per_page: 100 } })).data.data,
  });
}

/** GET /stats/export avec les filtres actifs ; enregistre le fichier .xlsx. */
export async function exportStats(report: ExportReport, filters: StatsFilters): Promise<void> {
  const { data } = await api.get<Blob>('/stats/export', { params: params({ report, format: 'xlsx', ...filters }), responseType: 'blob' });
  const href = URL.createObjectURL(data);
  const link = document.createElement('a');
  link.href = href;
  link.download = `${report}.xlsx`;
  link.click();
  URL.revokeObjectURL(href);
}
