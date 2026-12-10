// L'espace parent : accueil, frais, historique, profil.
import { useMemo, useState } from 'react'
import { Flower } from '../../../components/ui/Flower'
import { Icon } from '../../../components/ui/Icon'
import { Receipt } from '../../../components/ui/Receipt'
import { Avatar, CloseButton, PageHeader, LoadingError, Modal, StatusBadge } from '../../../components/ui/primitives'
import { FEE_LABELS, PEOPLE, type Student, type Payment } from '../../../mocks/school'
import {
  shortDate,
  dateTime,
  formatFcfa,
  daysUntil,
  fullName,
  balance,
  type FeeLine,
} from '../../../lib/finance'
import { navigate, useStore } from '../../../lib/store'
import { STATUS_LABELS } from '../../../lib/labels'
import { queryParam } from '../../../lib/timing'
import Counter from '../../../components/motion/Counter'
import Reveal from '../../../components/motion/Reveal'
import PaymentModal, { type Step } from '../../payments/components/PaymentModal'

const GUARDIAN = PEOPLE.guardian

function useChildren() {
  const { students } = useStore()
  return students.filter((e) => e.guardian === GUARDIAN.name)
}

// ─── Le ruban des frais ──────────────────────────────────────────────────
// Chaque ligne de frais est un segment, à la largeur de son montant. Ce qui
// est réglé est plein, ce qui est en retard est hachuré de rouge, ce qui
// reste à venir est en creux. On lit l'année d'un coup d'oeil.

export function FeeRibbon({ feeLines, large }: { feeLines: FeeLine[]; large?: boolean }) {
  const total = feeLines.reduce((s, l) => s + l.due, 0)
  return (
    <div className={`ruban${large ? ' grand' : ''}`} role="img" aria-label={feeLines.map((l) => `${l.label} : ${STATUS_LABELS[l.state]}`).join(', ')}>
      {feeLines.map((line, index) => (
        <span key={line.key} className={`ruban-segment etat-${line.state === 'overdue' ? 'retard' : 'normal'}`} style={{ flexGrow: line.due / total }}>
          <i style={{ width: `${(line.paid / line.due) * 100}%`, transitionDelay: `${300 + index * 90}ms` }} />
          <span className="ruban-bulle">
            <b>{line.label}</b>
            {formatFcfa(line.paid)} sur {formatFcfa(line.due)}
          </span>
        </span>
      ))}
    </div>
  )
}

// ─── Accueil ─────────────────────────────────────────────────────────────

export function HomePage() {
  const ownStudents = useChildren()
  const { demoError } = useStore()
  const initialToPay = queryParam('modale') === 'momo' ? ownStudents.find((e) => e.id === (queryParam('eleve') ?? 'senami')) ?? null : null
  const [toPay, setToPay] = useState<Student | null>(initialToPay)
  const initialStep = (queryParam('etape') as Step) ?? 'saisie'

  const upcoming = useMemo(() => {
    const list = ownStudents
      .map((e) => ({ student: e, line: balance(e).upcoming }))
      .filter((x) => x.line)
      .sort((a, b) => a.line!.dueDate.localeCompare(b.line!.dueDate))
    return list[0]
  }, [ownStudents])

  const familyRemaining = ownStudents.reduce((s, e) => s + balance(e).remaining, 0)
  const familyOverdue = ownStudents.reduce((s, e) => s + balance(e).overdueAmount, 0)

  return (
    <div className="page">
      <PageHeader
        title="Mes enfants"
        context={`Compte de ${GUARDIAN.name}`}
        text="La scolarité et le règlement des frais de vos enfants inscrits aux Flamboyants."
      />

      {demoError ? (
        <LoadingError />
      ) : (
        <>
          <Reveal className="famille">
            <div>
              <span>Reste à régler pour la famille</span>
              <Counter className="serif chiffres famille-total" value={familyRemaining} format={formatFcfa} />
            </div>
            <div className="famille-retard">
              <span>Dont en retard</span>
              <b className="chiffres">{formatFcfa(familyOverdue)}</b>
            </div>
          </Reveal>

          <div className="enfants">
            {ownStudents.map((student, index) => {
              const s = balance(student)
              return (
                <Reveal key={student.id} delay={index * 120} className="enfant carte">
                  <div className="enfant-ident">
                    <Avatar name={fullName(student)} size={52} />
                    <div>
                      <h2>{fullName(student)}</h2>
                      <p>
                        {student.schoolClass} · <span className="chiffres">{student.matricule}</span>
                      </p>
                    </div>
                    <StatusBadge status={s.status} />
                  </div>
                  <div className="enfant-ruban">
                    <FeeRibbon feeLines={s.feeLines} />
                    <p>
                      <b className="chiffres">{formatFcfa(s.paid)}</b> réglés sur {formatFcfa(s.due)}
                      {s.overdueAmount > 0 && (
                        <span className="enfant-retard">
                          {' '}
                          · <b className="chiffres">{formatFcfa(s.overdueAmount)}</b> en retard depuis {s.daysOverdue} jours
                        </span>
                      )}
                    </p>
                  </div>
                  <div className="enfant-solde">
                    <span>Solde restant</span>
                    <Counter className="serif chiffres" value={s.remaining} format={formatFcfa} />
                  </div>
                  <div className="enfant-actions">
                    <button type="button" className="bouton plein" disabled={s.remaining <= 0} onClick={() => setToPay(student)}>
                      <Icon name="phone" /> Payer
                    </button>
                    <a className="bouton contour icone" href="#/parent/frais" aria-label={`Détail des frais de ${student.firstName}`}>
                      <Icon name="arrow" className="avance" />
                    </a>
                  </div>
                </Reveal>
              )
            })}
          </div>

          {upcoming && (
            <Reveal delay={260} className="echeance">
              <div className="echeance-fleur" aria-hidden="true">
                <Flower size={150} />
              </div>
              <div className="echeance-jours">
                <b className="serif chiffres">J-{daysUntil(upcoming.line!.dueDate)}</b>
              </div>
              <div className="echeance-texte">
                <h3>Prochaine échéance le {shortDate(upcoming.line!.dueDate)}</h3>
                <p>
                  {upcoming.line!.label} de {fullName(upcoming.student)} :{' '}
                  <b className="chiffres">{formatFcfa(upcoming.line!.remaining)}</b> à régler dans {daysUntil(upcoming.line!.dueDate)} jours.
                </p>
              </div>
              <button type="button" className="bouton contour" onClick={() => setToPay(upcoming.student)}>
                Régler maintenant
              </button>
            </Reveal>
          )}
        </>
      )}

      <PaymentModal student={toPay} close={() => setToPay(null)} initialStep={initialToPay ? initialStep : 'saisie'} />
    </div>
  )
}

// ─── Frais ───────────────────────────────────────────────────────────────

export function FeesPage() {
  const ownStudents = useChildren()
  const { demoError } = useStore()
  const [toPay, setToPay] = useState<Student | null>(null)
  return (
    <div className="page">
      <PageHeader title="Frais de scolarité" context="Année 2024-2025" text="Chaque ligne de frais, son échéance et ce qui a déjà été réglé." />
      {demoError ? (
        <LoadingError />
      ) : (
        <div className="frais-liste">
          {ownStudents.map((student, index) => {
            const s = balance(student)
            return (
              <Reveal key={student.id} delay={index * 120} className="carte frais-carte">
                <header>
                  <Avatar name={fullName(student)} size={44} />
                  <div>
                    <h2>{fullName(student)}</h2>
                    <p>{student.schoolClass}</p>
                  </div>
                  <button type="button" className="bouton plein petit" disabled={s.remaining <= 0} onClick={() => setToPay(student)}>
                    <Icon name="phone" size={16} /> Payer
                  </button>
                </header>
                <FeeRibbon feeLines={s.feeLines} large />
                <ul className="frais-lignes">
                  {s.feeLines.map((line) => (
                    <li key={line.key}>
                      <div>
                        <b>{line.label}</b>
                        <small>Échéance le {shortDate(line.dueDate)}</small>
                      </div>
                      <span className="chiffres">
                        {formatFcfa(line.paid)} <small>sur {formatFcfa(line.due)}</small>
                      </span>
                      <StatusBadge status={line.state} />
                    </li>
                  ))}
                </ul>
                <footer>
                  <span>Solde restant</span>
                  <b className="serif chiffres">{formatFcfa(s.remaining)}</b>
                </footer>
              </Reveal>
            )
          })}
        </div>
      )}
      <PaymentModal student={toPay} close={() => setToPay(null)} />
    </div>
  )
}

// ─── Historique ──────────────────────────────────────────────────────────

export function HistoryPage() {
  const { payments, student, demoError } = useStore()
  const ownStudents = useChildren().map((e) => e.id)
  const myPayments = payments.filter((p) => ownStudents.includes(p.studentId)).sort((a, b) => b.date.localeCompare(a.date))
  const initialSettings = queryParam('modale')
  const [receipt, setReceipt] = useState<Payment | null>(initialSettings === 'recu' ? myPayments[0] : null)
  const [report, setReporting] = useState(initialSettings === 'signalement')

  return (
    <div className="page">
      <PageHeader
        title="Historique des paiements"
        context="Année 2024-2025"
        text="Vos transactions, Mobile Money et guichet, et le reçu de chacune."
        actions={
          <button type="button" className="bouton contour" onClick={() => setReporting(true)}>
            <Icon name="alert" /> Signaler un problème de paiement
          </button>
        }
      />
      {demoError ? (
        <LoadingError />
      ) : (
        <Reveal className="tableau-cadre">
          <table className="tableau">
            <thead>
              <tr>
                <th>Date</th>
                <th>Élève</th>
                <th>Libellé</th>
                <th>Mode</th>
                <th>Montant</th>
                <th>Référence</th>
                <th className="droite">Reçu</th>
              </tr>
            </thead>
            <tbody>
              {myPayments.map((p) => (
                <tr key={p.reference} data-clic onClick={() => setReceipt(p)}>
                  <td className="chiffres">{dateTime(p.date)}</td>
                  <td>{fullName(student(p.studentId)!)}</td>
                  <td>{FEE_LABELS[p.line]}</td>
                  <td>{p.operator}</td>
                  <td className="fort chiffres">{formatFcfa(p.amount)}</td>
                  <td className="chiffres">{p.reference}</td>
                  <td className="droite">
                    <button
                      type="button"
                      className="bouton contour icone petit"
                      aria-label={`Voir le reçu ${p.reference}`}
                      onClick={(e) => {
                        e.stopPropagation()
                        setReceipt(p)
                      }}
                    >
                      <Icon name="download" size={16} />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </Reveal>
      )}

      <Modal open={!!receipt} close={() => setReceipt(null)} ariaLabel="Reçu de paiement">
        <CloseButton close={() => setReceipt(null)} />
        {receipt && (
          <>
            <h2>Reçu de paiement</h2>
            <p className="chapo">À présenter au secrétariat en cas de besoin.</p>
            <div className="modale-corps">
              <Receipt payment={receipt} studentName={fullName(student(receipt.studentId)!)} schoolClass={student(receipt.studentId)!.schoolClass} />
              <button type="button" className="bouton plein large" onClick={() => window.print()}>
                <Icon name="print" /> Imprimer le reçu
              </button>
            </div>
          </>
        )}
      </Modal>

      <IssueReport open={report} close={() => setReporting(false)} payments={myPayments} />
    </div>
  )
}

function IssueReport({ open, close, payments }: { open: boolean; close: () => void; payments: Payment[] }) {
  const { student } = useStore()
  const [choice, setChoice] = useState('')
  const [text, setText] = useState('')
  const [state, setState] = useState<'editing' | 'sending' | 'sent'>('editing')
  const valid = choice && text.trim().length >= 10

  function finish() {
    close()
    setTimeout(() => {
      setChoice('')
      setText('')
      setState('editing')
    }, 300)
  }

  return (
    <Modal open={open} close={finish} ariaLabel="Signaler un problème de paiement">
      <CloseButton close={finish} />
      {state === 'sent' ? (
        <div className="issue">
          <span className="medaillon">
            <Icon name="circle_check" size={22} />
          </span>
          <h2>Signalement transmis</h2>
          <p className="chapo">
            La comptabilité vérifie la transaction {choice} auprès de l'opérateur et vous répond par SMS sous 48 heures.
          </p>
          <button type="button" className="bouton plein large" onClick={finish}>
            Fermer
          </button>
        </div>
      ) : (
        <form
          onSubmit={(e) => {
            e.preventDefault()
            if (!valid) return
            setState('sending')
            setTimeout(() => setState('sent'), 900)
          }}
        >
          <span className="medaillon">
            <Icon name="alert" size={22} />
          </span>
          <h2>Signaler un problème de paiement</h2>
          <p className="chapo">La comptabilité vous répondra après vérification de la transaction chez l'opérateur.</p>
          <div className="modale-corps">
            <label className="champ">
              <span>Paiement concerné</span>
              <select className="saisie" value={choice} onChange={(e) => setChoice(e.target.value)}>
                <option value="">Sélectionner un paiement</option>
                {payments.map((p) => (
                  <option key={p.reference} value={p.reference}>
                    {shortDate(p.date)} · {student(p.studentId)!.firstName} · {formatFcfa(p.amount)}
                  </option>
                ))}
                <option value="absent">Un paiement absent de cette liste</option>
              </select>
            </label>
            <label className="champ">
              <span>Problème rencontré</span>
              <textarea
                className="saisie"
                placeholder="Ex. Paiement validé sur mon téléphone mais absent du relevé."
                value={text}
                onChange={(e) => setText(e.target.value)}
              />
              <small>{text.trim().length < 10 ? 'Dix caractères au moins, pour que la comptabilité retrouve la transaction.' : 'Prêt à envoyer.'}</small>
            </label>
            <button type="submit" className="bouton plein large" disabled={!valid} data-occupe={state === 'sending' || undefined}>
              {state === 'sending' ? 'Envoi en cours' : 'Envoyer le signalement'}
            </button>
          </div>
        </form>
      )}
    </Modal>
  )
}

// ─── Profil ──────────────────────────────────────────────────────────────

export function ProfilePage() {
  const { announce } = useStore()
  const initialProfile = { name: GUARDIAN.name, phone: '+229 96 10 45 22', email: GUARDIAN.email, smsAlerts: true, emailAlerts: true }
  const [form, setForm] = useState(initialProfile)
  const [saved, setSaved] = useState(initialProfile)
  const [busy, setBusy] = useState(false)
  const dirty = JSON.stringify(form) !== JSON.stringify(saved)
  const validEmail = /^\S+@\S+\.\S+$/.test(form.email)

  return (
    <div className="page">
      <PageHeader title="Mon profil" context="Paramètres du compte" text="Vos coordonnées servent aux confirmations de paiement et aux rappels d'échéance." />
      <Reveal className="carte profil">
        <div className="profil-ident">
          <Avatar name={form.name} size={72} />
          <div>
            <b>{form.name}</b>
            <small>Parent de Sènami et Kossi</small>
          </div>
        </div>
        <form
          className="profil-form"
          onSubmit={(e) => {
            e.preventDefault()
            if (!dirty || !validEmail) return
            setBusy(true)
            setTimeout(() => {
              setBusy(false)
              setSaved(form)
              announce('Profil enregistré.')
            }, 700)
          }}
        >
          <div className="deux-colonnes">
            <label className="champ">
              <span>Nom complet</span>
              <input className="saisie" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </label>
            <label className="champ">
              <span>Téléphone Mobile Money</span>
              <input className="saisie chiffres" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
            </label>
            <label className="champ">
              <span>Adresse e-mail</span>
              <input className="saisie" value={form.email} aria-invalid={!validEmail || undefined} onChange={(e) => setForm({ ...form, email: e.target.value })} />
              {!validEmail && <small className="faute">Cette adresse est incomplète.</small>}
            </label>
            <label className="champ">
              <span>Lien avec les élèves</span>
              <input className="saisie" value="Parent / tuteur" readOnly />
            </label>
          </div>

          <div className="preferences">
            <p>Préférences de notification</p>
            {[
              { key: 'smsAlerts' as const, title: 'Notifications par SMS', text: 'Échéances et confirmations sur votre téléphone.' },
              { key: 'emailAlerts' as const, title: 'Notifications par e-mail', text: 'Reçus et relevés à votre adresse e-mail.' },
            ].map((preference) => (
              <div key={preference.key} className="preference">
                <div>
                  <b>{preference.title}</b>
                  <small>{preference.text}</small>
                </div>
                <button
                  type="button"
                  role="switch"
                  className="interrupteur"
                  aria-checked={form[preference.key]}
                  aria-label={preference.title}
                  onClick={() => setForm({ ...form, [preference.key]: !form[preference.key] })}
                />
              </div>
            ))}
            <div className="preference figee">
              <div>
                <b>Alertes de paiement</b>
                <small>Ces alertes de sécurité ne peuvent pas être désactivées.</small>
              </div>
              <button type="button" role="switch" className="interrupteur" aria-checked disabled aria-label="Alertes de paiement" />
            </div>
          </div>

          <div className="profil-pied">
            <button type="submit" className="bouton plein" disabled={!dirty || !validEmail} data-occupe={busy || undefined}>
              {dirty ? 'Enregistrer les modifications' : 'Aucune modification'}
            </button>
            <button type="button" className="bouton alerte" onClick={() => navigate('/')}>
              <Icon name="exit" /> Se déconnecter
            </button>
          </div>
        </form>
      </Reveal>
    </div>
  )
}
