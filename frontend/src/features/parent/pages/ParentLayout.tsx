import { NavLink, Outlet } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { parentPaths } from '@/routes/paths';

const links = [
  { to: parentPaths.root, label: 'Mes enfants', end: true },
  { to: parentPaths.history, label: 'Historique', end: false },
  { to: parentPaths.profile, label: 'Profil', end: false },
];

/** Enveloppe de l'espace parent : réservé au rôle guardian, avec la navigation entre ses pages. */
export function ParentLayout() {
  const { data: user, isPending } = useMe();
  if (isPending) return <p role="status">Chargement…</p>;
  // Le serveur reste l'autorité (403) ; ici on évite d'afficher un espace vide aux autres rôles.
  if (user?.role !== 'guardian') {
    return (
      <main>
        <h1>Espace parent</h1>
        <p role="alert">Cet espace est réservé aux parents.</p>
      </main>
    );
  }
  return (
    <main style={{ maxWidth: 860, margin: '0 auto', padding: 16 }}>
      <nav aria-label="Espace parent" style={{ display: 'flex', gap: 16, flexWrap: 'wrap', marginBottom: 16 }}>
        {links.map((link) => (
          <NavLink key={link.to} to={link.to} end={link.end} style={({ isActive }) => ({ fontWeight: isActive ? 700 : 400 })}>
            {link.label}
          </NavLink>
        ))}
      </nav>
      <Outlet />
    </main>
  );
}
