import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';
import { downloadReceipt, type Payment } from './api';

export type Student = Schemas['Student'];
export type StudentDetail = Schemas['StudentDetail'];
export type Statement = Schemas['Statement'];

export interface CashPaymentRequest {
  enrollment_id: number;
  amount: number;
  student_fee_id?: number;
  note?: string;
}

export interface CeilingProposal {
  message: string;
  ceilingAmount: number;
}

/** Extrait un plafond proposé par le serveur (ex. 422/409 avec ceiling/max_amount ou message). */
export function extractCeilingProposal(error: unknown): CeilingProposal | null {
  if (
    !isAxiosError<{
      message?: string;
      ceiling?: number;
      max_amount?: number;
      errors?: Record<string, string[]>;
    }>(error)
  ) {
    return null;
  }
  const data = error.response?.data;
  const candidate =
    typeof data?.ceiling === 'number'
      ? data.ceiling
      : typeof data?.max_amount === 'number'
        ? data.max_amount
        : null;

  if (candidate !== null && candidate > 0) {
    return {
      message: data?.message ?? 'Le montant dépasse le plafond autorisé au guichet.',
      ceilingAmount: candidate,
    };
  }

  const amountMsg = data?.errors?.amount?.join(' ') ?? data?.message ?? '';
  const match = amountMsg.match(/(\d[\d\s]*)\s*(?:FCFA)?/i);
  if (match && /plafond|max|limite|ceiling/i.test(amountMsg)) {
    const parsed = Number(match[1].replace(/\s+/g, ''));
    if (Number.isFinite(parsed) && parsed > 0) {
      return { message: amountMsg, ceilingAmount: parsed };
    }
  }
  return null;
}

export function getApiErrorMessage(error: unknown, fallback: string): string {
  if (!isAxiosError<{ message?: string }>(error)) return fallback;
  if (error.response?.status === 403) {
    return error.response.data?.message ?? 'Accès refusé (403) : action non autorisée pour votre rôle.';
  }
  return error.response?.data?.message ?? fallback;
}

export function useStudentStatement(enrollmentId: number | undefined) {
  return useQuery({
    queryKey: ['enrollments', enrollmentId, 'statement'],
    queryFn: async () => (await api.get<Statement>(`/enrollments/${enrollmentId}/statement`)).data,
    enabled: Boolean(enrollmentId && enrollmentId > 0),
  });
}

export function useRecordCashPayment() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ body, idempotencyKey }: { body: CashPaymentRequest; idempotencyKey: string }) =>
      (
        await api.post<Payment>('/payments/cash', body, {
          headers: { 'Idempotency-Key': idempotencyKey },
        })
      ).data,
    onSuccess: (_payment, variables) => {
      void queryClient.invalidateQueries({ queryKey: ['payments'] });
      void queryClient.invalidateQueries({
        queryKey: ['enrollments', variables.body.enrollment_id, 'statement'],
      });
    },
  });
}

export async function printOrDownloadReceipt(payment: Payment): Promise<void> {
  await downloadReceipt(payment);
}