import { LoginForm } from '../components/LoginForm';
import './login.css';

/** Destination du retour à la connexion (401) et page d'entrée de l'application. */
export function LoginPage() {
  return (
    <main className="login-page">
      <section className="login-panel">
        <div className="login-brand">
          <span className="login-brand-mark" aria-hidden="true">
            LF
          </span>
          <p>
            Complexe scolaire
            <br />
            <strong>Les Flamboyants</strong>
          </p>
        </div>

        <div className="login-content">
          <p className="login-eyebrow">Portail de gestion scolaire</p>
          <h1 className="login-title">Accéder à votre espace</h1>
          <p className="login-lead">Gestion de la scolarité et des paiements.</p>
          <LoginForm />
        </div>

        <p className="login-footer">© {new Date().getFullYear()} Les Flamboyants · Cotonou, Bénin</p>
      </section>

      <aside className="login-visual" aria-label="Présentation">
        <p className="login-visual-text">
          Une gestion claire de la scolarité, au service des familles et de l’équipe pédagogique.
        </p>
        <p className="login-visual-note">Administration scolaire · Paiements MoMo · Suivi des frais</p>
        <span className="login-visual-mark" aria-hidden="true">
          LF
        </span>
      </aside>
    </main>
  );
}
