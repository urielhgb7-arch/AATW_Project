import { formatAmount, formatDate } from '@/lib/format';
import type { Statement, StudentFee } from '../api';
import { FEE_STATUS_LABELS, isOpen } from '../labels';

interface StatementLinesProps {
  statement: Statement;
  onPay: (line: StudentFee) => void;
}

/**
 * Relevé en lecture : une ligne par frais, avec dû, payé, reste et statut, et un bouton « Payer » par ligne.
 * Écrit en attendant StatementTable (US-21) : à remplacer par ce composant dès qu'il est sur develop.
 */
export function StatementLines({ statement, onPay }: StatementLinesProps) {
  const lines = statement.lines ?? [];
  const totals = statement.totals;

  return (
    <table style={{ width: '100%', borderCollapse: 'collapse' }}>
      <caption style={{ textAlign: 'left', fontWeight: 600, padding: '8px 0' }}>Frais de l’année</caption>
      <thead>
        <tr>
          <th scope="col" style={{ textAlign: 'left' }}>Frais</th>
          <th scope="col" style={{ textAlign: 'left' }}>Échéance</th>
          <th scope="col" style={{ textAlign: 'right' }}>Dû</th>
          <th scope="col" style={{ textAlign: 'right' }}>Payé</th>
          <th scope="col" style={{ textAlign: 'right' }}>Reste</th>
          <th scope="col" style={{ textAlign: 'left' }}>Statut</th>
          <th scope="col"><span style={{ position: 'absolute', left: -9999 }}>Action</span></th>
        </tr>
      </thead>
      <tbody>
        {lines.map((line) => (
          <tr key={line.id ?? line.label}>
            <th scope="row" style={{ textAlign: 'left', fontWeight: 400 }}>{line.label}</th>
            <td>{formatDate(line.due_date)}</td>
            <td style={{ textAlign: 'right' }}>{formatAmount(line.amount_due)}</td>
            <td style={{ textAlign: 'right' }}>{formatAmount(line.amount_paid)}</td>
            <td style={{ textAlign: 'right' }}>{formatAmount(line.remaining)}</td>
            <td style={{ color: line.status === 'overdue' ? '#b42318' : undefined }}>{line.status ? FEE_STATUS_LABELS[line.status] : '—'}</td>
            <td>
              {isOpen(line) && (
                <button type="button" onClick={() => onPay(line)} aria-label={`Payer ${line.label}`}>
                  Payer
                </button>
              )}
            </td>
          </tr>
        ))}
      </tbody>
      {totals && (
        <tfoot>
          <tr>
            <th scope="row" colSpan={2} style={{ textAlign: 'left' }}>Total</th>
            <td style={{ textAlign: 'right' }}>{formatAmount(totals.due)}</td>
            <td style={{ textAlign: 'right' }}>{formatAmount(totals.paid)}</td>
            <td style={{ textAlign: 'right', fontWeight: 700 }}>{formatAmount(totals.remaining)}</td>
            <td colSpan={2}>{(totals.overdue ?? 0) > 0 && <span style={{ color: '#b42318' }}>dont {formatAmount(totals.overdue)} en retard</span>}</td>
          </tr>
        </tfoot>
      )}
    </table>
  );
}
