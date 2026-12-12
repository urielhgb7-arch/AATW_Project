import type { ReactNode } from 'react'
import { BackOfficeLayout, GuardianLayout, type NavLink } from '../components/layout/Layouts'
import { StoreProvider, useStore, useRoute } from '../lib/store'
import SmoothScroll from '../components/motion/SmoothScroll'
import LoginPage from '../features/auth/pages/LoginPage'
import { HomePage, FeesPage, HistoryPage, ProfilePage } from '../features/guardian/pages/GuardianPages'
import { OverduePage, PaymentsPage, SettingsPage, RefundsPage, DashboardPage } from '../features/backoffice/pages/BackOfficePages'
import { StudentsPage, CashPaymentPage } from '../features/secretary/pages/SecretaryPages'
import { balance } from '../lib/finance'

const GUARDIAN_LINKS: NavLink[] = [
  { path: '/parent', label: 'Accueil', icon: 'students' },
  { path: '/parent/frais', label: 'Frais', icon: 'receipt' },
  { path: '/parent/historique', label: 'Historique', icon: 'clock' },
  { path: '/parent/profil', label: 'Profil', icon: 'gear' },
]

const GUARDIAN_PAGES: Record<string, () => ReactNode> = {
  '/parent': () => <HomePage />,
  '/parent/frais': () => <FeesPage />,
  '/parent/historique': () => <HistoryPage />,
  '/parent/profil': () => <ProfilePage />,
}

// L'adresse reste en français, comme /connexion dans le socle ; le rôle, lui, suit le contrat.
const BACK_OFFICE = [
  { role: 'accountant', base: '/comptabilite' },
  { role: 'admin', base: '/administration' },
] as const

function AppRoutes() {
  const route = useRoute()
  const { refunds, students } = useStore()
  const toDecide = refunds.filter((r) => r.status === 'requested').length
  const overdue = students.filter((e) => !e.pending && balance(e).overdueAmount > 0).length

  if (route.startsWith('/secretariat')) {
    const [, , screen, studentId] = route.split('/')
    const active = screen === 'encaissement' ? '/secretariat/encaissement' : '/secretariat'
    return (
      <BackOfficeLayout
        role="secretary"
        title="Secrétariat"
        active={active}
        links={[
          { path: '/secretariat', label: 'Élèves', icon: 'students' },
          { path: '/secretariat/encaissement', label: 'Encaissement espèces', icon: 'cash' },
        ]}
      >
        {active === '/secretariat' ? <StudentsPage /> : <CashPaymentPage key={studentId ?? 'guichet'} studentId={studentId} />}
      </BackOfficeLayout>
    )
  }

  for (const { role, base } of BACK_OFFICE) {
    if (!route.startsWith(base)) continue
    const screen = route.slice(base.length) || ''
    const links: NavLink[] = [
      { path: base, label: 'Tableau de bord', icon: 'chart' },
      { path: `${base}/paiements`, label: 'Paiements', icon: 'card' },
      { path: `${base}/impayes`, label: 'Impayés', icon: 'alert', count: role === 'accountant' ? overdue : undefined },
      {
        path: `${base}/remboursements`,
        label: 'Remboursements',
        icon: 'refund',
        count: role === 'admin' ? toDecide : undefined,
      },
    ]
    if (role === 'admin') links.push({ path: `${base}/parametres`, label: 'Paramètres', icon: 'gear' })
    const active = links.some((l) => l.path === base + screen) ? base + screen : base
    const pages: Record<string, ReactNode> = {
      [base]: <DashboardPage role={role} />,
      [`${base}/paiements`]: <PaymentsPage />,
      [`${base}/impayes`]: <OverduePage />,
      [`${base}/remboursements`]: <RefundsPage role={role} />,
      [`${base}/parametres`]: <SettingsPage />,
    }
    return (
      <BackOfficeLayout role={role} title={role === 'admin' ? 'Direction' : 'Comptabilité'} active={active} links={links}>
        {pages[active]}
      </BackOfficeLayout>
    )
  }

  if (route.startsWith('/parent')) {
    const active = GUARDIAN_PAGES[route] ? route : '/parent'
    return (
      <GuardianLayout links={GUARDIAN_LINKS} active={active}>
        {GUARDIAN_PAGES[active]()}
      </GuardianLayout>
    )
  }
  return <LoginPage />
}

export default function App() {
  return (
    <StoreProvider>
      <SmoothScroll>
        <AppRoutes />
      </SmoothScroll>
    </StoreProvider>
  )
}

