// L'état partagé du portail : les dossiers, les paiements, les demandes.
// Un paiement Mobile Money, un encaissement au guichet ou une décision de la
// direction modifient ces listes, et chaque écran se recalcule dessus.
import { createContext, useCallback, useContext, useEffect, useMemo, useReducer, useState, type ReactNode } from 'react'
import {
  STUDENTS,
  SCHOOL,
  FEE_GRID,
  PAYMENTS,
  REFUNDS,
  type FeeLineKey,
  type Student,
  type Payment,
  type Refund,
  type RefundStatus,
} from '../mocks/school'

type State = {
  students: Student[]
  payments: Payment[]
  refunds: Refund[]
  reminders: Record<string, string>
  fresh: string[]
}

type Action =
  | { type: 'payer'; payment: Payment }
  | { type: 'inscrire'; student: Student }
  | { type: 'demander'; request: Refund }
  | { type: 'decider'; reference: string; status: RefundStatus; by: string; note?: string }
  | { type: 'relancer'; studentId: string; when: string }

function reduce(state: State, action: Action): State {
  switch (action.type) {
    case 'payer': {
      const { payment } = action
      const students = state.students.map((student) => {
        if (student.id !== payment.studentId) return student
        return allocate(student, payment.line, payment.amount)
      })
      return { ...state, students, payments: [payment, ...state.payments], fresh: [payment.reference] }
    }
    case 'inscrire':
      return { ...state, students: [action.student, ...state.students], fresh: [action.student.id] }
    case 'demander':
      return { ...state, refunds: [action.request, ...state.refunds], fresh: [action.request.reference] }
    case 'decider':
      return {
        ...state,
        refunds: state.refunds.map((r) =>
          r.reference === action.reference
            ? { ...r, status: action.status, decision: { by: action.by, date: SCHOOL.today, note: action.note } }
            : r
        ),
      }
    case 'relancer':
      return { ...state, reminders: { ...state.reminders, [action.studentId]: action.when } }
  }
}

/**
 * Un règlement s'impute sur la ligne choisie ; ce qui dépasse descend sur les
 * lignes suivantes dans l'ordre des échéances. Rien ne se perd.
 */
function allocate(student: Student, line: FeeLineKey, amount: number): Student {
  const order: FeeLineKey[] = [line, ...(['registration', 't1', 'general', 't2', 't3'] as FeeLineKey[]).filter((c) => c !== line)]
  const paid = { ...student.paid }
  let remaining = amount
  for (const key of order) {
    if (remaining <= 0) break
    const due = feeGridOf(student)[key]
    const missing = due - paid[key]
    const paidNow = Math.min(missing, remaining)
    paid[key] += paidNow
    remaining -= paidNow
  }
  return { ...student, paid, pending: student.pending && paid.registration < feeGridOf(student).registration }
}

function feeGridOf(student: Student) {
  return FEE_GRID[student.schoolClass]
}

type StoreValue = State & {
  dispatch: (action: Action) => void
  student: (id: string) => Student | undefined
  announce: (text: string) => void
  announcements: { id: number; text: string }[]
  demoError: boolean
  setDemoError: (v: boolean) => void
  dark: boolean
  toggleTheme: () => void
}

const StoreContext = createContext<StoreValue | null>(null)

export function StoreProvider({ children }: { children: ReactNode }) {
  const [state, dispatch] = useReducer(reduce, {
    students: STUDENTS,
    payments: PAYMENTS,
    refunds: REFUNDS,
    reminders: {},
    fresh: [],
  })
  const [announcements, setAnnouncements] = useState<{ id: number; text: string }[]>([])
  const [demoError, setDemoError] = useState(() => new URLSearchParams(location.search).get('erreur') === '1')
  const [dark, setDark] = useState(() => {
    const request = new URLSearchParams(location.search).get('theme')
    if (request) return request === 'sombre'
    try {
      return localStorage.getItem('flamboyants-theme') === 'sombre'
    } catch {
      return false
    }
  })

  useEffect(() => {
    document.documentElement.classList.toggle('sombre', dark)
    try {
      localStorage.setItem('flamboyants-theme', dark ? 'sombre' : 'clair')
    } catch {
      /* stockage indisponible : le thème vaut pour la session */
    }
  }, [dark])

  const announce = useCallback((text: string) => {
    const id = Date.now() + Math.random()
    setAnnouncements((previous) => [...previous, { id, text }])
    setTimeout(() => setAnnouncements((previous) => previous.filter((a) => a.id !== id)), 3600)
  }, [])

  const value = useMemo<StoreValue>(
    () => ({
      ...state,
      dispatch,
      student: (id: string) => state.students.find((e) => e.id === id),
      announce,
      announcements,
      demoError,
      setDemoError,
      dark,
      toggleTheme: () => setDark((v) => !v),
    }),
    [state, announce, announcements, demoError, dark]
  )

  return <StoreContext.Provider value={value}>{children}</StoreContext.Provider>
}

export function useStore() {
  const value = useContext(StoreContext)
  if (!value) throw new Error('useEtat hors du FournisseurEtat')
  return value
}

// ─── L'adresse ───────────────────────────────────────────────────────────
// Le rôle et l'écran vivent dans le fragment (#/comptabilite/impayes) ; les
// réglages de vérification (?t=, ?modale=, ?erreur=) dans la requête.

function readRoute() {
  return location.hash.replace(/^#/, '') || '/'
}

export function useRoute() {
  const [route, setRoute] = useState(readRoute)
  useEffect(() => {
    const follow = () => setRoute(readRoute())
    window.addEventListener('hashchange', follow)
    return () => window.removeEventListener('hashchange', follow)
  }, [])
  return route
}

export function navigate(path: string) {
  location.hash = path
}
