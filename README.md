# Module de gestion de la scolarité

Application de gestion de la scolarité d'une école : référentiels, élèves et parents, inscriptions et
frais, paiements en espèces et par Mobile Money, remboursements, relances, notifications,
statistiques et journal d'audit.

Monorepo : API **Laravel 13** (PHP 8.4, PostgreSQL) dans `backend/` et SPA **React 18** (TypeScript,
Vite, TanStack Query, MSW) dans `frontend/`. Le contrat d'API `docs/openapi.yaml` (version 1.1.0) fait foi.

| Document | Contenu |
| --- | --- |
| [docs/rapport-developpement.md](docs/rapport-developpement.md) | Rapport du projet : équipe, chronologie, état des 44 stories, ce qui fonctionne et ce qui manque. |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Règles communes, branches, commits, pull requests. |
| [docs/us/](docs/us/README.md) | Un rapport par user story. |
| [docs/openapi.yaml](docs/openapi.yaml) | Contrat de l'API. |
| [docs/deploiement.md](docs/deploiement.md) | Mise en production avec Docker. |

## Fonctionnalités

| Rôle | Ce qu'il peut faire |
| --- | --- |
| `admin` | Tout : paramétrage, inscriptions, encaissements, approbation des remboursements, statistiques, journal d'audit, lancement manuel des rappels. |
| `accountant` (comptable) | Encaissements, remboursements (demande et traitement), statistiques, tableau de bord, historique des notifications. |
| `secretary` (secrétariat) | Paramétrage, élèves et parents, inscriptions (assistant en trois étapes). |
| `guardian` (parent) | Espace parent : enfants, relevé de chaque enfant, paiement Mobile Money, historique et reçus, notifications. |

Règles métier importantes :

- Montants **entiers en FCFA**. Toute écriture sur l'argent est tracée dans un journal d'audit en ajout seul.
- Un paiement est réparti sur les lignes de frais dans une transaction, avec un ordre de verrous commun ;
  un paiement Mobile Money n'est imputé qu'après vérification auprès de l'opérateur.
- Les frais échus passent en retard chaque nuit ; des rappels partent à J-7 et J-2.
- Les statistiques répondent 503 plutôt que d'afficher des chiffres faux si les données sont incohérentes.

## Lancer le projet

### Prérequis

| Outil | Version |
| --- | --- |
| Docker et Docker Compose v2 | pour PostgreSQL, Redis, Mailpit (et, au choix, l'API) |
| PHP | 8.4 avec `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `zip`, `bcmath` (sans Docker pour l'API) |
| Composer | 2.x |
| Node.js | 22 LTS |

### 1. Services et API

**Option A — tout en Docker (le plus simple)**

```bash
git clone https://github.com/urielhgb7-arch/AATW_Project.git
cd AATW_Project
docker compose up -d          # postgres, redis, mailpit, api (port 8000) et worker
docker compose exec api php artisan db:seed   # rôles, un compte par rôle et données de démonstration
```

Au premier lancement, le service `api` installe les dépendances Composer, crée `backend/.env`, génère
la clé et applique les migrations (une à deux minutes). Vérifier : http://localhost:8000/api/v1/ping.

**Option B — API lancée avec le PHP de la machine**

```bash
docker compose up -d postgres redis mailpit
cd backend
composer install
cp .env.example .env          # renseigner DB_PASSWORD=secret (mot de passe du PostgreSQL de Docker)
php artisan key:generate
php artisan migrate --seed
php artisan serve             # http://localhost:8000/api/v1/ping
php artisan queue:work        # dans un autre terminal : e-mails, notifications, relances MoMo
```

Sans Docker du tout : créer les bases `scolarite` et `scolarite_test` dans un PostgreSQL local et
renseigner son mot de passe dans `backend/.env`.

**Tâches planifiées** (passage en retard à minuit, rappels de 8 h à 20 h) : `php artisan schedule:work`,
ou `docker compose exec api php artisan schedule:work`. Les e-mails sont visibles dans Mailpit :
http://localhost:8025.

### 2. Application web

```bash
cd frontend
npm ci
cp .env.example .env          # VITE_API_URL=http://localhost:8000/api/v1
npm run dev                   # http://localhost:5173
```

**Sans backend**, l'API peut être simulée à partir du contrat :
`VITE_API_MOCK=true npm run dev` (sous PowerShell : `$env:VITE_API_MOCK='true'; npm run dev`).

### 3. Comptes de démonstration

| Contexte | Identifiants | Mot de passe |
| --- | --- | --- |
| API réelle, après `db:seed` | `admin@example.com`, `accountant@example.com`, `secretary@example.com`, `guardian@example.com` | `password` |
| API réelle, parents de démonstration | `parent001@parents.test`, `parent002@parents.test`… | `password` |
| API simulée (`VITE_API_MOCK=true`) | `admin@lesflamboyants.bj`, `compta@lesflamboyants.bj`, `secretariat@lesflamboyants.bj`, `parent@lesflamboyants.bj` | `admin2025`, `compta2025`, `secretariat2025`, `parent2025` |

Ces comptes n'existent que pour le développement : ne jamais lancer `db:seed` sans `--class` en
production (voir `docs/deploiement.md`).

Après la connexion, chaque rôle arrive sur sa page : tableau de bord (admin, comptable), assistant
d'inscription (secrétariat), espace parent (parent).

## Tests

```bash
# Backend : PostgreSQL obligatoire. Les tests de concurrence exigent de confirmer une base jetable.
cd backend
export US23_TEST_DATABASE=scolarite_test
export US23_TEST_CLUSTER_ID=$(docker compose exec -T postgres psql -U postgres -tAc "select system_identifier from pg_control_system()")
export US23_TEST_DISPOSABLE=I_CONFIRMED
vendor/bin/pint --test
php -d memory_limit=1G vendor/bin/phpunit

# Frontend
cd frontend
npm run lint && npm test && npm run build
npx playwright install chromium && npm run e2e   # projets desktop et mobile-360
```

La CI GitHub Actions rejoue tout cela sur chaque pull request, sur PostgreSQL 16, et vérifie en plus
le démarrage de la pile Docker et la construction des images de production.

## Arborescence

```text
.
├── backend/                 # API Laravel (routes : backend/routes/api.php, servies sous /api/v1)
│   ├── app/Services/        # Fees, Payments, Refunds, Cash, MobileMoney, Notifications, Stats
│   └── tests/               # PHPUnit (Feature, Unit)
├── frontend/                # SPA React (src/features/<domaine>, tests e2e dans tests/e2e)
├── docs/                    # Contrat OpenAPI, rapports par US, rapport du projet, déploiement
├── docker/                  # Images PHP (développement et production), Nginx, init PostgreSQL
├── docker-compose.yml       # Développement : postgres, redis, mailpit, api, worker
├── docker-compose.prod.yml  # Production : postgres, redis, api, worker, scheduler, web
└── .github/workflows/ci.yml # CI : backend, frontend, e2e, Docker
```

## Non livré

État au 12 décembre 2026. Détails au § 7 de [docs/rapport-developpement.md](docs/rapport-developpement.md).

| Sujet | Ce qui manque |
| --- | --- |
| Mise en production | Aucun déploiement public. **Bloquant :** pas de pilote Mobile Money de production (seulement `fake`, refusé en production, et la sandbox). |
| Exports Excel (US-35) | `GET /stats/export` non servi. |
| Frais d'une inscription (US-14 / US-16) | `GET/POST /enrollments/{id}/fees` et `PATCH /fees/{id}/waive` non servis. |
| Modèles de messages (US-39) | `GET/PATCH /notification-templates` non servis. |
| Écrans du personnel (US-21 / US-32) | Écran de caisse non branché, pas de liste d'élèves ni de relevé côté personnel. |
| SMS (US-06) | Pilote `log` uniquement. |
