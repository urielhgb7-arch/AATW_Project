# Contribuer au module de gestion de la scolarité

Ce fichier est la référence commune de l'équipe. Il sert aussi de guide de reprise : une personne
(ou un agent) qui arrive sur une branche lit ce fichier, puis le rapport de son US dans `docs/us/`.

## 1. Prérequis

| Outil | Version | Vérification |
| --- | --- | --- |
| PHP | **8.4 ou plus** (exigé par `composer.lock`) avec `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `zip` | `php -v` et `php -m` |
| Composer | 2.x | `composer -V` |
| PostgreSQL | 14 ou plus (Docker fournit la 16) | `psql --version` |
| Node.js | 22 LTS (frontend) | `node -v` |
| Git | 2.40 ou plus | `git --version` |

## 2. Installation locale

```bash
git clone https://github.com/urielhgb7-arch/AATW_Project.git
cd AATW_Project
docker compose up -d                 # PostgreSQL (scolarite + scolarite_test), Redis, Mailpit
cd backend
composer install
cp .env.example .env                 # puis renseigner DB_PASSWORD (secret avec Docker)
php artisan key:generate
php artisan migrate
php artisan test
php artisan serve                    # API sur http://localhost:8000/api/v1/ping
```

Tout en Docker, sans PHP installé sur la machine :

```bash
docker compose up -d                 # postgres, redis, mailpit, api et worker
docker compose exec api php artisan test
```

Le premier lancement installe les dépendances (une à deux minutes) ; l'API répond ensuite sur
http://localhost:8000/api/v1/ping et le worker traite la file d'attente.

Sans Docker : créer les bases `scolarite` et `scolarite_test` dans votre PostgreSQL local
et mettre votre mot de passe dans `backend/.env`.

## 3. Règles techniques communes

Ces règles viennent des décisions D1 à D6 du document de divergences. Une PR qui les enfreint est refusée.

1. **PostgreSQL uniquement**, partout : développement, tests, CI et recette. Pas de SQLite ni de MySQL.
   Les tests tournent sur `scolarite_test`, qui est vidée à chaque test.
2. **Rôles** : uniquement `admin`, `accountant`, `secretary`, `guardian`, gérés par Spatie.
   Le contrôle passe par `hasRole()`, le middleware `role:` ou une policy, jamais par une colonne.
   Les libellés français ne servent qu'à l'affichage.
3. **Routes** : un seul fichier, `backend/routes/api.php`, servi sous `/api/v1`. Chaque US écrit dans
   sa section. Ne jamais ajouter `Route::prefix('v1')`.
4. **Contrat** : `docs/openapi.yaml` fait foi. Une réponse qui s'en écarte est un bogue.
   Les ressources sont renvoyées sans enveloppe `data` (réglé dans `AppServiceProvider`).
5. **Argent** : montants en entiers, en FCFA. Pas de `float`.
6. **Migrations** : une migration déjà fusionnée sur `develop` ne se modifie plus.
   Tout changement de schéma passe par une nouvelle migration.
7. **Services externes** : passer par les interfaces (`MobileMoneyGateway`, `SmsGateway`).
   Les simulateurs (`fake`, `log`) ne sont autorisés qu'en `local` et `testing`.
8. **Secrets** : rien de réel dans Git. Seul `.env.example` est versionné.

## 4. Branches

Toutes en minuscules, avec des tirets et sans accents. Elles partent de `develop`, sauf `hotfix/`.

| Préfixe | Usage | Exemple |
| --- | --- | --- |
| `feature/us-XX-<sujet>` | Développement d'une US du backlog | `feature/us-17-paiement-momo` |
| `fix/us-XX-<sujet>` | Correction d'une US déjà fusionnée | `fix/us-17-idempotence` |
| `chore/<sujet>` | Travail transversal hors US : socle, CI, outillage | `chore/ossature-socle` |
| `docs/<sujet>` | Documentation seule | `docs/contrat-openapi` |
| `hotfix/<sujet>` | Correction urgente, depuis `main` | `hotfix/webhook-signature` |

`main` = version de démonstration. `develop` = intégration. On ne pousse jamais directement sur ces deux branches.

## 5. Commits

Format : `type(portée): résumé à l'impératif`, en français, 72 caractères au plus.

- **Types** : `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `style`.
- **Portées** : `us-XX`, ou `socle`, `ci`, `contrat`, `deps`.
- **Exemples** : `feat(us-17): initier un paiement MoMo`, `fix(us-02): restreindre la suppression des allocations`, `chore(ci): ajouter PostgreSQL au workflow`.

## 6. Pull requests

1. Avant d'ouvrir la PR : `git fetch` puis `git rebase origin/develop`. La branche ne doit contenir que les commits de son US.
2. Ouvrir la PR vers `develop`, avec pour titre `US-XX — <titre de la story>`. Mettre dans la description le lien vers `docs/us/US-XX.md` et la liste des critères d'acceptation, cochés.
3. La CI doit être verte.
4. Une autre personne que l'auteur relit, puis fusionne.

### Check-list du relecteur

- [ ] Branche rebasée sur le dernier `develop`, sans commits d'autres US.
- [ ] Tests verts sur PostgreSQL. Aucun test désactivé ni ignoré.
- [ ] Rôles conformes à la règle 2.
- [ ] Routes ajoutées dans la bonne section de `routes/api.php` ; `php artisan route:list --path=api` ne montre aucune route perdue.
- [ ] Réponses JSON conformes à `docs/openapi.yaml`.
- [ ] Provider de l'US déclaré dans `bootstrap/providers.php`, s'il y en a un.
- [ ] Au moins un test 403 par route protégée.
- [ ] `vendor/bin/pint --test` passe.

## 7. Reprendre une US en cours

1. Lire ce fichier.
2. Lire `docs/us/US-XX.md` : ce qui existait, ce qui a été corrigé, ce qui reste à faire.
3. Lire la section de l'US dans `docs/openapi.yaml`.
4. `git switch feature/us-XX-...`, `git rebase origin/develop`, puis `php artisan test`.
5. Mettre à jour `docs/us/US-XX.md` à chaque étape significative.
