import { useState } from 'react';
import { Link } from 'react-router-dom';
import { MomoPaymentDialog } from '@/features/payments/components/MomoPaymentDialog';
import { formatAmount, formatDate } from '@/lib/format';
import { childStatementPath } from '@/routes/paths';
import { statementErrorMessage, useStatement, type Enrollment } from '../api';
import { childName, ENROLLMENT_STATUS_LABELS, nextDue } from '../labels';

/** Une carte par enfant : classe, reste à payer, prochaine échéance, accès au relevé et paiement. */
export function ChildCard({ enrollment, phone }: { enrollment: Enrollment; phone?: string }) {
  const statement = useStatement(enrollment.id);
  const [paying, setPaying] = useState(false);
  const name = childName(enrollment);
  const totals = statement.data?.totals;
  const remaining = totals?.remaining ?? enrollment.balance ?? 0;
  const upcoming = statement.data ? nextDue(statement.data.lines ?? []) : undefined;

  return (
    <li style={{ border: '1px solid #d1d5db', borderRadius: 8, padding: 16, display: 'flex', flexDirection: 'column', gap: 8 }}>
      <h2 style={{ margin: 0, fontSize: '1.1rem' }}>{name}</h2>
      <p style={{ margin: 0 }}>
        {enrollment.class?.name ?? 'Classe non renseignée'}
        {enrollment.student?.matricule ? ` · ${enrollment.student.matricule}` : ''}
        {enrollment.status ? ` · ${ENROLLMENT_STATUS_LABELS[enrollment.status]}` : ''}
      </p>

      {statement.isError && <p role="alert">{statementErrorMessage(statement.error)}</p>}
      {statement.isPending && <p role="status">Chargement du relevé…</p>}
      {totals && (
        <>
          <p style={{ margin: 0 }}>
            {formatAmount(totals.paid)} réglés sur {formatAmount(totals.due)}
            {(totals.overdue ?? 0) > 0 && <strong style={{ color: '#b42318' }}> · {formatAmount(totals.overdue)} en retard</strong>}
          </p>
          <p style={{ margin: 0 }}>
            Solde restant : <strong>{formatAmount(remaining)}</strong>
          </p>
          <p style={{ margin: 0 }}>
            {upcoming
              ? `Prochaine échéance : ${formatDate(upcoming.due_date)} (${upcoming.label}, ${formatAmount(upcoming.remaining)})`
              : remaining > 0
                ? 'Aucune échéance datée.'
                : 'Tout est réglé.'}
          </p>
        </>
      )}

      <div style={{ display: 'flex', gap: 12, alignItems: 'center', flexWrap: 'wrap' }}>
        {enrollment.id !== undefined && <Link to={childStatementPath(enrollment.id)} aria-label={`Relevé de ${name}`}>Voir le relevé</Link>}
        <button type="button" onClick={() => setPaying(true)} disabled={!totals || remaining <= 0} aria-label={`Payer pour ${name}`}>
          Payer
        </button>
      </div>

      {paying && enrollment.id !== undefined && (
        <MomoPaymentDialog enrollmentId={enrollment.id} remaining={remaining} defaultPhone={phone} onClose={() => setPaying(false)} />
      )}
    </li>
  );
}
