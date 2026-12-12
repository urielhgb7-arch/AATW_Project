import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { MomoPaymentDialog } from '@/features/payments/components/MomoPaymentDialog';
import { formatAmount } from '@/lib/format';
import { parentPaths } from '@/routes/paths';
import { statementErrorMessage, useStatement, type StudentFee } from '../api';
import { StatementLines } from '../components/StatementLines';
import { Alert } from '../components/ui';
import { childName } from '../labels';

/** Relevé d'un enfant, avec le paiement Mobile Money de tout le solde ou d'une ligne. */
export function ChildStatementPage() {
  const params = useParams();
  const enrollmentId = Number(params.enrollmentId);
  const { data: user } = useMe();
  const statement = useStatement(Number.isInteger(enrollmentId) ? enrollmentId : undefined);
  const [paying, setPaying] = useState<StudentFee | 'all' | null>(null);

  const data = statement.data;
  const remaining = data?.totals?.remaining ?? 0;
  const name = data?.enrollment ? childName(data.enrollment) : null;

  return (
    <>
      <p>
        <Link to={parentPaths.root}>← Mes enfants</Link>
      </p>
      <h1>{name ? `Relevé de ${name}` : 'Relevé'}</h1>
      {statement.isPending && <p role="status">Chargement…</p>}
      {statement.isError && <Alert>{statementErrorMessage(statement.error)}</Alert>}
      {data && (
        <>
          <p>
            {data.enrollment?.class?.name}
            {data.enrollment?.class?.name && ' · '}
            Solde restant : <strong>{formatAmount(remaining)}</strong>
          </p>
          <StatementLines statement={data} onPay={setPaying} />
          <p>
            <button type="button" onClick={() => setPaying('all')} disabled={remaining <= 0}>
              Payer le solde
            </button>
          </p>
        </>
      )}

      {paying && data && (
        <MomoPaymentDialog
          enrollmentId={enrollmentId}
          remaining={remaining}
          studentFeeId={paying === 'all' ? undefined : paying.id}
          defaultAmount={paying === 'all' ? remaining : paying.remaining}
          defaultPhone={user?.phone}
          onClose={() => setPaying(null)}
        />
      )}
    </>
  );
}
