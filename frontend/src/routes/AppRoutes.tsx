import { useRoutes, type RouteObject } from 'react-router-dom';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { HomePage } from './HomePage';
import { NotFoundPage } from './NotFoundPage';
import { paths } from './paths';

/** Chaque US d'écran ajoute ses routes ici. La garde RequireRole arrive avec US-08. */
const routes: RouteObject[] = [
  { path: paths.home, element: <HomePage /> },
  { path: paths.login, element: <LoginPage /> },
  { path: '*', element: <NotFoundPage /> },
];

export function AppRoutes() {
  return useRoutes(routes);
}
