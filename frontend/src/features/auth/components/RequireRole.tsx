import axios from 'axios';
import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { getToken } from '@/lib/token';
import { paths } from '@/routes/paths';
import type { Role } from '@/types';
import { useMe } from '../api';
import { homeForRole } from '../roleHome';

interface RequireRoleProps {
  /** Rôles autorisés ; sans cette liste, tout utilisateur connecté passe. */
  roles?: Role[];
  children: ReactNode;
}

/** Garde de route : non connecté → /connexion ; mauvais rôle → page d'accueil de son rôle. */
export function RequireRole({ roles, children }: RequireRoleProps) {
  const location = useLocation();
  const hasToken = getToken() !== null;
  const { data: user, error, isPending } = useMe({ enabled: hasToken });

  if (!hasToken) return <Navigate to={paths.login} replace />;
  if (isPending) return <p role="status">Chargement…</p>;
  if (error) {
    if (axios.isAxiosError(error) && error.response?.status === 401) return <Navigate to={paths.login} replace />;
    return <p role="alert">Impossible de joindre l’API.</p>;
  }

  if (roles && (!user.role || !roles.includes(user.role))) {
    const home = homeForRole(user.role);
    // Évite une boucle si la page d'accueil du rôle est elle-même refusée.
    if (home === location.pathname) return <p role="alert">Accès refusé.</p>;
    return <Navigate to={home} replace />;
  }

  return <>{children}</>;
}
