import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { validationErrors } from '@/lib/api';
import { formatAmount } from '@/lib/format';
import {
  downloadReceipt,
  isFinal,
  POLL_TIMEOUT_MS,
  toPayerPhone,
  useInitiateMomo,
  usePaymentStatus,
  type Payment,
} from '../api';
import { Field, Modal } from './ui';

export interface MomoPaymentDialogProps {
  enrollmentId: number;
  /** Reste à payer : plafond du montant. */
  remaining: number;
  /** Ligne de frais visée en priorité (bouton « Payer » d'une ligne du relevé). */
  studentFeeId?: number;
  /** Montant proposé, par défaut le reste à payer. */
  defaultAmount?: number;
  defaultPhone?: string;
  onClose: () => void;
}

type Step = 'form' | 'waiting' | 'success' | 'failure' | 'timeout';

/** US-30 : paiement Mobile Money depuis le relevé. */
export function MomoPaymentDialog({ enrollmentId, remaining, studentFeeId, defaultAmount, defaultPhone = '', onClose }: MomoPaymentDialogProps) {
  const queryClient = useQueryClient();
  const initiate = useInitiateMomo();
  const [phone, setPhone] = useState(defaultPhone);
  const [amount, setAmount] = useState(String(Math.min(defaultAmount ?? remaining, remaining)));
  const [errors, setErrors] = useState<{ phone?: string; amount?: string; form?: string }>({});
  const [payment, setPayment] = useState<Payment | null>(null);
  const [timedOut, setTimedOut] = useState(false);
  // Une clé par tentative : un double clic n'envoie qu'un paiement.
  const idempotencyKey = useRef(crypto.randomUUID());

  const status = usePaymentStatus(payment?.uuid, Boolean(payment) && !timedOut);
  const current = status.data ?? payment;
  const finalStatus = isFinal(current?.status) ? current?.status : undefined;

  const step: Step = !payment
    ? 'form'
    : finalStatus === 'succeeded'
      ? 'success'
      : finalStatus
        ? 'failure'
        : timedOut
          ? 'timeout'
          : 'waiting';

  // Arrêt du suivi au bout de 2 minutes sans statut définitif.
  useEffect(() => {
    if (!payment) return;
    const timer = setTimeout(() => setTimedOut(true), POLL_TIMEOUT_MS);
    return () => clearTimeout(timer);
  }, [payment]);

  // Succès : le relevé se met à jour.
  useEffect(() => {
    if (step === 'success') void queryClient.invalidateQueries({ queryKey: ['enrollments', enrollmentId] });
  }, [step, enrollmentId, queryClient]);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    const payerPhone = toPayerPhone(phone);
    const value = /^\d+$/.test(amount.replace(/\s/g, '')) ? Number(amount.replace(/\s/g, '')) : NaN;
    const next = {
      phone: payerPhone ? undefined : 'Numéro béninois à 10 chiffres, par exemple 01 96 10 45 22.',
      amount: !(value > 0) ? 'Saisissez un montant entier en FCFA.' : value > remaining ? `Le montant ne peut pas dépasser le reste à payer (${formatAmount(remaining)}).` : undefined,
    };
    setErrors(next);
    if (next.phone || next.amount || !payerPhone) return;

    initiate.mutate(
      { body: { enrollment_id: enrollmentId, amount: value, payer_phone: payerPhone, ...(studentFeeId ? { student_fee_id: studentFeeId } : {}) }, idempotencyKey: idempotencyKey.current },
      {
        onSuccess: (created) => {
          setTimedOut(false);
          setPayment(created);
        },
        onError: (error) => {
          const fields = validationErrors(error);
          if (fields) return setErrors({ phone: fields.payer_phone?.[0], amount: fields.amount?.[0], form: fields.enrollment_id?.[0] ?? fields.student_fee_id?.[0] });
          setErrors({ form: 'L’opérateur ne répond pas. Aucun montant n’a été débité ; réessayez dans un instant.' });
          idempotencyKey.current = crypto.randomUUID();
        },
      },
    );
  };

  const retry = () => {
    idempotencyKey.current = crypto.randomUUID();
    setPayment(null);
    setTimedOut(false);
  };

  return (
    <Modal title="Payer par Mobile Money" onClose={onClose}>
      {step === 'form' && (
        <form onSubmit={submit} noValidate style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <p style={{ margin: 0 }}>Reste à payer : {formatAmount(remaining)}</p>
          {errors.form && <p role="alert" style={{ margin: 0, color: '#b42318' }}>{errors.form}</p>}
          <Field label="Numéro Mobile Money" type="tel" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} error={errors.phone} placeholder="01 96 10 45 22" />
          <Field label="Montant (FCFA)" inputMode="numeric" value={amount} onChange={(e) => setAmount(e.target.value)} error={errors.amount} hint={`Au plus ${formatAmount(remaining)}`} />
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" onClick={onClose}>
              Annuler
            </button>
            <button type="submit" disabled={initiate.isPending}>
              Payer
            </button>
          </div>
        </form>
      )}

      {step === 'waiting' && current && (
        <div role="status" aria-live="polite">
          <p>Une demande de {formatAmount(current.amount)} a été envoyée au {current.payer_phone ?? 'numéro indiqué'}.</p>
          <p>Validez-la sur votre téléphone avec votre code secret Mobile Money.</p>
        </div>
      )}

      {step === 'success' && current && (
        <div role="status" aria-live="polite">
          <p>
            <strong>Paiement réussi.</strong> {formatAmount(current.amount)} ont été reçus.
          </p>
          {current.receipt_number && <p>Reçu n° {current.receipt_number}</p>}
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" onClick={() => void downloadReceipt(current)}>
              Télécharger le reçu
            </button>
            <button type="button" onClick={onClose}>
              Fermer
            </button>
          </div>
        </div>
      )}

      {step === 'failure' && current && (
        <div role="alert">
          <p>
            <strong>Paiement échoué.</strong> {current.failure_reason ?? 'L’opérateur a refusé le paiement.'}
          </p>
          <p>Aucun montant n’a été débité.</p>
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" onClick={onClose}>
              Fermer
            </button>
            <button type="button" onClick={retry}>
              Réessayer
            </button>
          </div>
        </div>
      )}

      {step === 'timeout' && (
        <div role="status" aria-live="polite">
          <p>
            <strong>Paiement toujours en attente.</strong>
          </p>
          <p>L’opérateur n’a pas encore répondu. Le statut se mettra à jour automatiquement dans l’historique des paiements ; ne relancez pas le paiement.</p>
          <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
            <button type="button" onClick={onClose}>
              Fermer
            </button>
          </div>
        </div>
      )}
    </Modal>
  );
}
