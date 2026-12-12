import { paths } from '@/routes/paths';
import type { Role } from '@/types';

/** Page d'accueil de chaque rôle, utilisée après la connexion et quand un rôle ouvre une page qui ne lui est pas destinée. */
export const roleHome: Record<Role, string> = {
  admin: paths.dashboard,
  // /caisse et /eleves n'ont pas encore d'écran : on envoie vers une page existante et autorisée.
  accountant: paths.dashboard,
  secretary: paths.newEnrollment,
  guardian: paths.parent,
};

export function homeForRole(role: Role | undefined): string {
  return role ? roleHome[role] : paths.home;
}
