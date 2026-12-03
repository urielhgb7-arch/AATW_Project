import { lazy, Suspense } from 'react';
import { useRoutes, type RouteObject } from 'react-router-dom';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { HomePage } from './HomePage';
import { NotFoundPage } from './NotFoundPage';
import { paths } from './paths';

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
  { path: '*', element: <NotFoundPage /> },
];

export function AppRoutes() {
  return useRoutes(routes);
}
