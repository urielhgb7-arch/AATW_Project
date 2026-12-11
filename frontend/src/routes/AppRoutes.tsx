import { lazy, Suspense } from 'react';
import { Navigate, useRoutes, type RouteObject } from 'react-router-dom';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { ChildrenPage } from '@/features/parent/pages/ChildrenPage';
import { ChildStatementPage } from '@/features/parent/pages/ChildStatementPage';
import { HistoryPage } from '@/features/parent/pages/HistoryPage';
import { ParentLayout } from '@/features/parent/pages/ParentLayout';
import { ProfilePage } from '@/features/parent/pages/ProfilePage';
import { AcademicYearsPage } from '@/features/settings/pages/AcademicYearsPage';
import { ClassesPage } from '@/features/settings/pages/ClassesPage';
import { FeeSchedulesPage } from '@/features/settings/pages/FeeSchedulesPage';
import { FeeTypesPage } from '@/features/settings/pages/FeeTypesPage';
import { InstallmentPlansPage } from '@/features/settings/pages/InstallmentPlansPage';
import { SettingsLayout } from '@/features/settings/pages/SettingsLayout';
import { HomePage } from './HomePage';
import { NotFoundPage } from './NotFoundPage';
import { parentPaths, paths, settingsPaths } from './paths';

// Recharts est lourd : la page n'est chargée qu'à l'ouverture du tableau de bord.
const DashboardPage = lazy(() => import('@/features/stats/pages/DashboardPage').then((module) => ({ default: module.DashboardPage })));

/** Chaque US d'écran ajoute ses routes ici. La garde RequireRole arrive avec US-08. */
const routes: RouteObject[] = [
  { path: paths.home, element: <HomePage /> },
  { path: paths.login, element: <LoginPage /> },
  {
    path: paths.dashboard,
    element: (
      <Suspense fallback={<p role="status">Chargement…</p>}>
        <DashboardPage />
      </Suspense>
    ),
  },
  {
    path: paths.settings,
    element: <SettingsLayout />,
    children: [
      { index: true, element: <Navigate to={settingsPaths.years} replace /> },
      { path: settingsPaths.years, element: <AcademicYearsPage /> },
      { path: settingsPaths.classes, element: <ClassesPage /> },
      { path: settingsPaths.feeTypes, element: <FeeTypesPage /> },
      { path: settingsPaths.feeSchedules, element: <FeeSchedulesPage /> },
      { path: settingsPaths.installmentPlans, element: <InstallmentPlansPage /> },
    ],
  },
  {
    path: parentPaths.root,
    element: <ParentLayout />,
    children: [
      { index: true, element: <ChildrenPage /> },
      { path: parentPaths.child, element: <ChildStatementPage /> },
      { path: 'historique', element: <HistoryPage /> },
      { path: 'profil', element: <ProfilePage /> },
    ],
  },
  { path: '*', element: <NotFoundPage /> },
];

export function AppRoutes() {
  return useRoutes(routes);
}
