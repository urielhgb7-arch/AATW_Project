import { useMe } from '@/features/auth/api';
import { formatAmount } from '@/lib/format';
import { useChildrenEnrollments } from '../api';
import { ChildCard } from '../components/ChildCard';
import { Alert } from '../components/ui';

/** Accueil du parent : une carte par enfant inscrit. */
export function ChildrenPage() {
  const { data: user } = useMe();
  const enrollments = useChildrenEnrollments();
  const active = (enrollments.data ?? []).filter((enrollment) => enrollment.status !== 'cancelled');
  const familyRemaining = active.reduce((sum, enrollment) => sum + (enrollment.balance ?? 0), 0);

  return (
    <>
      <h1>Mes enfants</h1>
      {enrollments.isPending && <p role="status">Chargement…</p>}
      {enrollments.isError && <Alert>Impossible de charger vos enfants. Réessayez.</Alert>}
      {enrollments.data && active.length === 0 && <p>Aucun enfant inscrit pour le moment.</p>}
      {active.length > 0 && (
        <>
          <p>
            Reste à régler pour la famille : <strong>{formatAmount(familyRemaining)}</strong>
          </p>
          <ul style={{ listStyle: 'none', padding: 0, display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(280px, 1fr))', gap: 16 }}>
            {active.map((enrollment) => (
              <ChildCard key={enrollment.id} enrollment={enrollment} phone={user?.phone} />
            ))}
          </ul>
        </>
      )}
    </>
  );
}
