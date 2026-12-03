import { Navigate, useRoutes, type RouteObject } from 'react-router-dom';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { AcademicYearsPage } from '@/features/settings/pages/AcademicYearsPage';
import { ClassesPage } from '@/features/settings/pages/ClassesPage';
import { FeeSchedulesPage } from '@/features/settings/pages/FeeSchedulesPage';
import { FeeTypesPage } from '@/features/settings/pages/FeeTypesPage';
import { InstallmentPlansPage } from '@/features/settings/pages/InstallmentPlansPage';
import { SettingsLayout } from '@/features/settings/pages/SettingsLayout';
import { HomePage } from './HomePage';
import { NotFoundPage } from './NotFoundPage';
import { paths, settingsPaths } from './paths';

/** Chaque US d'écran ajoute ses routes ici. La garde RequireRole arrive avec US-08. */
const routes: RouteObject[] = [
  { path: paths.home, element: <HomePage /> },
  { path: paths.login, element: <LoginPage /> },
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
  { path: '*', element: <NotFoundPage /> },
];

export function AppRoutes() {
  return useRoutes(routes);
}
