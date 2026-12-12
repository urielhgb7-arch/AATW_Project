// Les statuts suivent le contrat (docs/openapi.yaml) ; ce qu'on lit à l'écran reste en français.
import type { Payment, RefundStatus } from '../mocks/school'
import type { BalanceStatus, FeeLineStatus } from './finance'

export type Status = FeeLineStatus | BalanceStatus | Payment['status'] | RefundStatus

export const STATUS_LABELS: Record<Status, string> = {
  paid: 'Payé',
  partial: 'Partiel',
  overdue: 'En retard',
  upcoming: 'À venir',
  up_to_date: 'À jour',
  pending_enrollment: 'Inscription en attente',
  succeeded: 'Confirmé',
  pending: 'En attente',
  failed: 'Échoué',
  requested: 'Demandé',
  approved: 'Approuvé',
  processed: 'Traité',
  rejected: 'Refusé',
}
