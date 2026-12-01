// Le paiement Mobile Money, de la saisie au reçu.
//
// Cinq états, et chacun se voit : la saisie ; l'attente, où le téléphone du
// parent affiche la demande et un anneau décompte le temps qui reste ; le
// reçu, qui sort de sa fente et reçoit son cachet ; le délai dépassé ;
// l'annulation. ?modale=momo&etape=attente&t=12 fige n'importe lequel.
import { useEffect, useState } from 'react'
import { Icon } from '../../../components/ui/Icon'
import { Receipt } from '../../../components/ui/Receipt'
import { CloseButton, Modal } from '../../../components/ui/primitives'
import { SCHOOL, type Student, type Operator, type Payment } from '../../../mocks/school'
import { formatFcfa, nowIso, formatNumber, fullName, newReference, balance } from '../../../lib/finance'
import { navigate, useStore } from '../../../lib/store'
import { EASE_OUT, queryParam, track, useClock } from '../../../lib/timing'

export type Step = 'saisie' | 'attente' | 'succes' | 'delai' | 'annule'

const WAIT_SECONDS = 60 // secondes laissées au parent pour valider sur son téléphone

type Props = { student: Student | null; close: () => void; initialStep?: Step }

export default function PaymentModal({ student, close, initialStep = 'saisie' }: Props) {
  const [step, setStep] = useState<Step>(initialStep)
  const [operator, setOperator] = useState<Operator>('MTN MoMo')
  const [phone, setPhone] = useState('96 10 45 22')
  const [choice, setChoice] = useState<'overdue' | 'full' | 'other'>('overdue')
  const [otherAmount, setOtherAmount] = useState('')
  const [payment, setPayment] = useState<Payment | null>(null)
  const { dispatch, announce } = useStore()

  useEffect(() => {
    if (student) setStep(initialStep)
  }, [student, initialStep])

  const s = student ? balance(student) : null
  const overdueAmount = s?.overdueAmount ?? 0
  const maxAmount = s?.remaining ?? 0
  const amount = choice === 'overdue' ? overdueAmount : choice === 'full' ? maxAmount : Number(otherAmount.replace(/\D/g, '')) || 0
  const digits = phone.replace(/\D/g, '')
  const phoneError = digits.length > 0 && digits.length !== 8 ? 'Le numéro compte huit chiffres après +229.' : null
  const amountError =
    choice === 'other' && otherAmount && (amount < 1000 || amount > maxAmount)
      ? `Entre 1 000 et ${formatFcfa(maxAmount)}.`
      : null
  const valid = !!student && digits.length === 8 && amount >= 1000 && amount <= maxAmount

  function confirm() {
    if (!valid || !student || !s?.nextLine) return
    setPayment({
      reference: newReference('MOMO'),
      date: nowIso(),
      studentId: student.id,
      line: s.nextLine.key,
      amount,
      operator,
      status: 'succeeded',
    })
    setStep('attente')
  }

  function submit() {
    if (!payment) return
    dispatch({ type: 'payer', payment })
    announce(`${formatFcfa(payment.amount)} reçus, le solde est à jour.`)
    setStep('succes')
  }

  const label =
    step === 'saisie' ? 'Payer par Mobile Money' : step === 'succes' ? 'Reçu de paiement' : 'Paiement en cours'

  return (
    <Modal open={!!student} close={close} ariaLabel={label} extraClass={`paiement etape-${step}`}>
      <CloseButton close={close} />
      {student && s && step === 'saisie' && (
        <Entry
          student={student}
          nextLine={s.nextLine?.label ?? '-'}
          {...{ operator, setOperator, phone, setPhone, choice, setChoice, otherAmount, setOtherAmount }}
          overdueAmount={overdueAmount}
          maxAmount={maxAmount}
          amount={amount}
          phoneError={phoneError}
          amountError={amountError}
          valid={valid}
          confirm={confirm}
        />
      )}
      {step === 'attente' && (
        <Waiting
          operator={operator}
          amount={payment?.amount ?? amount}
          phone={phone}
          submit={submit}
          cancel={() => setStep('annule')}
          expire={() => setStep('delai')}
        />
      )}
      {step === 'succes' && student && (
        <Success
          payment={payment ?? example(student, operator, amount)}
          student={student}
          close={close}
        />
      )}
      {step === 'delai' && <Timeout close={close} />}
      {step === 'annule' && <Cancelled retry={() => setStep('saisie')} close={close} />}
    </Modal>
  )
}

/** Le paiement montré quand on fige l'étape du reçu par l'adresse. */
function example(student: Student, operator: Operator, amount: number): Payment {
  return { reference: 'MOMO-250422-5137', date: `${SCHOOL.today}T10:42`, studentId: student.id, line: 't2', amount: amount || 40000, operator, status: 'succeeded' }
}

// ─── Saisie ──────────────────────────────────────────────────────────────

type InputProps = {
  student: Student
  nextLine: string
  operator: Operator
  setOperator: (o: Operator) => void
  phone: string
  setPhone: (t: string) => void
  choice: 'overdue' | 'full' | 'other'
  setChoice: (c: 'overdue' | 'full' | 'other') => void
  otherAmount: string
  setOtherAmount: (a: string) => void
  overdueAmount: number
  maxAmount: number
  amount: number
  phoneError: string | null
  amountError: string | null
  valid: boolean
  confirm: () => void
}

function Entry(p: InputProps) {
  const options: { key: 'overdue' | 'full' | 'other'; title: string; value?: number }[] = [
    { key: 'overdue', title: 'Solder le retard', value: p.overdueAmount },
    { key: 'full', title: 'Tout solder', value: p.maxAmount },
    { key: 'other', title: 'Autre montant' },
  ]
  const operators: Operator[] = ['MTN MoMo', 'Moov Money']
  return (
    <form
      onSubmit={(e) => {
        e.preventDefault()
        p.confirm()
      }}
    >
      <span className="medaillon">
        <Icon name="phone" size={22} />
      </span>
      <h2>Payer par Mobile Money</h2>
      <p className="chapo">
        Pour {fullName(p.student)}, imputé d'abord sur <b>{p.nextLine}</b>, la plus ancienne ligne non soldée.
      </p>

      <div className="modale-corps">
        <fieldset className="champ sans-cadre">
          <legend>Opérateur</legend>
          <div className="glisseur" style={{ ['--rang' as string]: operators.indexOf(p.operator) }}>
            <span className="glisseur-pastille" aria-hidden="true" />
            {operators.map((name) => (
              <label key={name} className={p.operator === name ? 'actif' : ''}>
                <input type="radio" name="operateur" className="vh" checked={p.operator === name} onChange={() => p.setOperator(name)} />
                <span className={`op-logo ${name === 'MTN MoMo' ? 'mtn' : 'moov'}`}>{name === 'MTN MoMo' ? 'MTN' : 'MOOV'}</span>
                {name}
              </label>
            ))}
          </div>
        </fieldset>

        <label className="champ">
          <span>Numéro de téléphone</span>
          <span className="groupe-saisie">
            <span>+229</span>
            <input
              className="saisie chiffres"
              inputMode="numeric"
              value={p.phone}
              aria-invalid={!!p.phoneError || undefined}
              onChange={(e) => {
                const rawDigits = e.target.value.replace(/\D/g, '').slice(0, 8)
                p.setPhone(rawDigits.replace(/(\d{2})(?=\d)/g, '$1 '))
              }}
            />
          </span>
          {p.phoneError && <small className="faute">{p.phoneError}</small>}
        </label>

        <fieldset className="champ sans-cadre">
          <legend>Montant à payer</legend>
          <div className="montants">
            {options.map((option) => {
              const isEmpty = option.value !== undefined && option.value <= 0
              return (
                <label key={option.key} className={`montant${p.choice === option.key ? ' actif' : ''}${isEmpty ? ' vide' : ''}`}>
                  <input
                    type="radio"
                    name="montant"
                    className="vh"
                    disabled={isEmpty}
                    checked={p.choice === option.key}
                    onChange={() => p.setChoice(option.key)}
                  />
                  <span>{option.title}</span>
                  {option.value !== undefined && <b className="chiffres">{isEmpty ? 'Rien à régler' : formatFcfa(option.value)}</b>}
                </label>
              )
            })}
          </div>
          {p.choice === 'other' && (
            <span className="groupe-saisie apparition">
              <input
                className="saisie chiffres"
                inputMode="numeric"
                placeholder="Ex. 25 000"
                autoFocus
                value={p.otherAmount}
                aria-invalid={!!p.amountError || undefined}
                onChange={(e) => {
                  const n = e.target.value.replace(/\D/g, '')
                  p.setOtherAmount(n ? formatNumber(Number(n)) : '')
                }}
              />
              <span>FCFA</span>
            </span>
          )}
          <small className={p.amountError ? 'faute' : ''}>{p.amountError ?? `Plafond : ${formatFcfa(p.maxAmount)}, le solde restant.`}</small>
        </fieldset>

        <div className="recap">
          <span>Montant demandé</span>
          <b className="chiffres">{formatFcfa(p.amount)}</b>
        </div>

        <button className="bouton plein large" type="submit" disabled={!p.valid}>
          Envoyer la demande sur mon téléphone
        </button>
        <p className="note">La confirmation se fait sur votre téléphone, avec votre code {p.operator}.</p>
      </div>
    </form>
  )
}

// ─── Attente ─────────────────────────────────────────────────────────────

function Waiting({
  operator,
  amount,
  phone,
  submit,
  cancel,
  expire,
}: {
  operator: Operator
  amount: number
  phone: string
  submit: () => void
  cancel: () => void
  expire: () => void
}) {
  const frozen = queryParam('etape') === 'attente' && queryParam('t') !== null ? Number(queryParam('t')) : null
  const t = useClock(WAIT_SECONDS, true, frozen)
  const [checking, setChecking] = useState(false)
  const remaining = Math.max(0, Math.ceil(WAIT_SECONDS - t))
  const arrival = track(t, 0.2, 0.9)
  const screen = track(t, 0.9, 0.7)

  useEffect(() => {
    if (frozen === null && t >= WAIT_SECONDS) expire()
  }, [t, frozen, expire])

  const circumference = 2 * Math.PI * 46
  return (
    <div className="attente-vue">
      <div className="attente-scene" aria-hidden="true">
        <svg className="anneau" viewBox="0 0 100 100">
          <circle cx="50" cy="50" r="46" className="anneau-fond" />
          <circle
            cx="50"
            cy="50"
            r="46"
            className="anneau-temps"
            strokeDasharray={circumference}
            strokeDashoffset={circumference * (t / WAIT_SECONDS)}
          />
        </svg>
        <div className="telephone" style={{ transform: `translateY(${(1 - arrival) * 40}px) rotate(${(1 - arrival) * -6}deg)`, opacity: arrival }}>
          <span className="telephone-encoche" />
          <div className="telephone-ecran" style={{ opacity: screen }}>
            <small>{operator}</small>
            <p>
              Paiement de <b>{formatFcfa(amount)}</b> à LES FLAMBOYANTS.
            </p>
            <p>Entrez votre code secret pour confirmer.</p>
            <span className="telephone-code">• • • • •</span>
          </div>
        </div>
      </div>

      <h2>Validez sur votre téléphone</h2>
      <p className="chapo">
        Une demande vient d'arriver sur le <b className="chiffres">+229 {phone}</b>. Composez votre code secret{' '}
        {operator} pour la confirmer.
      </p>
      <p className="attente-compte" aria-live="polite">
        <Icon name="clock" size={16} /> Il reste <b className="chiffres">{remaining} s</b> avant l'expiration de la demande.
      </p>

      <div className="attente-actions">
        <button
          type="button"
          className="bouton plein large"
          data-occupe={checking || undefined}
          onClick={() => {
            setChecking(true)
            setTimeout(submit, 1100)
          }}
        >
          {checking ? "Vérification auprès de l'opérateur" : "J'ai validé sur mon téléphone"}
        </button>
        <button type="button" className="bouton fantome" onClick={cancel} disabled={checking}>
          J'ai refusé la demande
        </button>
      </div>
    </div>
  )
}

// ─── Reçu ────────────────────────────────────────────────────────────────

function Success({ payment: sentPayment, student: initialStudent, close }: { payment: Payment; student: Student; close: () => void }) {
  // Le dossier et le paiement tels qu'ils sont après l'imputation, répartition comprise.
  const store = useStore()
  const student = store.student(initialStudent.id) ?? initialStudent
  const payment = store.payments.find((p) => p.reference === sentPayment.reference) ?? sentPayment
  const frozen = queryParam('etape') === 'succes' && queryParam('t') !== null ? Number(queryParam('t')) : null
  const t = useClock(1.8, true, frozen)
  const exit = track(t, 0.15, 0.9, EASE_OUT)
  const settle = track(t, 1.0, 0.45)
  const s = balance(student)
  return (
    <div className="succes">
      <span className="medaillon">
        <Icon name="circle_check" size={22} />
      </span>
      <h2>Paiement reçu</h2>
      <p className="chapo">
        {operator(payment)} a confirmé. Il reste <b className="chiffres">{formatFcfa(s.remaining)}</b> à régler pour {student.firstName}.
      </p>
      <div className="fente">
        <span className="fente-bord" />
        <div className="fente-papier">
          <Receipt payment={payment} studentName={fullName(student)} schoolClass={student.schoolClass} settle={settle} exit={exit} />
        </div>
      </div>
      <div className="succes-actions">
        <button type="button" className="bouton contour" onClick={() => window.print()}>
          <Icon name="print" /> Imprimer le reçu
        </button>
        <button type="button" className="bouton plein" onClick={close}>
          Terminer
        </button>
      </div>
    </div>
  )
}

function operator(payment: Payment) {
  return payment.operator === 'Espèces' ? 'Le guichet' : payment.operator
}

// ─── Délai dépassé et annulation ─────────────────────────────────────────

function Timeout({ close }: { close: () => void }) {
  const [checking, setChecking] = useState<'idle' | 'running' | 'nothing_found'>('idle')
  return (
    <div className="issue">
      <span className="medaillon flamme">
        <Icon name="clock" size={22} />
      </span>
      <span className="pastille neutre">
        <Icon name="clock" size={14} /> Expiré
      </span>
      <h2>Délai dépassé</h2>
      <p className="chapo">
        Nous n'avons pas reçu de confirmation. Si vous avez validé, le paiement apparaîtra de lui-même dans
        l'historique : ne payez pas une deuxième fois.
      </p>
      {checking === 'nothing_found' && (
        <p className="encart" role="status">
          <Icon name="alert" size={16} /> Rien chez l'opérateur pour l'instant. Réessayez dans quelques minutes.
        </p>
      )}
      <button
        type="button"
        className="bouton plein large"
        data-occupe={checking === 'running' || undefined}
        onClick={() => {
          setChecking('running')
          setTimeout(() => setChecking('nothing_found'), 1200)
        }}
      >
        {checking === 'running' ? "Interrogation de l'opérateur" : 'Vérifier maintenant'}
      </button>
      <button
        type="button"
        className="bouton fantome"
        onClick={() => {
          close()
          navigate('/parent/historique')
        }}
      >
        Voir l'historique
      </button>
    </div>
  )
}

function Cancelled({ retry, close }: { retry: () => void; close: () => void }) {
  return (
    <div className="issue">
      <span className="medaillon flamme">
        <Icon name="cross" size={22} />
      </span>
      <span className="pastille neutre">
        <Icon name="circle_cross" size={14} /> Annulé
      </span>
      <h2>Transaction annulée</h2>
      <p className="chapo">Vous avez refusé la demande sur votre téléphone. Aucun montant n'a été prélevé.</p>
      <button type="button" className="bouton plein large" onClick={retry}>
        Réessayer
      </button>
      <button type="button" className="bouton fantome" onClick={close}>
        Fermer
      </button>
    </div>
  )
}
