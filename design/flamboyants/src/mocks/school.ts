// Le contenu du portail, séparé du rendu. Chaque total affiché ailleurs se
// recalcule à partir d'ici (lib/finance.ts) : aucun chiffre n'est écrit en dur
// dans une page.

export type Role = 'guardian' | 'secretary' | 'accountant' | 'admin'

export const SCHOOL = {
  name: 'Complexe scolaire Les Flamboyants',
  shortName: 'Les Flamboyants',
  city: 'Cotonou, Bénin',
  year: '2024-2025',
  /** Le jour où la situation est arrêtée. Les retards se comptent depuis lui. */
  today: '2025-04-22',
}

export const PEOPLE: Record<Role, { name: string; jobTitle: string; email: string }> = {
  guardian: { name: 'Mawuli Houénou', jobTitle: 'Parent', email: 'parent@lesflamboyants.bj' },
  secretary: { name: 'Sophie Adéoti', jobTitle: 'Secrétariat', email: 'secretariat@lesflamboyants.bj' },
  accountant: { name: 'Armand Gbaguidi', jobTitle: 'Comptable', email: 'comptabilite@lesflamboyants.bj' },
  admin: { name: 'Denise Ahouansou', jobTitle: 'Administratrice', email: 'direction@lesflamboyants.bj' },
}

/** Les frais que chaque élève doit, selon sa classe. */
export type MandatoryFeeKey = 'registration' | 't1' | 't2' | 't3' | 'general'

/** Les frais généraux facultatifs, cochés à l'inscription (US-16, optional_fee_type_ids). */
export type OptionalFeeKey = 'canteen' | 'transport' | 'uniform'

export type FeeLineKey = MandatoryFeeKey | OptionalFeeKey

export const FEE_LABELS: Record<FeeLineKey, string> = {
  registration: "Frais d'inscription",
  t1: 'Tranche 1',
  t2: 'Tranche 2',
  t3: 'Tranche 3',
  general: 'Frais généraux',
  canteen: 'Cantine scolaire',
  transport: 'Transport scolaire',
  uniform: 'Tenue scolaire',
}

/** Même montant pour toutes les classes. */
export const OPTIONAL_FEES: Record<OptionalFeeKey, number> = {
  canteen: 90000,
  transport: 75000,
  uniform: 25000,
}

export const OPTIONAL_FEE_KEYS = Object.keys(OPTIONAL_FEES) as OptionalFeeKey[]

/** Les échéances de l'année, communes à toutes les classes. */
export const DUE_DATES: Record<FeeLineKey, string> = {
  registration: '2024-09-02',
  t1: '2024-09-30',
  general: '2024-09-30',
  t2: '2025-01-15',
  t3: '2025-04-30',
  canteen: '2024-09-30',
  transport: '2024-09-30',
  uniform: '2024-09-30',
}

export type ClassLabel = '6ème A' | '3ème B' | 'Terminale D'

/** La grille des frais par classe, en FCFA. */
export const FEE_GRID: Record<ClassLabel, Record<MandatoryFeeKey, number>> = {
  '6ème A': { registration: 35000, t1: 75000, t2: 85000, t3: 55000, general: 25000 },
  '3ème B': { registration: 35000, t1: 75000, t2: 85000, t3: 75000, general: 25000 },
  'Terminale D': { registration: 35000, t1: 75000, t2: 80000, t3: 70000, general: 25000 },
}

export const CLASS_LABELS = Object.keys(FEE_GRID) as ClassLabel[]

export type Student = {
  id: string
  matricule: string
  firstName: string
  name: string
  schoolClass: ClassLabel
  guardian: string
  phone: string
  /** Ce qui a été réglé sur chaque ligne de frais. */
  paid: Record<MandatoryFeeKey, number> & Partial<Record<OptionalFeeKey, number>>
  /** Les frais facultatifs choisis à l'inscription. */
  optionalFees?: OptionalFeeKey[]
  pending?: boolean
}

export const STUDENTS: Student[] = [
  {
    id: 'senami',
    matricule: 'CEG-24-0318',
    firstName: 'Sènami',
    name: 'Houénou',
    schoolClass: '3ème B',
    guardian: 'Mawuli Houénou',
    phone: '+229 96 10 45 22',
    paid: { registration: 35000, t1: 75000, t2: 45000, t3: 30000, general: 25000 },
  },
  {
    id: 'kossi',
    matricule: 'CEG-24-0472',
    firstName: 'Kossi',
    name: 'Houénou',
    schoolClass: '6ème A',
    guardian: 'Mawuli Houénou',
    phone: '+229 96 10 45 22',
    paid: { registration: 35000, t1: 75000, t2: 0, t3: 0, general: 0 },
  },
  {
    id: 'adjovi',
    matricule: 'CEG-24-0127',
    firstName: 'Adjovi',
    name: 'Agbodjan',
    schoolClass: 'Terminale D',
    guardian: 'Codjo Agbodjan',
    phone: '+229 97 42 18 06',
    paid: { registration: 35000, t1: 75000, t2: 80000, t3: 70000, general: 25000 },
  },
  {
    id: 'codjo',
    matricule: 'CEG-24-0203',
    firstName: 'Codjo',
    name: 'Hountondji',
    schoolClass: 'Terminale D',
    guardian: 'Émilie Hountondji',
    phone: '+229 91 08 33 14',
    paid: { registration: 35000, t1: 70000, t2: 80000, t3: 0, general: 0 },
  },
  {
    id: 'koffi',
    matricule: 'CEG-24-0356',
    firstName: 'Koffi',
    name: 'Dossou',
    schoolClass: '3ème B',
    guardian: 'Séraphine Dossou',
    phone: '+229 97 63 29 41',
    paid: { registration: 35000, t1: 40000, t2: 0, t3: 0, general: 0 },
  },
  {
    id: 'grace',
    matricule: 'CEG-24-0411',
    firstName: 'Grâce',
    name: 'Aïssi',
    schoolClass: '6ème A',
    guardian: 'Marcellin Aïssi',
    phone: '+229 95 27 61 80',
    paid: { registration: 35000, t1: 75000, t2: 85000, t3: 55000, general: 25000 },
  },
]

export type Operator = 'MTN MoMo' | 'Moov Money' | 'Espèces'

export type Payment = {
  reference: string
  date: string // ISO avec heure
  studentId: string
  line: FeeLineKey
  amount: number
  operator: Operator
  status: 'succeeded' | 'pending' | 'failed'
  agent?: string
  /** La répartition du montant sur les lignes (allocations). Absente : tout est allé sur `line`. */
  allocations?: { line: FeeLineKey; amount: number }[]
}

export const PAYMENTS: Payment[] = [
  { reference: 'MOMO-250418-8194', date: '2025-04-18T10:42', studentId: 'senami', line: 't3', amount: 30000, operator: 'MTN MoMo', status: 'succeeded' },
  { reference: 'MOMO-250412-6301', date: '2025-04-12T10:18', studentId: 'adjovi', line: 't3', amount: 50000, operator: 'Moov Money', status: 'succeeded' },
  { reference: 'MOMO-250408-5418', date: '2025-04-08T15:06', studentId: 'grace', line: 't3', amount: 50000, operator: 'MTN MoMo', status: 'succeeded' },
  { reference: 'MOMO-250402-4072', date: '2025-04-02T09:34', studentId: 'koffi', line: 't1', amount: 40000, operator: 'Moov Money', status: 'succeeded' },
  { reference: 'MOMO-250115-4782', date: '2025-01-15T09:16', studentId: 'senami', line: 't2', amount: 45000, operator: 'MTN MoMo', status: 'succeeded' },
  { reference: 'MOMO-241003-2147', date: '2024-10-03T14:08', studentId: 'kossi', line: 't1', amount: 75000, operator: 'Moov Money', status: 'succeeded' },
  { reference: 'MOMO-240928-1259', date: '2024-09-28T11:21', studentId: 'senami', line: 't1', amount: 75000, operator: 'MTN MoMo', status: 'succeeded' },
  { reference: 'ESP-240902-0031', date: '2024-09-02T08:40', studentId: 'senami', line: 'registration', amount: 35000, operator: 'Espèces', status: 'succeeded', agent: 'Sophie Adéoti' },
  { reference: 'ESP-240902-0032', date: '2024-09-02T08:44', studentId: 'kossi', line: 'registration', amount: 35000, operator: 'Espèces', status: 'succeeded', agent: 'Sophie Adéoti' },
  { reference: 'ESP-240927-0058', date: '2024-09-27T09:12', studentId: 'senami', line: 'general', amount: 25000, operator: 'Espèces', status: 'succeeded', agent: 'Sophie Adéoti' },
]

export type RefundStatus = 'requested' | 'approved' | 'processed' | 'rejected'

export type Refund = {
  reference: string
  date: string
  guardian: string
  studentId: string
  payment: string
  amount: number
  reason: string
  status: RefundStatus
  /** Qui a créé la demande : cette personne ne peut pas l'approuver (403 dans le contrat). */
  requestedBy: string
  decision?: { by: string; date: string; note?: string }
  /** Le virement au parent, avec la référence de l'opérateur (provider_ref). */
  transfer?: { by: string; date: string; providerRef: string }
}

export const REFUNDS: Refund[] = [
  { reference: 'RMB-0259', date: '2025-04-22', guardian: 'Mawuli Houénou', studentId: 'kossi', payment: 'MOMO-241003-2147', amount: 20000, reason: 'Double débit constaté sur le relevé MTN du parent.', status: 'requested', requestedBy: 'Armand Gbaguidi' },
  { reference: 'RMB-0258', date: '2025-04-09', guardian: 'Mawuli Houénou', studentId: 'senami', payment: 'MOMO-250115-4782', amount: 25000, reason: 'Sortie pédagogique annulée, participation à rendre.', status: 'requested', requestedBy: 'Denise Ahouansou' },
  { reference: 'RMB-0257', date: '2025-04-16', guardian: 'Codjo Agbodjan', studentId: 'adjovi', payment: 'MOMO-250412-6301', amount: 15000, reason: 'Trop-perçu sur la tranche 3.', status: 'approved', requestedBy: 'Armand Gbaguidi', decision: { by: 'Denise Ahouansou', date: '2025-04-17' } },
  { reference: 'RMB-0254', date: '2025-04-09', guardian: 'Marcellin Aïssi', studentId: 'grace', payment: 'MOMO-250408-5418', amount: 35000, reason: 'Changement d’établissement en cours d’année.', status: 'processed', requestedBy: 'Armand Gbaguidi', decision: { by: 'Denise Ahouansou', date: '2025-04-10' }, transfer: { by: 'Armand Gbaguidi', date: '2025-04-10', providerRef: 'TRF-MTN-250410-1742' } },
  { reference: 'RMB-0249', date: '2025-04-03', guardian: 'Séraphine Dossou', studentId: 'koffi', payment: 'MOMO-250402-4072', amount: 20000, reason: 'Demande sans justificatif.', status: 'rejected', requestedBy: 'Armand Gbaguidi', decision: { by: 'Denise Ahouansou', date: '2025-04-04', note: 'Aucun double débit sur le relevé opérateur.' } },
]

/** Les recettes encaissées, mois par mois, en FCFA. Le registre du comptable. */
export const REVENUE: { month: string; amount: number }[] = [
  { month: 'Mai', amount: 10_400_000 },
  { month: 'Juin', amount: 14_500_000 },
  { month: 'Juil.', amount: 8_900_000 },
  { month: 'Août', amount: 18_600_000 },
  { month: 'Sept.', amount: 16_500_000 },
  { month: 'Oct.', amount: 22_100_000 },
  { month: 'Nov.', amount: 15_000_000 },
  { month: 'Déc.', amount: 18_000_000 },
  { month: 'Janv.', amount: 23_700_000 },
  { month: 'Févr.', amount: 20_400_000 },
  { month: 'Mars', amount: 17_300_000 },
  { month: 'Avr.', amount: 21_000_000 },
]

export const USERS = [
  { name: 'Denise Ahouansou', role: 'Administratrice', access: 'Tout, décision sur les remboursements' },
  { name: 'Armand Gbaguidi', role: 'Comptable', access: 'Paiements, impayés, demandes de remboursement' },
  { name: 'Sophie Adéoti', role: 'Secrétariat', access: 'Élèves, inscriptions, encaissement espèces' },
  { name: 'Mawuli Houénou', role: 'Parent', access: 'Ses deux enfants, paiements Mobile Money' },
]
