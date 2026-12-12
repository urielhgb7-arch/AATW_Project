import { useMe } from '@/features/auth/api';

/**
 * Coordonnées du parent connecté. Le contrat ne donne au parent que /auth/me (nom, e-mail, téléphone) :
 * GET et PUT /guardians/{id} sont réservés au secrétariat, donc aucune modification ici.
 */
export function ProfilePage() {
  const { data: user, isPending, isError } = useMe();
  return (
    <>
      <h1>Mon profil</h1>
      {isPending && <p role="status">Chargement…</p>}
      {isError && <p role="alert">Impossible de charger votre profil. Réessayez.</p>}
      {user && (
        <>
          <dl style={{ display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '4px 16px' }}>
            <dt>Nom</dt>
            <dd style={{ margin: 0 }}>{user.name ?? '—'}</dd>
            <dt>Adresse e-mail</dt>
            <dd style={{ margin: 0 }}>{user.email ?? '—'}</dd>
            <dt>Téléphone</dt>
            <dd style={{ margin: 0 }}>{user.phone ?? '—'}</dd>
          </dl>
          <p>Pour modifier vos coordonnées ou votre numéro Mobile Money, adressez-vous au secrétariat.</p>
        </>
      )}
    </>
  );
}
