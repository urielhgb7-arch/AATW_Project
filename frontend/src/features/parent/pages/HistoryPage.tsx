import { useState } from 'react';
import { downloadReceipt } from '@/features/payments/api';
import { formatAmount, formatDate } from '@/lib/format';
import { usePayments, type Payment } from '../api';
import { Alert } from '../components/ui';
import { hasReceipt, METHOD_LABELS, PAYMENT_STATUS_LABELS } from '../labels';

const byDateDesc = (a: Payment, b: Payment) => (b.paid_at ?? b.created_at ?? '').localeCompare(a.paid_at ?? a.created_at ?? '');

/** Historique des paiements du parent, un reçu PDF par paiement réussi. */
export function HistoryPage() {
  const [page, setPage] = useState(1);
  const payments = usePayments(page);
  const [receiptError, setReceiptError] = useState<string | null>(null);
  const [downloading, setDownloading] = useState<string | null>(null);

  const rows = [...(payments.data?.data ?? [])].sort(byDateDesc);
  const lastPage = payments.data?.meta?.last_page ?? 1;

  const openReceipt = async (payment: Payment) => {
    setReceiptError(null);
    setDownloading(payment.uuid ?? null);
    try {
      await downloadReceipt(payment);
    } catch {
      setReceiptError('Le reçu n’est pas disponible pour le moment. Réessayez dans un instant.');
    } finally {
      setDownloading(null);
    }
  };

  return (
    <>
      <h1>Historique des paiements</h1>
      {payments.isPending && <p role="status">Chargement…</p>}
      {payments.isError && <Alert>Impossible de charger l’historique. Réessayez.</Alert>}
      {receiptError && <Alert>{receiptError}</Alert>}
      {payments.data && rows.length === 0 && <p>Aucun paiement pour le moment.</p>}
      {rows.length > 0 && (
        <table style={{ width: '100%', borderCollapse: 'collapse' }}>
          <thead>
            <tr>
              <th scope="col" style={{ textAlign: 'left' }}>Date</th>
              <th scope="col" style={{ textAlign: 'left' }}>Enfant</th>
              <th scope="col" style={{ textAlign: 'left' }}>Moyen</th>
              <th scope="col" style={{ textAlign: 'right' }}>Montant</th>
              <th scope="col" style={{ textAlign: 'left' }}>Statut</th>
              <th scope="col" style={{ textAlign: 'left' }}>Reçu</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((payment) => (
              <tr key={payment.uuid ?? payment.id}>
                <td>{formatDate(payment.paid_at ?? payment.created_at)}</td>
                <td>{payment.student_name ?? '—'}</td>
                <td>{payment.method ? METHOD_LABELS[payment.method] : '—'}</td>
                <td style={{ textAlign: 'right' }}>{formatAmount(payment.amount)}</td>
                <td>
                  {payment.status ? PAYMENT_STATUS_LABELS[payment.status] : '—'}
                  {payment.status === 'failed' && payment.failure_reason ? ` (${payment.failure_reason})` : ''}
                </td>
                <td>
                  {hasReceipt(payment) ? (
                    <button type="button" onClick={() => void openReceipt(payment)} disabled={downloading === payment.uuid} aria-label={`Reçu ${payment.receipt_number} de ${payment.student_name ?? 'l’élève'}`}>
                      Reçu {payment.receipt_number}
                    </button>
                  ) : (
                    '—'
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {lastPage > 1 && (
        <nav aria-label="Pagination" style={{ display: 'flex', gap: 12, alignItems: 'center', marginTop: 12 }}>
          <button type="button" onClick={() => setPage(page - 1)} disabled={page <= 1}>Précédent</button>
          <span>Page {page} sur {lastPage}</span>
          <button type="button" onClick={() => setPage(page + 1)} disabled={page >= lastPage}>Suivant</button>
        </nav>
      )}
    </>
  );
}
