// La gestion : tableau de bord, paiements, impayés, remboursements,
// paramètres. La comptabilité et la direction partagent ces écrans ; seuls
// changent les gestes permis (la comptabilité demande, la direction décide).
import { useEffect, useMemo, useRef, useState } from 'react'
import { Flower } from '../../../components/ui/Flower'
import { Icon } from '../../../components/ui/Icon'
import { Avatar, CloseButton, PageHeader, LoadingError, Modal, StatusBadge } from '../../../components/ui/primitives'
import {
  CLASS_LABELS,
  DUE_DATES,
  SCHOOL,
  FEE_GRID,
  FEE_LABELS,
  OPTIONAL_FEE_KEYS,
  OPTIONAL_FEES,
  PEOPLE,
  REVENUE,
  USERS,
  type Refund,
  type RefundStatus,
} from '../../../mocks/school'
import {
  shortDate,
  dateTime,
  toCsv,
  formatFcfa,
  indicators,
  formatNumber,
  fullName,
  LINE_ORDER,
  formatPercent,
  balance,
  download,
} from '../../../lib/finance'
import { useStore } from '../../../lib/store'
import { STATUS_LABELS } from '../../../lib/labels'
import { queryParam } from '../../../lib/timing'
import Counter from '../../../components/motion/Counter'
import ParallaxLayer from '../../../components/motion/ParallaxLayer'
import SplitTitle from '../../../components/motion/SplitTitle'
import Reveal from '../../../components/motion/Reveal'
import './backoffice.css'

type Role = 'accountant' | 'admin'

function millions(n: number) {
  return `${(n / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M`
}

function useExport() {
  const { payments, student, announce } = useStore()
  return () => {
    const content = toCsv(payments, (id) => fullName(student(id)!))
    download(`paiements-flamboyants-${SCHOOL.today}.csv`, content)
    announce(`${payments.length} paiements exportés en CSV.`)
  }
}

// ─── Tableau de bord ─────────────────────────────────────────────────────

export function DashboardPage({ role }: { role: Role }) {
  const { students, refunds, demoError } = useStore()
  const exportCsv = useExport()
  const k = indicators(students, refunds, REVENUE)
  const requests = refunds.filter((r) => r.status === 'requested').length
  const approved = refunds.filter((r) => r.status === 'approved').length

  return (
    <div className="page">
      <PageHeader
        title="Tableau de bord"
        context={`Situation au ${shortDate(SCHOOL.today)}`}
        text={`Le suivi financier de l'année scolaire ${SCHOOL.year}.`}
        actions={
          <button type="button" className="bouton contour" onClick={exportCsv}>
            <Icon name="download" /> Exporter en CSV
          </button>
        }
      />
      {demoError ? (
        <LoadingError />
      ) : (
        <>
          <div className="bento">
            <Reveal className="carte tuile tuile-recouvrement">
              <ParallaxLayer speed={-0.06} className="tuile-fleur">
                <Flower size={300} />
              </ParallaxLayer>
              <span className="tuile-titre">Taux de recouvrement</span>
              <RateRing value={k.rate} />
              <p>
                <b className="chiffres">{formatFcfa(k.collected)}</b> encaissés sur {formatFcfa(k.expected)} attendus pour les{' '}
                {students.filter((e) => !e.pending).length} dossiers actifs.
              </p>
            </Reveal>
            <Reveal delay={80} className="carte tuile">
              <span className="tuile-titre">Recettes du mois</span>
              <Counter className="tuile-chiffre serif chiffres" value={k.monthRevenue} format={formatNumber} />
              <small className="tuile-unite">FCFA en avril</small>
              <span className={`variation ${k.trend >= 0 ? 'hausse' : 'baisse'}`}>
                {k.trend >= 0 ? '+' : ''}
                {formatPercent(k.trend)} sur mars
              </span>
            </Reveal>
            <Reveal delay={160} className="carte tuile tuile-impayes">
              <span className="tuile-titre">Impayés</span>
              <Counter className="tuile-chiffre serif chiffres" value={k.unpaid} format={formatNumber} />
              <small className="tuile-unite">FCFA échus et non réglés</small>
              <a className="tuile-lien" href={`#/${role}/impayes`}>
                {k.overdueFiles} dossiers à relancer <Icon name="arrow" size={16} className="avance" />
              </a>
            </Reveal>
            <Reveal delay={240} className="carte tuile tuile-large">
              <div>
                <span className="tuile-titre">Remboursements en cours</span>
                <Counter className="tuile-chiffre serif chiffres" value={k.refundAmount} format={formatNumber} />
                <small className="tuile-unite">FCFA sur {k.openRequestCount} demandes</small>
              </div>
              <ol className="circuit-mini">
                <li>
                  <b className="serif">{requests}</b>
                  <span>en attente de décision</span>
                </li>
                <li>
                  <b className="serif">{approved}</b>
                  <span>approuvée, à verser</span>
                </li>
              </ol>
              <a className="bouton contour petit" href={`#/${role}/remboursements`}>
                {role === 'admin' ? 'Décider' : 'Suivre'} <Icon name="arrow" size={16} className="avance" />
              </a>
            </Reveal>
          </div>

          <Reveal className="carte graphique-carte">
            <RevenueChart />
          </Reveal>

          <section className="section-impayes">
            <header className="section-tete">
              <div>
                <h2>
                  <SplitTitle text="Impayés à suivre" />
                </h2>
                <p>Échéances dépassées qui demandent une relance.</p>
              </div>
              <a className="bouton fantome" href={`#/${role}/impayes`}>
                Voir tous les impayés <Icon name="arrow" size={16} className="avance" />
              </a>
            </header>
            <OverdueTable limit={4} />
          </section>
        </>
      )}
    </div>
  )
}

function RateRing({ value }: { value: number }) {
  const r = 70
  const c = 2 * Math.PI * r
  return (
    <div className="anneau-taux">
      <svg viewBox="0 0 160 160" aria-hidden="true">
        <circle cx="80" cy="80" r={r} className="anneau-taux-fond" />
        <circle cx="80" cy="80" r={r} className="anneau-taux-plein" strokeDasharray={c} style={{ ['--plein' as string]: c * (1 - value / 100), ['--vide' as string]: c }} />
      </svg>
      <Counter className="serif chiffres anneau-taux-valeur" value={value} format={(n) => formatPercent(n)} />
    </div>
  )
}

const PERIODS = { '12': '12 derniers mois', '6': '6 derniers mois', '3': '3 derniers mois' } as const

function RevenueChart() {
  const [period, setPeriod] = useState<keyof typeof PERIODS>('12')
  const [hovered, setHovered] = useState<number | null>(null)
  // Les barres ne poussent que lorsque le graphique est entier à l'écran.
  const bars = useRef<HTMLDivElement>(null)
  const [grown, setGrown] = useState(false)
  useEffect(() => {
    const frame = bars.current
    if (!frame || grown) return
    const observer = new IntersectionObserver(([e]) => e.isIntersecting && setGrown(true), { threshold: 0.95 })
    observer.observe(frame)
    return () => observer.disconnect()
  }, [grown])
  const month = REVENUE.slice(-Number(period))
  const maxAmount = 24_000_000
  const average = month.reduce((s, m) => s + m.amount, 0) / month.length
  const ticks = [0, 6, 12, 18, 24]

  return (
    <>
      <header className="graphique-tete">
        <div>
          <h2>
            <SplitTitle text="Recettes encaissées" />
          </h2>
          <p>Montants mensuels en millions de FCFA, Mobile Money et guichet confondus.</p>
        </div>
        <select className="saisie" value={period} onChange={(e) => setPeriod(e.target.value as keyof typeof PERIODS)} aria-label="Période">
          {Object.entries(PERIODS).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
      </header>
      <div className="graphique" role="img" aria-label={`Recettes : ${month.map((m) => `${m.month} ${millions(m.amount)}`).join(', ')}`}>
        <div className="graphique-axe">
          {ticks
            .slice()
            .reverse()
            .map((g) => (
              <span key={g}>{g} M</span>
            ))}
        </div>
        <div className="graphique-zone" onMouseLeave={() => setHovered(null)}>
          {ticks.map((g) => (
            <i key={g} className="graphique-ligne" style={{ bottom: `${(g / 24) * 100}%` }} />
          ))}
          <i className="graphique-moyenne" style={{ bottom: `${(average / maxAmount) * 100}%` }}>
            <span>Moyenne {millions(average)}</span>
          </i>
          <div className={`graphique-barres${grown ? ' vu' : ''}`} key={period} ref={bars}>
            {month.map((m, index) => {
              const latest = index === month.length - 1
              return (
                <div
                  key={m.month}
                  className={`barre-mois${hovered === index ? ' survol' : ''}${hovered !== null && hovered !== index ? ' eteinte' : ''}${latest ? ' dernier' : ''}`}
                  onMouseEnter={() => setHovered(index)}
                >
                  <div className="barre-piste">
                    <span className="barre-valeur" style={{ height: `${(m.amount / maxAmount) * 100}%`, animationDelay: `${index * 45}ms` }}>
                      {(hovered === index || (hovered === null && latest)) && (
                        <span className="barre-bulle">
                          <b>{millions(m.amount)}</b>
                          {m.month}
                        </span>
                      )}
                    </span>
                  </div>
                  <span className="barre-mois-nom">{m.month}</span>
                </div>
              )
            })}
          </div>
        </div>
      </div>
    </>
  )
}

// ─── Impayés ─────────────────────────────────────────────────────────────

function OverdueTable({ limit }: { limit?: number }) {
  const { students, reminders, dispatch, announce } = useStore()
  const list = students
    .map((e) => ({ student: e, s: balance(e) }))
    .filter((x) => x.s.overdueAmount > 0 && !x.student.pending)
    .sort((a, b) => b.s.daysOverdue - a.s.daysOverdue || b.s.overdueAmount - a.s.overdueAmount)
    .slice(0, limit)
  const largest = Math.max(...list.map((x) => x.s.overdueAmount), 1)

  function remind(id: string, firstName: string) {
    const hour = new Date().toTimeString().slice(0, 5)
    dispatch({ type: 'relancer', studentId: id, when: hour })
    announce(`Rappel envoyé par SMS au parent de ${firstName}.`)
  }

  return (
    <Reveal className="tableau-cadre">
      <table className="tableau">
        <thead>
          <tr>
            <th>Élève</th>
            <th>Parent</th>
            <th>Contact</th>
            <th>Solde dû</th>
            <th>Retard</th>
            <th className="droite">Action</th>
          </tr>
        </thead>
        <tbody>
          {list.map(({ student, s }) => (
            <tr key={student.id}>
              <td>
                <span className="fort">{fullName(student)}</span>
                <span className="doux">{student.schoolClass}</span>
              </td>
              <td>{student.guardian}</td>
              <td className="chiffres">{student.phone}</td>
              <td>
                <span className="fort chiffres">{formatFcfa(s.overdueAmount)}</span>
                <span className="jauge-retard" aria-hidden="true">
                  <i style={{ width: `${(s.overdueAmount / largest) * 100}%` }} />
                </span>
              </td>
              <td>
                <StatusBadge status="overdue" text={`${s.daysOverdue} jours`} />
              </td>
              <td className="droite">
                {reminders[student.id] ? (
                  <span className="relance-faite">
                    <Icon name="check" size={16} /> Relancé à {reminders[student.id]}
                  </span>
                ) : (
                  <button type="button" className="bouton fantome petit" onClick={() => remind(student.id, student.firstName)}>
                    <Icon name="send" size={16} /> Relancer
                  </button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Reveal>
  )
}

export function OverduePage() {
  const { students, reminders, dispatch, announce, demoError } = useStore()
  const overdue = students.filter((e) => !e.pending && balance(e).overdueAmount > 0)
  const secondsLeft = overdue.filter((e) => !reminders[e.id])
  return (
    <div className="page">
      <PageHeader
        title="Impayés"
        context={`${overdue.length} dossiers à suivre`}
        text="Relancez les familles et suivez l'ancienneté des échéances dépassées."
        actions={
          <button
            type="button"
            className="bouton plein"
            disabled={secondsLeft.length === 0}
            onClick={() => {
              const hour = new Date().toTimeString().slice(0, 5)
              for (const e of secondsLeft) dispatch({ type: 'relancer', studentId: e.id, when: hour })
              announce(`${secondsLeft.length} rappels envoyés par SMS.`)
            }}
          >
            <Icon name="send" /> {secondsLeft.length ? `Relancer les ${secondsLeft.length} familles` : 'Toutes relancées'}
          </button>
        }
      />
      {demoError ? <LoadingError /> : <OverdueTable />}
    </div>
  )
}

// ─── Paiements ───────────────────────────────────────────────────────────

export function PaymentsPage() {
  const { payments, student, demoError, fresh } = useStore()
  const exportCsv = useExport()
  const [search, setSearch] = useState('')
  const [mode, setMode] = useState('tous')
  const list = useMemo(() => {
    const q = search.trim().toLowerCase()
    return payments
      .filter((p) => mode === 'tous' || p.operator === mode)
      .filter((p) => !q || p.reference.toLowerCase().includes(q) || fullName(student(p.studentId)!).toLowerCase().includes(q))
      .sort((a, b) => b.date.localeCompare(a.date))
  }, [payments, search, mode, student])
  const total = list.reduce((s, p) => s + p.amount, 0)

  return (
    <div className="page">
      <PageHeader
        title="Paiements"
        context="Mobile Money et guichet"
        text="Les confirmations des opérateurs et les encaissements en espèces, au même endroit."
        actions={
          <button type="button" className="bouton contour" onClick={exportCsv}>
            <Icon name="download" /> Exporter en CSV
          </button>
        }
      />
      {demoError ? (
        <LoadingError />
      ) : (
        <>
          <div className="filtres">
            <label className="recherche">
              <Icon name="search" />
              <input className="saisie" placeholder="Référence ou nom de l'élève" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Rechercher un paiement" />
            </label>
            <select className="saisie" value={mode} onChange={(e) => setMode(e.target.value)} aria-label="Mode de paiement">
              <option value="tous">Tous les modes</option>
              <option>MTN MoMo</option>
              <option>Moov Money</option>
              <option>Espèces</option>
            </select>
          </div>
          <Reveal className="tableau-cadre">
            <table className="tableau">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Référence</th>
                  <th>Élève</th>
                  <th>Opérateur</th>
                  <th>Montant</th>
                  <th>Statut</th>
                </tr>
              </thead>
              <tbody>
                {list.map((p) => (
                  <tr key={p.reference} data-neuf={fresh.includes(p.reference) || undefined}>
                    <td className="chiffres">{dateTime(p.date)}</td>
                    <td className="fort chiffres">{p.reference}</td>
                    <td>{fullName(student(p.studentId)!)}</td>
                    <td>
                      <span className="operateur">
                        <span className={`op-logo ${p.operator === 'MTN MoMo' ? 'mtn' : p.operator === 'Moov Money' ? 'moov' : 'esp'}`}>
                          {p.operator === 'MTN MoMo' ? 'MTN' : p.operator === 'Moov Money' ? 'MOOV' : 'ESP'}
                        </span>
                        {p.operator}
                      </span>
                    </td>
                    <td className="fort chiffres">{formatFcfa(p.amount)}</td>
                    <td>
                      <StatusBadge status={p.status} />
                    </td>
                  </tr>
                ))}
                {list.length === 0 && (
                  <tr>
                    <td colSpan={6}>
                      <div className="vide">
                        <Icon name="search" size={22} />
                        <strong>Aucun paiement ne correspond</strong>
                        Essayez une référence complète, MOMO-250418-8194 par exemple.
                      </div>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </Reveal>
          <div className="pied-tableau">
            <span>
              {list.length} paiements · <b className="chiffres">{formatFcfa(total)}</b>
            </span>
          </div>
        </>
      )}
    </div>
  )
}

// ─── Remboursements ──────────────────────────────────────────────────────

export function RefundsPage({ role }: { role: Role }) {
  const { refunds, student, demoError, fresh } = useStore()
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('tous')
  const [newRequest, setNewRequest] = useState(queryParam('modale') === 'demande')
  const [open, setOpen] = useState<string | null>(queryParam('modale') === 'decision' ? refunds[0].reference : null)
  const list = refunds
    .filter((r) => status === 'tous' || r.status === status)
    .filter((r) => {
      const q = search.trim().toLowerCase()
      return !q || [r.reference, r.guardian, fullName(student(r.studentId)!)].some((v) => v.toLowerCase().includes(q))
    })
  const thisMonth = refunds.filter((r) => r.date.startsWith('2025-04')).length
  const current = refunds.find((r) => r.reference === open) ?? null

  return (
    <div className="page">
      <PageHeader
        title="Remboursements"
        context={`${thisMonth} demandes ce mois`}
        text={
          role === 'admin'
            ? 'Examinez et tranchez les demandes transmises par la comptabilité.'
            : "Créez les demandes et suivez-les jusqu'à la décision de la direction."
        }
        actions={
          role === 'accountant' && (
            <button type="button" className="bouton plein" onClick={() => setNewRequest(true)}>
              <Icon name="more" /> Nouvelle demande
            </button>
          )
        }
      />
      {demoError ? (
        <LoadingError />
      ) : (
        <>
          <div className="filtres">
            <label className="recherche">
              <Icon name="search" />
              <input className="saisie" placeholder="Référence, parent ou élève" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Rechercher une demande" />
            </label>
            <select className="saisie" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Statut">
              <option value="tous">Tous les statuts</option>
              {(['requested', 'approved', 'processed', 'rejected'] as RefundStatus[]).map((s) => (
                <option key={s} value={s}>
                  {STATUS_LABELS[s]}
                </option>
              ))}
            </select>
          </div>
          <Reveal className="tableau-cadre">
            <table className="tableau">
              <thead>
                <tr>
                  <th>Référence</th>
                  <th>Date</th>
                  <th>Parent</th>
                  <th>Élève</th>
                  <th>Montant</th>
                  <th>Statut</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((r) => (
                  <tr key={r.reference} data-clic data-neuf={fresh.includes(r.reference) || undefined} onClick={() => setOpen(r.reference)}>
                    <td className="fort">{r.reference}</td>
                    <td className="chiffres">{shortDate(r.date)}</td>
                    <td>{r.guardian}</td>
                    <td>{fullName(student(r.studentId)!)}</td>
                    <td className="fort chiffres">{formatFcfa(r.amount)}</td>
                    <td>
                      <StatusBadge status={r.status} />
                    </td>
                    <td className="droite">
                      <span className="fleche-ligne">
                        <Icon name="arrow" />
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Reveal>
        </>
      )}
      <NewRequest open={newRequest} close={() => setNewRequest(false)} />
      <Decision request={current} role={role} close={() => setOpen(null)} />
    </div>
  )
}

function NewRequest({ open, close }: { open: boolean; close: () => void }) {
  const { payments, student, dispatch, announce, refunds } = useStore()
  const [ref, setRef] = useState('')
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const chosen = payments.find((p) => p.reference === ref)
  // Les frais d'inscription ne se remboursent pas : le plafond les exclut.
  const maxAmount = chosen && chosen.line !== 'registration' ? chosen.amount : 0
  const value = Number(amount.replace(/\D/g, '')) || 0
  const amountError = amount && (value <= 0 || value > maxAmount) ? `Le plafond est de ${formatFcfa(maxAmount)}.` : null
  const valid = !!chosen && maxAmount > 0 && value > 0 && value <= maxAmount && reason.trim().length >= 10

  function finish() {
    close()
    setTimeout(() => {
      setRef('')
      setAmount('')
      setReason('')
      setBusy(false)
    }, 300)
  }

  return (
    <Modal open={open} close={finish} ariaLabel="Nouvelle demande de remboursement">
      <CloseButton close={finish} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (!valid || !chosen) return
          setBusy(true)
          setTimeout(() => {
            const number = Math.max(...refunds.map((r) => Number(r.reference.slice(4)))) + 1
            dispatch({
              type: 'demander',
              request: {
                reference: `RMB-${String(number).padStart(4, '0')}`,
                date: SCHOOL.today,
                guardian: student(chosen.studentId)!.guardian,
                studentId: chosen.studentId,
                payment: chosen.reference,
                amount: value,
                reason: reason.trim(),
                status: 'requested',
                requestedBy: PEOPLE.accountant.name,
              },
            })
            announce(`Demande transmise à ${PEOPLE.admin.name}.`)
            finish()
          }, 700)
        }}
      >
        <span className="medaillon">
          <Icon name="refund" size={22} />
        </span>
        <h2>Nouvelle demande</h2>
        <p className="chapo">
          Circuit à double validation : la demande part chez {PEOPLE.admin.name}, qui décide sous 48 heures.
        </p>
        <div className="modale-corps">
          <label className="champ">
            <span>Paiement concerné</span>
            <select className="saisie" value={ref} onChange={(e) => setRef(e.target.value)}>
              <option value="">Sélectionner un paiement</option>
              {payments.map((p) => (
                <option key={p.reference} value={p.reference}>
                  {p.reference} · {fullName(student(p.studentId)!)} · {formatFcfa(p.amount)}
                </option>
              ))}
            </select>
          </label>
          <label className="champ">
            <span>Montant demandé</span>
            <span className="groupe-saisie">
              <input
                className="saisie chiffres"
                inputMode="numeric"
                placeholder="Ex. 25 000"
                disabled={!chosen || maxAmount === 0}
                value={amount}
                aria-invalid={!!amountError || undefined}
                onChange={(e) => {
                  const n = e.target.value.replace(/\D/g, '')
                  setAmount(n ? formatNumber(Number(n)) : '')
                }}
              />
              <span>FCFA</span>
            </span>
            <small className={amountError ? 'faute' : ''}>
              {amountError ?? (chosen ? `Maximum remboursable : ${formatFcfa(maxAmount)}` : 'Choisissez d’abord le paiement.')}
            </small>
          </label>
          <label className="champ">
            <span>Motif obligatoire</span>
            <textarea className="saisie" placeholder="Ce qui justifie le remboursement, avec la pièce à l'appui." value={reason} onChange={(e) => setReason(e.target.value)} />
          </label>
          <p className={`encart${chosen?.line === 'registration' ? ' flamme' : ''}`}>
            <Icon name="alert" size={16} />
            {chosen?.line === 'registration'
              ? "Ce paiement règle des frais d'inscription : ils ne sont pas remboursables."
              : "Les frais d'inscription ne sont pas remboursables."}
          </p>
          <button type="submit" className="bouton plein large" disabled={!valid} data-occupe={busy || undefined}>
            {busy ? 'Transmission' : 'Transmettre pour validation'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

function Decision({ request, role, close }: { request: Refund | null; role: Role; close: () => void }) {
  const { student, dispatch, announce } = useStore()
  const [rejecting, setRejecting] = useState(false)
  const [note, setNote] = useState('')
  const [settle, setSettle] = useState<RefundStatus | null>(null)
  const [providerRef, setProviderRef] = useState('')
  const me = role === 'admin' ? PEOPLE.admin.name : PEOPLE.accountant.name
  // Qui a demandé ne valide pas : le contrat répond 403 dans ce cas.
  const ownRequest = request?.requestedBy === me
  const canDecide = role === 'admin' && request?.status === 'requested' && !ownRequest
  const canTransfer = (role === 'admin' || role === 'accountant') && request?.status === 'approved'

  function finish() {
    close()
    setTimeout(() => {
      setRejecting(false)
      setNote('')
      setSettle(null)
      setProviderRef('')
    }, 300)
  }

  function decide(status: RefundStatus) {
    if (!request) return
    setSettle(status)
    setTimeout(() => {
      dispatch({ type: 'decider', reference: request.reference, status, by: PEOPLE.admin.name, note: note.trim() || undefined })
      announce(`${request.reference} ${status === 'approved' ? 'approuvée' : 'refusée'}, la comptabilité est prévenue.`)
    }, 650)
  }

  function transfer() {
    if (!request) return
    dispatch({ type: 'traiter', reference: request.reference, by: me, providerRef: providerRef.trim() })
    announce(`${request.reference} versé au parent, référence ${providerRef.trim()}.`)
    setProviderRef('')
  }

  const steps = request
    ? [
        { title: 'Demandée', detail: `${request.requestedBy} · ${shortDate(request.date)}`, done: true },
        {
          title: request.status === 'rejected' ? 'Refusée par la direction' : 'Validée par la direction',
          detail: request.decision ? `${request.decision.by} · ${shortDate(request.decision.date)}` : 'En attente',
          done: !!request.decision,
          rejecting: request.status === 'rejected',
        },
        {
          title: 'Versée au parent',
          detail: request.transfer ? `${request.transfer.by} · ${shortDate(request.transfer.date)} · ${request.transfer.providerRef}` : 'À venir',
          done: request.status === 'processed',
        },
      ]
    : []

  return (
    <Modal open={!!request} close={finish} ariaLabel="Demande de remboursement" wide>
      <CloseButton close={finish} />
      {request && (
        <div className="decision">
          <div className="decision-tete">
            <StatusBadge status={request.status} />
            <h2>
              {request.reference} · <span className="chiffres">{formatFcfa(request.amount)}</span>
            </h2>
            <p className="chapo">
              {request.guardian}, pour {fullName(student(request.studentId)!)}. Paiement d'origine {request.payment}.
            </p>
          </div>
          <div className="decision-grille">
            <div>
              <h3>Motif</h3>
              <blockquote>{request.reason}</blockquote>
              {request.decision?.note && (
                <>
                  <h3>Note de la direction</h3>
                  <blockquote>{request.decision.note}</blockquote>
                </>
              )}
            </div>
            <ol className="circuit">
              {steps.map((e) => (
                <li key={e.title} className={`${e.done ? 'fait' : ''}${e.rejecting ? ' refus' : ''}`}>
                  <i />
                  <b>{e.title}</b>
                  <small>{e.detail}</small>
                </li>
              ))}
            </ol>
          </div>
          {settle && (
            <span className={`tampon ${settle === 'approved' ? 'ok' : 'non'}`} aria-hidden="true">
              {STATUS_LABELS[settle]}
            </span>
          )}
          {canDecide && !settle && (
            <div className="decision-actions">
              {rejecting ? (
                <>
                  <label className="champ">
                    <span>Raison du refus, transmise à la comptabilité</span>
                    <textarea className="saisie" value={note} onChange={(e) => setNote(e.target.value)} placeholder="Ex. Aucun double débit sur le relevé opérateur." />
                  </label>
                  <div className="decision-boutons">
                    <button type="button" className="bouton contour" onClick={() => setRejecting(false)}>
                      Revenir
                    </button>
                    <button type="button" className="bouton plein" disabled={note.trim().length < 6} onClick={() => decide('rejected')}>
                      Confirmer le refus
                    </button>
                  </div>
                </>
              ) : (
                <div className="decision-boutons">
                  <button type="button" className="bouton contour" onClick={() => setRejecting(true)}>
                    <Icon name="cross" /> Refuser
                  </button>
                  <button type="button" className="bouton plein" onClick={() => decide('approved')}>
                    <Icon name="check" /> Approuver le remboursement
                  </button>
                </div>
              )}
            </div>
          )}
          {role === 'admin' && request.status === 'requested' && ownRequest && (
            <p className="encart">
              <Icon name="alert" size={16} /> Vous avez créé cette demande : une autre personne habilitée doit la valider.
            </p>
          )}
          {canTransfer && (
            <div className="decision-actions">
              <label className="champ">
                <span>Référence du virement Mobile Money</span>
                <input className="saisie" value={providerRef} onChange={(e) => setProviderRef(e.target.value)} placeholder="Ex. TRF-MTN-250422-0001" />
                <small>Obligatoire : elle figure sur le relevé de l'opérateur.</small>
              </label>
              <div className="decision-boutons">
                <button type="button" className="bouton plein" disabled={providerRef.trim().length < 6} onClick={transfer}>
                  <Icon name="send" /> Marquer comme versé
                </button>
              </div>
            </div>
          )}
          {role === 'accountant' && request.status === 'requested' && (
            <p className="encart">
              <Icon name="clock" size={16} /> En attente de la décision de {PEOPLE.admin.name}, délai fixé à 48 heures.
            </p>
          )}
        </div>
      )}
    </Modal>
  )
}

// ─── Paramètres ──────────────────────────────────────────────────────────

const TABS = ['Général', 'Années et classes', 'Frais et tranches', 'Utilisateurs et rôles', 'Notifications'] as const

export function SettingsPage() {
  const { students, announce } = useStore()
  const [tab, setTab] = useState<(typeof TABS)[number]>('Général')
  const initialSettings = { name: SCHOOL.name, year: SCHOOL.year, delay: '48' }
  const [settings, setSettings] = useState(initialSettings)
  const [saved, setSaved] = useState(initialSettings)
  const [busy, setBusy] = useState(false)
  const [notificationPrefs, setNotificationPrefs] = useState({ reminder: true, dayBefore: true, receipt: true, direction: true })
  const dirty = JSON.stringify(settings) !== JSON.stringify(saved)
  const index = TABS.indexOf(tab)

  return (
    <div className="page">
      <PageHeader title="Paramètres" context="Configuration de l'établissement" text="Les règles financières et les informations imprimées sur les reçus." />
      <div className="onglets" role="tablist" style={{ ['--rang' as string]: index }}>
        {TABS.map((name) => (
          <button key={name} role="tab" type="button" aria-selected={tab === name} onClick={() => setTab(name)}>
            {name}
          </button>
        ))}
      </div>

      <div className="onglet-contenu" key={tab}>
        {tab === 'Général' && (
          <form
            className="carte reglages"
            onSubmit={(e) => {
              e.preventDefault()
              setBusy(true)
              setTimeout(() => {
                setBusy(false)
                setSaved(settings)
                announce('Paramètres enregistrés.')
              }, 700)
            }}
          >
            <div className="deux-colonnes">
              <label className="champ">
                <span>Nom de l'établissement</span>
                <input className="saisie" value={settings.name} onChange={(e) => setSettings({ ...settings, name: e.target.value })} />
                <small>Imprimé en tête de chaque reçu.</small>
              </label>
              <label className="champ">
                <span>Année scolaire active</span>
                <select className="saisie" value={settings.year} onChange={(e) => setSettings({ ...settings, year: e.target.value })}>
                  <option>2024-2025</option>
                  <option>2025-2026</option>
                </select>
              </label>
              <label className="champ">
                <span>Délai de validation d'un remboursement</span>
                <select className="saisie" value={settings.delay} onChange={(e) => setSettings({ ...settings, delay: e.target.value })}>
                  <option value="24">24 heures</option>
                  <option value="48">48 heures</option>
                  <option value="72">72 heures</option>
                </select>
              </label>
            </div>
            <div>
              <button type="submit" className="bouton plein" disabled={!dirty} data-occupe={busy || undefined}>
                {dirty ? 'Enregistrer' : 'Aucune modification'}
              </button>
            </div>
          </form>
        )}

        {tab === 'Années et classes' && (
          <div className="carte liste-reglages">
            {CLASS_LABELS.map((schoolClass) => {
              const headcount = students.filter((e) => e.schoolClass === schoolClass).length
              return (
                <div key={schoolClass} className="ligne-reglage">
                  <b>{schoolClass}</b>
                  <span>
                    {headcount} élève{headcount > 1 ? 's' : ''} inscrit{headcount > 1 ? 's' : ''}
                  </span>
                  <span className="chiffres">{formatFcfa(Object.values(FEE_GRID[schoolClass]).reduce((s, n) => s + n, 0))} par an</span>
                </div>
              )
            })}
          </div>
        )}

        {tab === 'Frais et tranches' && (
          <div className="tableau-cadre">
            <table className="tableau">
              <thead>
                <tr>
                  <th>Ligne de frais</th>
                  <th>Échéance</th>
                  {CLASS_LABELS.map((c) => (
                    <th key={c} className="droite">
                      {c}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {LINE_ORDER.map((key) => (
                  <tr key={key}>
                    <td className="fort">{FEE_LABELS[key]}</td>
                    <td className="chiffres">{shortDate(DUE_DATES[key])}</td>
                    {CLASS_LABELS.map((c) => (
                      <td key={c} className="droite chiffres">
                        {formatFcfa(FEE_GRID[c][key])}
                      </td>
                    ))}
                  </tr>
                ))}
                {OPTIONAL_FEE_KEYS.map((key) => (
                  <tr key={key}>
                    <td className="fort">
                      {FEE_LABELS[key]} <small>facultatif</small>
                    </td>
                    <td className="chiffres">{shortDate(DUE_DATES[key])}</td>
                    {CLASS_LABELS.map((c) => (
                      <td key={c} className="droite chiffres">
                        {formatFcfa(OPTIONAL_FEES[key])}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {tab === 'Utilisateurs et rôles' && (
          <div className="carte liste-reglages">
            {USERS.map((u) => (
              <div key={u.name} className="ligne-reglage">
                <span className="ident">
                  <Avatar name={u.name} />
                  <b>{u.name}</b>
                </span>
                <span className="pastille neutre">{u.role}</span>
                <span>{u.access}</span>
              </div>
            ))}
          </div>
        )}

        {tab === 'Notifications' && (
          <div className="carte reglages">
            {[
              { key: 'reminder' as const, title: 'Rappel aux parents à J-7', text: 'Un SMS une semaine avant chaque échéance.' },
              { key: 'dayBefore' as const, title: 'Rappel la veille', text: "Un second SMS la veille de l'échéance." },
              { key: 'receipt' as const, title: 'Reçu par e-mail', text: 'Envoyé au parent dès la confirmation de l’opérateur.' },
              { key: 'direction' as const, title: 'Alerte de la direction', text: 'Chaque nouvelle demande de remboursement.' },
            ].map((n) => (
              <div key={n.key} className="preference">
                <div>
                  <b>{n.title}</b>
                  <small>{n.text}</small>
                </div>
                <button
                  type="button"
                  role="switch"
                  className="interrupteur"
                  aria-checked={notificationPrefs[n.key]}
                  aria-label={n.title}
                  onClick={() => {
                    setNotificationPrefs({ ...notificationPrefs, [n.key]: !notificationPrefs[n.key] })
                    announce(`${n.title} ${notificationPrefs[n.key] ? 'désactivé' : 'activé'}.`)
                  }}
                />
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  )
}
