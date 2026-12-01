// Les fonctions pures du portail : formats, soldes, retards. Toutes les pages
// lisent leurs chiffres ici, jamais ailleurs.
import {
  DUE_DATES,
  SCHOOL,
  FEE_GRID,
  OPTIONAL_FEES,
  FEE_LABELS,
  type FeeLineKey,
  type MandatoryFeeKey,
  type Student,
  type Payment,
  type Refund,
} from '../mocks/school'
import { STATUS_LABELS } from './labels'

const NUMBER_FORMAT = new Intl.NumberFormat('fr-FR')

export function formatFcfa(amount: number) {
  return `${NUMBER_FORMAT.format(Math.round(amount))} FCFA`
}

export function formatNumber(value: number) {
  return NUMBER_FORMAT.format(Math.round(value))
}

export function formatPercent(value: number, decimals = 1) {
  return `${value.toLocaleString('fr-FR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })} %`
}

export function shortDate(iso: string) {
  const [a, m, j] = iso.slice(0, 10).split('-')
  return `${j}/${m}/${a}`
}

export function dateTime(iso: string) {
  const hour = iso.slice(11, 16).replace(':', ':')
  return hour ? `${shortDate(iso)} à ${hour}` : shortDate(iso)
}

export function initials(fullName: string) {
  return fullName
    .split(/\s+/)
    .filter(Boolean)
    .map((word) => word[0])
    .join('')
    .slice(0, 3)
    .toUpperCase()
}

export function fullName(student: Student) {
  return `${student.firstName} ${student.name}`
}

function daysBetween(from: string, until: string) {
  const ms = new Date(until).getTime() - new Date(from).getTime()
  return Math.round(ms / 86_400_000)
}

export const LINE_ORDER: MandatoryFeeKey[] = ['registration', 't1', 'general', 't2', 't3']

/** Les lignes de l'élève dans l'ordre des échéances : les obligatoires, puis les facultatives qu'il a choisies. */
export function lineKeysOf(student: Student): FeeLineKey[] {
  return [...LINE_ORDER, ...(student.optionalFees ?? [])]
}

export function dueOf(student: Student, key: FeeLineKey): number {
  return key in OPTIONAL_FEES ? OPTIONAL_FEES[key as keyof typeof OPTIONAL_FEES] : FEE_GRID[student.schoolClass][key as MandatoryFeeKey]
}

export type FeeLineStatus = 'paid' | 'partial' | 'overdue' | 'upcoming'

export type BalanceStatus = 'paid' | 'overdue' | 'up_to_date' | 'pending_enrollment'

export type FeeLine = {
  key: FeeLineKey
  label: string
  due: number
  paid: number
  remaining: number
  dueDate: string
  state: FeeLineStatus
}

export function feeLines(student: Student): FeeLine[] {
  return lineKeysOf(student).map((key) => {
    const due = dueOf(student, key)
    const paid = student.paid[key] ?? 0
    const remaining = due - paid
    const pastDue = DUE_DATES[key] <= SCHOOL.today
    let state: FeeLineStatus = 'upcoming'
    if (remaining <= 0) state = 'paid'
    else if (pastDue) state = 'overdue'
    else if (paid > 0) state = 'partial'
    return { key, label: FEE_LABELS[key], due, paid, remaining, dueDate: DUE_DATES[key], state }
  })
}

export function balance(student: Student) {
  const allLines = feeLines(student)
  const due = allLines.reduce((sum, line) => sum + line.due, 0)
  const paid = allLines.reduce((sum, line) => sum + line.paid, 0)
  const overdue = allLines.filter((line) => line.state === 'overdue')
  const overdueAmount = overdue.reduce((sum, line) => sum + line.remaining, 0)
  const oldestDueDate = overdue.map((line) => line.dueDate).sort()[0]
  const daysOverdue = oldestDueDate ? daysBetween(oldestDueDate, SCHOOL.today) : 0
  // Un paiement s'impute d'abord sur la plus ancienne ligne non soldée.
  const nextLine = allLines
    .filter((line) => line.remaining > 0)
    .sort((a, b) => a.dueDate.localeCompare(b.dueDate))[0]
  const upcoming = allLines
    .filter((line) => line.remaining > 0 && line.dueDate > SCHOOL.today)
    .sort((a, b) => a.dueDate.localeCompare(b.dueDate))[0]
  let status: BalanceStatus = 'up_to_date'
  if (student.pending) status = 'pending_enrollment'
  else if (paid >= due) status = 'paid'
  else if (overdueAmount > 0) status = 'overdue'
  return { due, paid, remaining: due - paid, overdueAmount, daysOverdue, nextLine, upcoming, status, feeLines: allLines }
}

export function daysUntil(iso: string) {
  return daysBetween(SCHOOL.today, iso)
}

/** Les quatre indicateurs du tableau de bord, recalculés sur les dossiers. */
export function indicators(students: Student[], refunds: Refund[], revenue: { amount: number }[]) {
  const activeStudents = students.filter((student) => !student.pending)
  const balances = activeStudents.map(balance)
  const expected = balances.reduce((sum, s) => sum + s.due, 0)
  const collected = balances.reduce((sum, s) => sum + s.paid, 0)
  const overdueBalances = balances.filter((s) => s.overdueAmount > 0)
  const unpaid = overdueBalances.reduce((sum, s) => sum + s.overdueAmount, 0)
  const openRequests = refunds.filter((r) => r.status === 'requested' || r.status === 'approved')
  const latest = revenue[revenue.length - 1].amount
  const previousMonth = revenue[revenue.length - 2].amount
  return {
    rate: expected ? (collected / expected) * 100 : 0,
    collected,
    expected,
    monthRevenue: latest,
    trend: ((latest - previousMonth) / previousMonth) * 100,
    unpaid,
    overdueFiles: overdueBalances.length,
    refundAmount: openRequests.reduce((sum, r) => sum + r.amount, 0),
    openRequestCount: openRequests.length,
  }
}

export function newReference(prefix: 'MOMO' | 'ESP') {
  // La démo vit au jour de la situation : la référence porte cette date-là.
  const [year, m, j] = SCHOOL.today.split('-')
  const a = year.slice(2)
  const suffix = String(Math.floor(1000 + Math.random() * 9000))
  return `${prefix}-${a}${m}${j}-${suffix}`
}

export function nowIso() {
  // La démo vit au jour de la situation, à l'heure réelle.
  const hour = new Date().toTimeString().slice(0, 5)
  return `${SCHOOL.today}T${hour}`
}

export function toCsv(payments: Payment[], studentName: (id: string) => string) {
  const header = ['Date', 'Référence', 'Élève', 'Ligne', 'Opérateur', 'Montant FCFA', 'Statut']
  const rows = payments.map((p) => [
    dateTime(p.date),
    p.reference,
    studentName(p.studentId),
    FEE_LABELS[p.line],
    p.operator,
    String(p.amount),
    STATUS_LABELS[p.status],
  ])
  return [header, ...rows].map((index) => index.map((cell) => `"${cell.replace(/"/g, '""')}"`).join(';')).join('\n')
}

export function download(name: string, content: string, type = 'text/csv;charset=utf-8') {
  const blob = new Blob(['﻿' + content], { type })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = name
  link.click()
  setTimeout(() => URL.revokeObjectURL(link.href), 1000)
}
