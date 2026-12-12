import { formatAmount } from '@/lib/format';
import type { SummaryLine } from '../summary';

interface SummaryStepProps {
  student: string;
  guardian: string;
  className: string;
  yearLabel: string;
  lines: SummaryLine[];
  total: number;
  /** Les barèmes du niveau n'ont pas pu être lus : le total serait faux. */
  incomplete: boolean;
}

/** Étape 3 : récapitulatif avant l'envoi. */
export function SummaryStep({ student, guardian, className, yearLabel, lines, total, incomplete }: SummaryStepProps) {
  return (
    <>
      <dl style={{ display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '4px 16px', margin: 0 }}>
        <dt>Élève</dt>
        <dd style={{ margin: 0 }}>{student}</dd>
        <dt>Parent payeur</dt>
        <dd style={{ margin: 0 }}>{guardian}</dd>
        <dt>Année scolaire</dt>
        <dd style={{ margin: 0 }}>{yearLabel}</dd>
        <dt>Classe</dt>
        <dd style={{ margin: 0 }}>{className}</dd>
      </dl>

      <table style={{ width: '100%', borderCollapse: 'collapse' }}>
        <caption style={{ textAlign: 'left', fontWeight: 600, padding: '8px 0' }}>Frais de l’année</caption>
        <thead>
          <tr>
            <th scope="col" style={{ textAlign: 'left' }}>Frais</th>
            <th scope="col" style={{ textAlign: 'right' }}>Montant</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((line) => (
            <tr key={line.key}>
              <td>
                {line.label}
                {line.kind === 'tuition' && ' (payée en tranches)'}
                {line.optional && ' (facultatif)'}
              </td>
              <td style={{ textAlign: 'right' }}>{formatAmount(line.amount)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr>
            <th scope="row" style={{ textAlign: 'left' }}>Total</th>
            <td style={{ textAlign: 'right', fontWeight: 700 }}>{formatAmount(total)}</td>
          </tr>
        </tfoot>
      </table>
      {incomplete && <p role="alert">Les frais de ce niveau n’ont pas pu être lus : le total n’est pas fiable.</p>}
      <p style={{ margin: 0 }}>L’inscription reste en attente jusqu’au règlement des frais d’inscription.</p>
    </>
  );
}
