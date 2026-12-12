import { Link } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { parentPaths, paths } from './paths';

export function HomePage() {
  const { data: user, isPending, isError } = useMe();

  return (
    <main>
      <h1>Gestion de la scolarité</h1>
      {isPending && <p role="status">Chargement…</p>}
      {isError && <p role="alert">Impossible de joindre l’API.</p>}
      {user && (
        <p>
          Connecté : {user.name} ({user.role})
        </p>
      )}
      {user && user.role !== 'guardian' && (
        <nav aria-label="Accès rapides">
          <Link to={paths.settings}>Paramètres</Link>
          {(user.role === 'admin' || user.role === 'secretary') && (
            <>
              {' · '}
              <Link to={paths.newEnrollment}>Inscrire un élève</Link>
            </>
          )}
          {(user.role === 'admin' || user.role === 'accountant') && (
            <>
              {' · '}
              <Link to={paths.refunds}>Remboursements</Link>
            </>
          )}
        </nav>
      )}
      {user?.role === 'guardian' && <Link to={parentPaths.root}>Mon espace parent</Link>}
    </main>
  );
}
