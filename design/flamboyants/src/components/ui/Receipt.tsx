// Le reçu : un ticket dentelé, et un cachet qui se pose dessus.
// `pose` va de 0 à 1 et règle l'arrivée du cachet ; à 1 il est appliqué.
import { SCHOOL, FEE_LABELS, type Payment } from '../../mocks/school'
import { dateTime, formatFcfa, formatNumber } from '../../lib/finance'
import { Flower } from './Flower'

type Props = {
  payment: Payment
  studentName: string
  schoolClass?: string
  settle?: number
  exit?: number
}

export function Receipt({ payment, studentName, schoolClass, settle = 1, exit = 1 }: Props) {
  const details: [string, string][] = [
    ['Référence', payment.reference],
    ['Date', dateTime(payment.date)],
    ['Élève', schoolClass ? `${studentName} · ${schoolClass}` : studentName],
    // Un règlement qui déborde sur la ligne suivante montre sa répartition.
    payment.allocations && payment.allocations.length > 1
      ? ['Imputation', payment.allocations.map((a) => `${FEE_LABELS[a.line]} ${formatNumber(a.amount)}`).join(' · ')]
      : ['Ligne', FEE_LABELS[payment.line]],
    ['Mode', payment.operator],
  ]
  if (payment.agent) details.push(['Encaissé par', payment.agent])

  // Le cachet tombe de haut, tourné, puis se plaque.
  const stamp = {
    opacity: Math.min(1, settle * 3),
    transform: `rotate(${-12 + 4 * settle}deg) scale(${1.6 - 0.6 * settle})`,
  }

  return (
    <div className="recu imprimable" style={{ transform: `translateY(${(1 - exit) * -100}%)` }}>
      <div className="recu-tete">
        <span className="recu-signe">
          <Flower size={22} simple />
        </span>
        <span>
          <b>{SCHOOL.name}</b>
          <small>{SCHOOL.city} · année {SCHOOL.year}</small>
        </span>
      </div>
      <dl className="recu-lignes">
        {details.map(([key, value]) => (
          <div key={key}>
            <dt>{key}</dt>
            <dd>{value}</dd>
          </div>
        ))}
      </dl>
      <div className="recu-total">
        <span>Montant réglé</span>
        <b className="chiffres">{formatFcfa(payment.amount)}</b>
      </div>
      {settle > 0 && (
        <span className="recu-cachet" style={stamp} aria-label="Payé">
          Payé
          <small>{payment.date.slice(0, 10).split('-').reverse().join('.')}</small>
        </span>
      )}
    </div>
  )
}
