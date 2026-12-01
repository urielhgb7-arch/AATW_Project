import { Link } from 'react-router-dom';
import { paths } from './paths';

export function NotFoundPage() {
  return (
    <main>
      <h1>Page introuvable</h1>
      <Link to={paths.home}>Retour à l’accueil</Link>
    </main>
  );
}
