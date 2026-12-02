import { useMe } from '@/features/auth/api';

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
    </main>
  );
}
