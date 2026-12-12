import { useState, type FormEvent } from 'react';
import { useMe } from '@/features/auth/api';
import { validationErrors } from '@/lib/api';
import { formatAmount } from '@/lib/format';
import {
  canApproveOrRejectRefund,
  canProcessRefund,
  canRequestRefund,
  refundErrorMessage as getApiErrorMessage,
  refundStatusLabels,
  useApproveRefund,
  useProcessRefund,
  useRefunds,
  useRejectRefund,
  useRequestRefund,
  type Refund,
  type RefundStatus,
} from '../api';

const STATUS_OPTIONS: Array<{ value: '' | RefundStatus; label: string }> = [
  { value: '', label: 'Tous les statuts' },
  { value: 'requested', label: 'Demandé' },
  { value: 'approved', label: 'Approuvé' },
  { value: 'rejected', label: 'Refusé' },
  { value: 'processed', label: 'Traité' },
];

export function RefundsPage() {
  const { data: me } = useMe();
  const [statusFilter, setStatusFilter] = useState<'' | RefundStatus>('');
  const [paymentUuid, setPaymentUuid] = useState('');
  const [amount, setAmount] = useState('');
  const [reason, setReason] = useState('');
  const [rejectReasonById, setRejectReasonById] = useState<Record<number, string>>({});
  const [providerRefById, setProviderRefById] = useState<Record<number, string>>({});
  const [actionError, setActionError] = useState<string | null>(null);

  const refundsQuery = useRefunds(statusFilter);
  const requestRefund = useRequestRefund();
  const approveRefund = useApproveRefund();
  const rejectRefund = useRejectRefund();
  const processRefund = useProcessRefund();

  const fieldErrors = validationErrors(requestRefund.error);
  const role = me?.role;
  const refunds: Refund[] = refundsQuery.data?.data ?? [];

  async function handleCreateRefund(e: FormEvent) {
    e.preventDefault();
    setActionError(null);
    try {
      await requestRefund.mutateAsync({
        payment_uuid: paymentUuid.trim(),
        amount: Number(amount),
        reason: reason.trim(),
      });
      setPaymentUuid('');
      setAmount('');
      setReason('');
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Impossible de créer la demande de remboursement.'));
    }
  }

  async function handleApprove(id: number) {
    setActionError(null);
    try {
      await approveRefund.mutateAsync(id);
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Erreur lors de l’approbation du remboursement.'));
    }
  }

  async function handleReject(id: number) {
    setActionError(null);
    const rejectReason = (rejectReasonById[id] ?? '').trim();
    if (!rejectReason) {
      setActionError('Veuillez saisir un motif de refus.');
      return;
    }
    try {
      await rejectRefund.mutateAsync({ id, reason: rejectReason });
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Erreur lors du refus du remboursement.'));
    }
  }

  async function handleProcess(id: number) {
    setActionError(null);
    const providerRef = (providerRefById[id] ?? '').trim();
    if (!providerRef) {
      setActionError('Veuillez saisir la référence de transfert.');
      return;
    }
    try {
      await processRefund.mutateAsync({ id, provider_ref: providerRef });
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Erreur lors du traitement du remboursement.'));
    }
  }

  return (
    <section aria-label="Gestion des remboursements">
      <h1>Remboursements</h1>

      <div style={{ marginBottom: 16 }}>
        <label htmlFor="refund-status-filter">Filtrer par statut : </label>
        <select
          id="refund-status-filter"
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value as '' | RefundStatus)}
        >
          {STATUS_OPTIONS.map((opt) => (
            <option key={opt.value || 'all'} value={opt.value}>
              {opt.label}
            </option>
          ))}
        </select>
      </div>

      {actionError && <p role="alert">{actionError}</p>}
      {refundsQuery.isError && (
        <p role="alert">{getApiErrorMessage(refundsQuery.error, 'Impossible de charger les remboursements.')}</p>
      )}

      {canRequestRefund(role) && (
        <form
          onSubmit={handleCreateRefund}
          style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 24, maxWidth: 420 }}
        >
          <h2>Nouvelle demande de remboursement</h2>
          <label>
            UUID du paiement
            <input value={paymentUuid} onChange={(e) => setPaymentUuid(e.target.value)} required />
          </label>
          {fieldErrors?.payment_uuid?.[0] && <p role="alert">{fieldErrors.payment_uuid[0]}</p>}

          <label>
            Montant (FCFA)
            <input type="number" min={1} value={amount} onChange={(e) => setAmount(e.target.value)} required />
          </label>
          {fieldErrors?.amount?.[0] && <p role="alert">{fieldErrors.amount[0]}</p>}

          <label>
            Motif
            <input value={reason} onChange={(e) => setReason(e.target.value)} required />
          </label>
          {fieldErrors?.reason?.[0] && <p role="alert">{fieldErrors.reason[0]}</p>}

          <button type="submit" disabled={requestRefund.isPending}>
            Demander le remboursement
          </button>
        </form>
      )}

      {refundsQuery.isLoading ? (
        <p>Chargement des remboursements...</p>
      ) : (
        <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Paiement</th>
              <th>Montant</th>
              <th>Motif</th>
              <th>Demandeur</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            {refunds.map((refund) => {
              const id = refund.id;
              if (id === undefined) return null;
              const allowApproveReject = canApproveOrRejectRefund(role, refund, me);
              const allowProcess = canProcessRefund(role, refund);
              return (
                <tr key={id}>
                  <td>#{id}</td>
                  <td>{refund.payment_uuid ?? '—'}</td>
                  <td>{formatAmount(refund.amount)}</td>
                  <td>{refund.reason ?? '—'}</td>
                  <td>{refund.requested_by ?? '—'}</td>
                  <td>
                    {refund.status ? refundStatusLabels[refund.status] : '—'}
                    {refund.rejection_reason && <small> ({refund.rejection_reason})</small>}
                  </td>
                  <td>
                    {allowApproveReject && (
                      <>
                        <button type="button" onClick={() => void handleApprove(id)}>
                          Approuver
                        </button>
                        <input
                          aria-label={`Motif de refus #${id}`}
                          placeholder="Motif de refus"
                          value={rejectReasonById[id] ?? ''}
                          onChange={(e) =>
                            setRejectReasonById((prev) => ({ ...prev, [id]: e.target.value }))
                          }
                        />
                        <button type="button" onClick={() => void handleReject(id)}>
                          Refuser
                        </button>
                      </>
                    )}
                    {allowProcess && (
                      <>
                        <input
                          aria-label={`Référence transfert #${id}`}
                          placeholder="Référence transfert"
                          value={providerRefById[id] ?? ''}
                          onChange={(e) =>
                            setProviderRefById((prev) => ({ ...prev, [id]: e.target.value }))
                          }
                        />
                        <button type="button" onClick={() => void handleProcess(id)}>
                          Traiter
                        </button>
                      </>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
        </div>
      )}
    </section>
  );
}
