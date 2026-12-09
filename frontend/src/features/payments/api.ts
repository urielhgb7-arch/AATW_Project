import { useMutation, useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';

export type Payment = Schemas['Payment'];
export type PaymentStatus = Schemas['PaymentStatus'];

export const POLL_INTERVAL_MS = 3_000;
export const POLL_TIMEOUT_MS = 120_000;

/** Statuts définitifs : le suivi s'arrête. */
export const isFinal = (status: PaymentStatus | undefined) =>
  status === 'succeeded' || status === 'failed' || status === 'cancelled' || status === 'refunded';

export interface MomoRequest {
  enrollment_id: number;
  amount: number;
  payer_phone: string;
  student_fee_id?: number;
}

/** POST /payments/momo, avec une clé d'idempotence propre à la tentative (évite le double envoi). */
export function useInitiateMomo() {
  return useMutation({
    mutationFn: async ({ body, idempotencyKey }: { body: MomoRequest; idempotencyKey: string }) =>
      (await api.post<Payment>('/payments/momo', body, { headers: { 'Idempotency-Key': idempotencyKey } })).data,
  });
}

/** Suivi GET /payments/{uuid} toutes les 3 s, jusqu'à un statut définitif ou l'arrêt demandé. */
export function usePaymentStatus(uuid: string | undefined, polling: boolean) {
  return useQuery({
    queryKey: ['payments', uuid],
    queryFn: async () => (await api.get<Payment>(`/payments/${uuid}`)).data,
    enabled: Boolean(uuid),
    refetchInterval: (query) => (polling && !isFinal(query.state.data?.status) ? POLL_INTERVAL_MS : false),
    refetchIntervalInBackground: true,
    retry: false,
  });
}

/** Télécharge le reçu PDF d'un paiement réussi. */
export async function downloadReceipt(payment: Payment): Promise<void> {
  const { data } = await api.get<Blob>(`/payments/${payment.uuid}/receipt`, { responseType: 'blob' });
  const href = URL.createObjectURL(data);
  const link = document.createElement('a');
  link.href = href;
  link.download = `recu-${payment.receipt_number ?? payment.uuid}.pdf`;
  link.click();
  URL.revokeObjectURL(href);
}

/** Numéro béninois à 10 chiffres (01 XX XX XX XX) vers le format du contrat (+229…), ou null. */
export function toPayerPhone(input: string): string | null {
  const digits = input.replace(/\D/g, '').replace(/^229(?=\d{10}$)/, '');
  return /^01\d{8}$/.test(digits) ? `+229${digits}` : null;
}
