import type { Enrollment, Payment, StudentFee, StudentFeeStatus } from './api';

export const FEE_STATUS_LABELS: Record<StudentFeeStatus, string> = {
  pending: 'À venir',
  partial: 'Partiel',
  paid: 'Réglé',
  overdue: 'En retard',
  waived: 'Exonéré',
};

export const PAYMENT_STATUS_LABELS: Record<NonNullable<Payment['status']>, string> = {
  initiated: 'Lancé',
  pending: 'En attente',
  succeeded: 'Réussi',
  failed: 'Échoué',
  cancelled: 'Annulé',
  refunded: 'Remboursé',
};

export const ENROLLMENT_STATUS_LABELS: Record<NonNullable<Enrollment['status']>, string> = {
  pending: 'En attente de confirmation',
  confirmed: 'Inscription confirmée',
  cancelled: 'Inscription annulée',
};

export const METHOD_LABELS: Record<NonNullable<Payment['method']>, string> = {
  momo: 'Mobile Money',
  cash: 'Espèces',
  bank: 'Virement',
};

/** Frais encore à régler : un reste à payer, hors frais exonérés. */
export const isOpen = (line: StudentFee) => (line.remaining ?? 0) > 0 && line.status !== 'waived';

/** Prochaine échéance : la ligne à régler dont la date est la plus proche (les retards passent en premier). */
export function nextDue(lines: StudentFee[]): StudentFee | undefined {
  return lines
    .filter((line) => isOpen(line) && line.due_date)
    .sort((a, b) => (a.due_date ?? '').localeCompare(b.due_date ?? ''))[0];
}

/** Un reçu n'existe que pour un paiement réussi qui porte un numéro de reçu. */
export const hasReceipt = (payment: Payment) => payment.status === 'succeeded' && Boolean(payment.receipt_number);

/** Prénom de l'élève, pour des libellés de lien précis (« Relevé de Sènami »). */
export const childName = (enrollment: Enrollment) =>
  enrollment.student ? `${enrollment.student.first_name} ${enrollment.student.last_name}` : `Élève n° ${enrollment.id}`;
