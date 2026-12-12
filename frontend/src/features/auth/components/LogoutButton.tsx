import { useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { clearToken } from '@/lib/token';
import { paths } from '@/routes/paths';
import { useLogout } from '../api';

/** Déconnexion : le jeton local est supprimé même si l'API ne répond pas. */
export function LogoutButton() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const logout = useLogout();

  const onClick = () =>
    logout.mutate(undefined, {
      onSettled: () => {
        clearToken();
        navigate(paths.login, { replace: true });
        queryClient.clear();
      },
    });

  return (
    <button type="button" onClick={onClick} disabled={logout.isPending}>
      Se déconnecter
    </button>
  );
}
