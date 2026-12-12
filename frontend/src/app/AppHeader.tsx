import { Link } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { NotificationBell } from '@/features/notifications/components/NotificationBell';
import { getToken } from '@/lib/token';
import { paths } from '@/routes/paths';

/** En-tête des pages connectées : nom de l'utilisateur et cloche (US-42). */
export function AppHeader() {
  const hasToken = getToken() !== null;
  const { data: user } = useMe({ enabled: hasToken });
  if (!hasToken || !user) return null;

  return (
    <header className="app-header">
      <Link to={paths.home}>Scolarité</Link>
      <span className="app-header__user">{user.name}</span>
      <NotificationBell />
    </header>
  );
}
