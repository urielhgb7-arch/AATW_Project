// Le secrétariat : les élèves, l'inscription en trois temps, le dossier, et
// le guichet où l'on encaisse les espèces.
import { useEffect, useMemo, useRef, useState } from 'react'
import { Icon } from '../../../components/ui/Icon'
import { Receipt } from '../../../components/ui/Receipt'
import { Avatar, CloseButton, PageHeader, LoadingError, Modal, StatusBadge } from '../../../components/ui/primitives'
import { CLASS_LABELS, DUE_DATES, FEE_GRID, FEE_LABELS, OPTIONAL_FEE_KEYS, OPTIONAL_FEES, PEOPLE, type ClassLabel, type FeeLineKey, type OptionalFeeKey, type Student, type Payment } from '../../../mocks/school'
import { shortDate, dateTime, formatFcfa, nowIso, formatNumber, fullName, LINE_ORDER, newReference, balance } from '../../../lib/finance'
import { navigate, useStore } from '../../../lib/store'
import { STATUS_LABELS } from '../../../lib/labels'
import { queryParam } from '../../../lib/timing'
import Reveal from '../../../components/motion/Reveal'
import { FeeRibbon } from '../../guardian/pages/GuardianPages'
import '../../backoffice/pages/backoffice.css'

const PER_PAGE = 4

// ─── Élèves ──────────────────────────────────────────────────────────────

export function StudentsPage() {
  const { students, demoError, fresh } = useStore()
  const [search, setSearch] = useState('')
  const [schoolClass, setSchoolClass] = useState('toutes')
  const [status, setStatus] = useState('tous')
  const [page, setPage] = useState(0)
  const [enroll, setEnrolling] = useState(queryParam('modale') === 'inscription')
  const [file, setFile] = useState<string | null>(queryParam('tiroir') === 'dossier' ? students[0].id : null)
  const [menu, setMenu] = useState<string | null>(null)

  const list = useMemo(() => {
    const q = search.trim().toLowerCase()
    return students.filter((e) => {
      const s = balance(e)
      if (schoolClass !== 'toutes' && e.schoolClass !== schoolClass) return false
      if (status !== 'tous' && s.status !== status) return false
      if (q && !`${fullName(e)} ${e.guardian} ${e.matricule}`.toLowerCase().includes(q)) return false
      return true
    })
  }, [students, search, schoolClass, status])

  useEffect(() => setPage(0), [search, schoolClass, status])
  const pages = Math.max(1, Math.ceil(list.length / PER_PAGE))
  const visible = list.slice(page * PER_PAGE, page * PER_PAGE + PER_PAGE)
  const opened = students.find((e) => e.id === file) ?? null

  return (
    <div className="page">
      <PageHeader
        title="Élèves"
        context={`${students.length} élèves inscrits`}
        text="Les dossiers scolaires et la situation des paiements de chaque famille."
        actions={
          <button type="button" className="bouton plein" onClick={() => setEnrolling(true)}>
            <Icon name="more" /> Inscrire un élève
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
              <input className="saisie" placeholder="Rechercher un élève, un parent, un matricule" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Rechercher un élève" />
            </label>
            <select className="saisie" value={schoolClass} onChange={(e) => setSchoolClass(e.target.value)} aria-label="Classe">
              <option value="toutes">Toutes les classes</option>
              {CLASS_LABELS.map((c) => (
                <option key={c}>{c}</option>
              ))}
            </select>
            <select className="saisie" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Statut">
              <option value="tous">Tous les statuts</option>
              {(['overdue', 'up_to_date', 'paid', 'pending_enrollment'] as const).map((s) => (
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
                  <th>Élève</th>
                  <th>Classe</th>
                  <th>Parent / tuteur</th>
                  <th>Contact</th>
                  <th>Situation</th>
                  <th>Statut</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {visible.map((student) => {
                  const s = balance(student)
                  return (
                    <tr key={student.id} data-clic data-neuf={fresh.includes(student.id) || undefined} onClick={() => setFile(student.id)}>
                      <td>
                        <span className="ident">
                          <Avatar name={fullName(student)} />
                          <span>
                            <span className="fort">{fullName(student)}</span>
                            <span className="doux chiffres">{student.matricule}</span>
                          </span>
                        </span>
                      </td>
                      <td>{student.schoolClass}</td>
                      <td>{student.guardian}</td>
                      <td className="chiffres">{student.phone}</td>
                      <td>
                        <span className="fort chiffres">{formatFcfa(s.paid)}</span>
                        <span className="doux chiffres">sur {formatFcfa(s.due)}</span>
                        <span className="jauge-situation" aria-hidden="true">
                          <i style={{ width: `${(s.paid / s.due) * 100}%` }} />
                        </span>
                      </td>
                      <td>
                        <StatusBadge status={s.status} />
                      </td>
                      <td className="droite" onClick={(e) => e.stopPropagation()}>
                        <div className="menu-ligne">
                          <button
                            type="button"
                            className="bouton contour icone petit"
                            aria-label={`Actions pour ${fullName(student)}`}
                            aria-expanded={menu === student.id}
                            onClick={() => setMenu(menu === student.id ? null : student.id)}
                          >
                            <Icon name="points" />
                          </button>
                          {menu === student.id && (
                            <>
                              <div className="notif-fond" onClick={() => setMenu(null)} />
                              <div className="menu-panneau carte" role="menu">
                                <button type="button" role="menuitem" onClick={() => { setMenu(null); setFile(student.id) }}>
                                  <Icon name="students" /> Ouvrir le dossier
                                </button>
                                <button type="button" role="menuitem" disabled={s.remaining <= 0} onClick={() => navigate(`/secretariat/encaissement/${student.id}`)}>
                                  <Icon name="cash" /> Encaisser en espèces
                                </button>
                              </div>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  )
                })}
                {visible.length === 0 && (
                  <tr>
                    <td colSpan={7}>
                      <div className="vide">
                        <Icon name="search" size={22} />
                        <strong>Aucun élève ne correspond</strong>
                        Vérifiez l'orthographe ou retirez un filtre.
                      </div>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </Reveal>
          <div className="pied-tableau">
            <span>
              {list.length} résultat{list.length > 1 ? 's' : ''} · page {page + 1} sur {pages}
            </span>
            <span style={{ display: 'flex', gap: 8 }}>
              <button type="button" className="bouton contour petit" disabled={page === 0} onClick={() => setPage(page - 1)}>
                Précédent
              </button>
              <button type="button" className="bouton contour petit" disabled={page >= pages - 1} onClick={() => setPage(page + 1)}>
                Suivant
              </button>
            </span>
          </div>
        </>
      )}
      <EnrollmentWizard open={enroll} close={() => setEnrolling(false)} />
      <StudentFile student={opened} close={() => setFile(null)} />
    </div>
  )
}

// ─── Dossier ─────────────────────────────────────────────────────────────

function StudentFile({ student, close }: { student: Student | null; close: () => void }) {
  const { payments } = useStore()
  const s = student ? balance(student) : null
  const studentPayments = student ? payments.filter((p) => p.studentId === student.id) : []
  return (
    <Modal open={!!student} close={close} drawer ariaLabel="Dossier de l'élève">
      {student && s && (
        <>
          <div className="tiroir-corps" data-lenis-prevent>
            <div className="tiroir-tete">
              <Avatar name={fullName(student)} size={56} />
              <CloseButton close={close} />
            </div>
            <h2 className="tiroir-titre">{fullName(student)}</h2>
            <p className="tiroir-sous">
              {student.schoolClass} · <span className="chiffres">{student.matricule}</span> · <StatusBadge status={s.status} />
            </p>

            <div className="tiroir-cartouche">
              <div>
                <small>Parent</small>
                <b>{student.guardian}</b>
                <span className="chiffres">{student.phone}</span>
              </div>
              <div>
                <small>Solde restant</small>
                <b className="serif chiffres">{formatFcfa(s.remaining)}</b>
                <span className="chiffres">sur {formatFcfa(s.due)}</span>
              </div>
            </div>

            <FeeRibbon feeLines={s.feeLines} large />

            <h3 className="tiroir-section">Lignes de frais</h3>
            <ul className="frais-lignes">
              {s.feeLines.map((line) => (
                <li key={line.key}>
                  <div>
                    <b>{line.label}</b>
                    <small className="chiffres">
                      {formatFcfa(line.paid)} sur {formatFcfa(line.due)} · échéance {shortDate(line.dueDate)}
                    </small>
                  </div>
                  <StatusBadge status={line.state} />
                </li>
              ))}
            </ul>

            <h3 className="tiroir-section">Paiements</h3>
            {studentPayments.length === 0 ? (
              <div className="vide">
                <Icon name="receipt" size={22} />
                <strong>Aucun paiement</strong>
                Aucun règlement n'a encore été enregistré pour ce dossier.
              </div>
            ) : (
              <ul className="frais-lignes">
                {studentPayments.map((p) => (
                  <li key={p.reference}>
                    <div>
                      <b className="chiffres">{formatFcfa(p.amount)}</b>
                      <small className="chiffres">
                        {FEE_LABELS[p.line]} · {p.operator} · {dateTime(p.date)}
                      </small>
                    </div>
                    <StatusBadge status={p.status} />
                  </li>
                ))}
              </ul>
            )}
          </div>
          <div className="tiroir-pied">
            <button type="button" className="bouton plein large" disabled={s.remaining <= 0} onClick={() => navigate(`/secretariat/encaissement/${student.id}`)}>
              <Icon name="cash" /> Encaisser en espèces
            </button>
          </div>
        </>
      )}
    </Modal>
  )
}

// ─── Inscription ─────────────────────────────────────────────────────────

const STEPS = ['Identité', 'Parents', 'Frais'] as const

type StudentForm = {
  name: string
  firstNames: string
  birthDate: string
  gender: string
  schoolClass: string
  previousSchool: string
  guardian: string
  relationship: string
  phone: string
  email: string
  district: string
  secondPhone: string
  createAccount: boolean
  optionalFees: OptionalFeeKey[]
}

const EMPTY_FORM: StudentForm = { name: '', firstNames: '', birthDate: '', gender: '', schoolClass: '', previousSchool: '', guardian: '', relationship: 'Père', phone: '', email: '', district: '', secondPhone: '', createAccount: true, optionalFees: [] }

function EnrollmentWizard({ open, close }: { open: boolean; close: () => void }) {
  const { students, dispatch, announce } = useStore()
  const initialStep = Number(queryParam('pas') ?? 1) - 1
  const [stepIndex, setStepIndex] = useState(queryParam('modale') === 'inscription' ? initialStep : 0)
  const [slideDirection, setSlideDirection] = useState(1)
  const [form, setForm] = useState<StudentForm>(EMPTY_FORM)
  const [seen, setSeen] = useState(false)
  const [busy, setBusy] = useState(false)
  const bodyRef = useRef<HTMLDivElement>(null)

  const field = (key: keyof StudentForm) => ({
    value: form[key] as string,
    onChange: (e: { target: { value: string } }) => setForm({ ...form, [key]: e.target.value }),
  })

  const missingFields = [
    stepIndex === 0 && [!form.name && 'name', !form.firstNames && 'firstNames', !form.schoolClass && 'schoolClass', !form.gender && 'gender'],
    stepIndex === 1 && [!form.guardian && 'guardian', form.phone.replace(/\D/g, '').length < 8 && 'phone'],
  ]
    .flat()
    .filter(Boolean) as (keyof StudentForm)[]
  const error = (key: keyof StudentForm) => seen && missingFields.includes(key)

  function finish() {
    close()
    setTimeout(() => {
      setStepIndex(0)
      setForm(EMPTY_FORM)
      setSeen(false)
      setBusy(false)
    }, 300)
  }

  function next() {
    if (missingFields.length) {
      setSeen(true)
      return
    }
    setSeen(false)
    if (stepIndex < 2) {
      setSlideDirection(1)
      setStepIndex(stepIndex + 1)
      return
    }
    setBusy(true)
    setTimeout(() => {
      const number = 5000 + students.length * 77 + 7
      const student: Student = {
        id: `nouveau-${Date.now()}`,
        matricule: `CEG-25-${number}`,
        firstName: form.firstNames.trim(),
        name: form.name.trim(),
        schoolClass: form.schoolClass as ClassLabel,
        guardian: form.guardian.trim(),
        phone: form.phone.trim().startsWith('+') ? form.phone.trim() : `+229 ${form.phone.trim()}`,
        paid: { registration: 0, t1: 0, t2: 0, t3: 0, general: 0 },
        optionalFees: OPTIONAL_FEE_KEYS.filter((key) => form.optionalFees.includes(key)),
        pending: true,
      }
      dispatch({ type: 'inscrire', student })
      announce(`${student.firstName} ${student.name} est inscrit${form.gender === 'F' ? 'e' : ''}, inscription en attente du règlement.`)
      finish()
    }, 800)
  }

  const grid = form.schoolClass ? FEE_GRID[form.schoolClass as ClassLabel] : null
  const optionalTotal = form.optionalFees.reduce((sum, key) => sum + OPTIONAL_FEES[key], 0)
  const total = grid ? Object.values(grid).reduce((s, n) => s + n, 0) + optionalTotal : 0

  function toggleOptionalFee(key: OptionalFeeKey) {
    const chosen = form.optionalFees.includes(key)
    setForm({ ...form, optionalFees: chosen ? form.optionalFees.filter((k) => k !== key) : [...form.optionalFees, key] })
  }

  return (
    <Modal open={open} close={finish} wide ariaLabel="Inscrire un élève">
      <CloseButton close={finish} />
      <h2>Inscrire un élève</h2>
      <p className="chapo">Nouvelle inscription pour l'année 2024-2025, en trois temps.</p>

      <ol className="etapes" style={{ ['--avance' as string]: stepIndex / 2 }}>
        <span className="etapes-trait" aria-hidden="true" />
        {STEPS.map((name, index) => (
          <li key={name} className={index < stepIndex ? 'faite' : index === stepIndex ? 'courante' : ''} aria-current={index === stepIndex ? 'step' : undefined}>
            <i>{index < stepIndex ? <Icon name="check" size={14} /> : index + 1}</i>
            {name}
          </li>
        ))}
      </ol>

      <div className="etape-cadre" ref={bodyRef}>
        <div className="etape" key={stepIndex} style={{ ['--sens' as string]: slideDirection }}>
          {stepIndex === 0 && (
            <div className="deux-colonnes">
              <label className="champ">
                <span>Nom</span>
                <input className="saisie" placeholder="Ex. Lokossou" aria-invalid={error('name') || undefined} {...field('name')} />
              </label>
              <label className="champ">
                <span>Prénoms</span>
                <input className="saisie" placeholder="Ex. Nadège Afiavi" aria-invalid={error('firstNames') || undefined} {...field('firstNames')} />
              </label>
              <label className="champ">
                <span>Date de naissance</span>
                <input className="saisie" type="date" {...field('birthDate')} />
              </label>
              <label className="champ">
                <span>Sexe</span>
                <select className="saisie" aria-invalid={error('gender') || undefined} {...field('gender')}>
                  <option value="">Sélectionner</option>
                  <option value="F">Fille</option>
                  <option value="M">Garçon</option>
                </select>
              </label>
              <label className="champ">
                <span>Classe</span>
                <select className="saisie" aria-invalid={error('schoolClass') || undefined} {...field('schoolClass')}>
                  <option value="">Sélectionner une classe</option>
                  {CLASS_LABELS.map((c) => (
                    <option key={c}>{c}</option>
                  ))}
                </select>
              </label>
              <label className="champ">
                <span>Établissement précédent</span>
                <input className="saisie" placeholder="Nom de l'établissement" {...field('previousSchool')} />
              </label>
            </div>
          )}
          {stepIndex === 1 && (
            <div className="deux-colonnes">
              <label className="champ">
                <span>Nom du parent ou tuteur</span>
                <input className="saisie" placeholder="Ex. Barnabé Lokossou" aria-invalid={error('guardian') || undefined} {...field('guardian')} />
              </label>
              <label className="champ">
                <span>Lien avec l'élève</span>
                <select className="saisie" {...field('relationship')}>
                  <option>Père</option>
                  <option>Mère</option>
                  <option>Tuteur</option>
                  <option>Tutrice</option>
                </select>
              </label>
              <label className="champ">
                <span>Téléphone principal</span>
                <input className="saisie chiffres" placeholder="97 00 00 00" inputMode="tel" aria-invalid={error('phone') || undefined} {...field('phone')} />
                {error('phone') && <small className="faute">Huit chiffres, sans l'indicatif.</small>}
              </label>
              <label className="champ">
                <span>Adresse e-mail</span>
                <input className="saisie" placeholder="nom@exemple.bj" {...field('email')} />
              </label>
              <label className="champ">
                <span>Quartier</span>
                <input className="saisie" placeholder="Ex. Agla, Cotonou" {...field('district')} />
              </label>
              <label className="champ">
                <span>Téléphone secondaire</span>
                <input className="saisie chiffres" placeholder="Facultatif" {...field('secondPhone')} />
              </label>
              <label className="case encadre">
                <input type="checkbox" checked={form.createAccount} onChange={(e) => setForm({ ...form, createAccount: e.target.checked })} />
                <span>
                  <b>Créer un compte parent</b>
                  <small>Un lien d'activation part par SMS et par e-mail.</small>
                </span>
              </label>
            </div>
          )}
          {stepIndex === 2 && grid && (
            <div className="recap-inscription">
              <div className="recap-eleve">
                <Avatar name={`${form.firstNames} ${form.name}`} size={52} />
                <div>
                  <b>
                    {form.firstNames} {form.name}
                  </b>
                  <small>
                    {form.schoolClass} · parent : {form.guardian} ({form.relationship.toLowerCase()})
                  </small>
                </div>
              </div>
              <ul className="frais-lignes">
                {LINE_ORDER.map((key) => (
                  <li key={key}>
                    <b>{FEE_LABELS[key]}</b>
                    <span className="chiffres">{formatFcfa(grid[key])}</span>
                  </li>
                ))}
              </ul>
              <fieldset className="frais-facultatifs">
                <legend>Frais généraux facultatifs</legend>
                {OPTIONAL_FEE_KEYS.map((key) => (
                  <label key={key} className="case encadre">
                    <input type="checkbox" checked={form.optionalFees.includes(key)} onChange={() => toggleOptionalFee(key)} />
                    <span>
                      <b>{FEE_LABELS[key]}</b>
                      <small>Échéance le {shortDate(DUE_DATES[key])}</small>
                    </span>
                    <span className="chiffres">{formatFcfa(OPTIONAL_FEES[key])}</span>
                  </label>
                ))}
              </fieldset>
              <div className="recap">
                <span>Total de l'année</span>
                <b className="chiffres">{formatFcfa(total)}</b>
              </div>
              <p className="encart">
                <Icon name="clock" size={16} />
                L'inscription reste en attente jusqu'au règlement des frais d'inscription, {formatFcfa(grid.registration)}.
              </p>
            </div>
          )}
        </div>
      </div>

      <div className="modale-pied">
        <button
          type="button"
          className="bouton contour"
          onClick={() => {
            if (stepIndex === 0) return finish()
            setSlideDirection(-1)
            setSeen(false)
            setStepIndex(stepIndex - 1)
          }}
        >
          {stepIndex === 0 ? 'Annuler' : 'Précédent'}
        </button>
        <button type="button" className="bouton plein" onClick={next} data-occupe={busy || undefined}>
          {stepIndex === 2 ? "Valider l'inscription" : 'Continuer'} <Icon name="arrow" className="avance" />
        </button>
      </div>
    </Modal>
  )
}

// ─── Encaissement ────────────────────────────────────────────────────────

export function CashPaymentPage({ studentId }: { studentId?: string }) {
  const { students, dispatch, announce, demoError } = useStore()
  const [chosen, setChosen] = useState(studentId ?? '')
  const [line, setLine] = useState<FeeLineKey | ''>('')
  const [amount, setAmount] = useState('')
  const [busy, setBusy] = useState(false)
  const [receipt, setReceipt] = useState<Payment | null>(null)
  const student = students.find((e) => e.id === chosen)
  const s = student ? balance(student) : null
  const openLines = s?.feeLines.filter((l) => l.remaining > 0) ?? []
  const chosenLine = openLines.find((l) => l.key === line)
  const maxAmount = chosenLine?.remaining ?? 0
  const value = Number(amount.replace(/\D/g, '')) || 0
  const error = amount && (value < 500 || value > maxAmount) ? `Entre 500 et ${formatFcfa(maxAmount)}.` : null
  const valid = !!chosenLine && value >= 500 && value <= maxAmount

  useEffect(() => {
    // Par défaut, la ligne la plus ancienne qui reste à régler.
    setLine(s?.nextLine?.key ?? '')
    setAmount('')
  }, [chosen]) // eslint-disable-line react-hooks/exhaustive-deps

  function save() {
    if (!valid || !student || !chosenLine) return
    setBusy(true)
    setTimeout(() => {
      const payment: Payment = {
        reference: newReference('ESP'),
        date: nowIso(),
        studentId: student.id,
        line: chosenLine.key,
        amount: value,
        operator: 'Espèces',
        status: 'succeeded',
        agent: PEOPLE.secretary.name,
      }
      dispatch({ type: 'payer', payment })
      announce(`${formatFcfa(value)} encaissés pour ${student.firstName}.`)
      setBusy(false)
      setAmount('')
      setReceipt(payment)
    }, 800)
  }

  return (
    <div className="page">
      <PageHeader title="Encaissement espèces" context="Guichet du secrétariat" text="Enregistrez un règlement en espèces et remettez le reçu au parent." />
      {demoError ? (
        <LoadingError />
      ) : (
        <div className="guichet">
          <Reveal className="carte guichet-form">
            <form
              onSubmit={(e) => {
                e.preventDefault()
                save()
              }}
            >
              <label className="champ">
                <span>Élève</span>
                <select className="saisie" value={chosen} onChange={(e) => setChosen(e.target.value)}>
                  <option value="">Sélectionner un élève</option>
                  {students.map((e) => (
                    <option key={e.id} value={e.id} disabled={balance(e).remaining <= 0}>
                      {fullName(e)} · {e.schoolClass}
                      {balance(e).remaining <= 0 ? ' · soldé' : ''}
                    </option>
                  ))}
                </select>
              </label>
              <label className="champ">
                <span>Ligne de frais</span>
                <select className="saisie" value={line} disabled={!student} onChange={(e) => setLine(e.target.value as FeeLineKey)}>
                  <option value="">{student ? 'Sélectionner une échéance' : "Choisissez d'abord l'élève"}</option>
                  {openLines.map((l) => (
                    <option key={l.key} value={l.key}>
                      {l.label} · reste {formatFcfa(l.remaining)}
                    </option>
                  ))}
                </select>
              </label>
              <label className="champ">
                <span>Montant reçu</span>
                <span className="groupe-saisie">
                  <input
                    className="saisie chiffres"
                    inputMode="numeric"
                    placeholder="Ex. 45 000"
                    disabled={!chosenLine}
                    value={amount}
                    aria-invalid={!!error || undefined}
                    onChange={(e) => {
                      const n = e.target.value.replace(/\D/g, '')
                      setAmount(n ? formatNumber(Number(n)) : '')
                    }}
                  />
                  <span>FCFA</span>
                </span>
                <small className={error ? 'faute' : ''}>{error ?? (chosenLine ? `Maximum autorisé : ${formatFcfa(maxAmount)}` : 'Le maximum dépend de la ligne choisie.')}</small>
              </label>
              {chosenLine && (
                <div className="montants-rapides">
                  {[maxAmount, Math.round(maxAmount / 2 / 500) * 500].filter((v, i, t) => v >= 500 && t.indexOf(v) === i).map((v) => (
                    <button key={v} type="button" className="bouton contour petit" onClick={() => setAmount(formatNumber(v))}>
                      {v === maxAmount ? 'Solder la ligne' : 'La moitié'} · {formatFcfa(v)}
                    </button>
                  ))}
                </div>
              )}
              <button type="submit" className="bouton plein" disabled={!valid} data-occupe={busy || undefined}>
                {busy ? 'Enregistrement' : 'Enregistrer et générer le reçu'}
              </button>
            </form>
          </Reveal>

          <Reveal delay={120} className="guichet-cote">
            <div className="carte guichet-recap">
              <h3>Ce que le reçu portera</h3>
              <dl>
                <div>
                  <dt>Élève</dt>
                  <dd>{student ? `${fullName(student)} · ${student.schoolClass}` : '-'}</dd>
                </div>
                <div>
                  <dt>Ligne</dt>
                  <dd>{chosenLine?.label ?? '-'}</dd>
                </div>
                <div>
                  <dt>Agent</dt>
                  <dd>{PEOPLE.secretary.name}</dd>
                </div>
                <div>
                  <dt>Reste après</dt>
                  <dd className="chiffres">{s ? formatFcfa(s.remaining - (valid ? value : 0)) : '-'}</dd>
                </div>
              </dl>
              <div className="recap">
                <span>Montant</span>
                <b className="chiffres">{formatFcfa(valid ? value : 0)}</b>
              </div>
            </div>
            <div className="encart">
              <Icon name="receipt" size={18} />
              <span>
                <b>Avant de confirmer</b>
                <br />
                Comptez les espèces avec le parent. Le reçu porte la date, l'agent d'encaissement et une référence unique.
              </span>
            </div>
          </Reveal>
        </div>
      )}

      <Modal open={!!receipt} close={() => setReceipt(null)} ariaLabel="Reçu d'encaissement">
        <CloseButton close={() => setReceipt(null)} />
        {receipt && student && (
          <div className="succes">
            <span className="medaillon">
              <Icon name="circle_check" size={22} />
            </span>
            <h2>Encaissement enregistré</h2>
            <p className="chapo">Remettez ce reçu au parent. Il reste {formatFcfa(balance(student).remaining)} à régler.</p>
            <AnimatedReceipt payment={receipt} student={student} />
            <div className="succes-actions">
              <button type="button" className="bouton contour" onClick={() => window.print()}>
                <Icon name="print" /> Imprimer
              </button>
              <button type="button" className="bouton plein" onClick={() => setReceipt(null)}>
                Terminer
              </button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  )
}

function AnimatedReceipt({ payment, student }: { payment: Payment; student: Student }) {
  const [settle, setSettle] = useState(0)
  useEffect(() => {
    const start = performance.now()
    let image = 0
    const tick = (t: number) => {
      const a = Math.min(1, Math.max(0, (t - start - 500) / 450))
      setSettle(a)
      if (a < 1) image = requestAnimationFrame(tick)
    }
    image = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(image)
  }, [])
  return <Receipt payment={payment} studentName={fullName(student)} schoolClass={student.schoolClass} settle={settle} />
}
