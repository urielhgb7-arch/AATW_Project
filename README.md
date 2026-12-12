# Module de gestion de la scolarité

Monorepo du projet : API Laravel (`backend/`) et SPA React (`frontend/`).
Le plan de développement complet est dans `docs/Plan_developpement_gestion_scolarite.pdf`.

## Arborescence

```text
scolarite/
├── backend/                 # API Laravel
├── frontend/                # SPA React
├── docs/                    # OpenAPI, UML, décisions
├── docker/                  # Dockerfiles PHP, Nginx
├── .github/workflows/       # CI : lint, tests, build
├── docker-compose.yml       # postgres, redis, mailpit, api, worker
└── README.md
```

## Démarrage

Installation, règles communes, branches, commits et PR : voir **[CONTRIBUTING.md](CONTRIBUTING.md)**.

En bref : PHP 8.4, PostgreSQL uniquement, `docker compose up -d`, puis dans `backend/` :
`composer install`, `cp .env.example .env`, `php artisan key:generate`, `php artisan migrate`, `php artisan test`.

## Équipes et dossiers

| Équipe | Dossiers principaux |
| --- | --- |
| Backend | `backend/app/Models`, `Services/Fees`, `Services/Payments`, `Services/Refunds`, `Services/Stats`, `Http/` |
| Intégrations | `backend/app/Services/MobileMoney`, `Http/Controllers/Webhooks`, `Jobs`, `Notifications` |
| Frontend | `frontend/src/` |
| QA, DevOps | `.github/workflows`, `docker/`, `backend/tests`, `frontend/tests/e2e`, `backend/database/seeders` |

## Non livré

État au 12 décembre 2026. Le détail de chaque story est dans `docs/us/`.

| US | Ce qui manque |
| --- | --- |
| US-41 | L'espace parent (US-31, PR #59) n'est pas routé : le parcours mobile 360 px ne couvre encore que la connexion et l'accueil. |
| US-42 | Cloche de notifications : PR séparée (`feature/us-42-cloche-notifications`). |
| US-44 | Mise en production : guide de déploiement et image Docker de l'API (PR #38). |
