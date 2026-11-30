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
├── docker-compose.yml       # app, mysql, redis, mailpit
└── README.md
```

## Démarrage (jour 1)

Les fichiers `.gitkeep` ne servent qu'à garder les dossiers vides dans Git.

1. **Backend** : générer Laravel dans un dossier temporaire, puis copier son contenu dans `backend/`
   sans écraser les dossiers déjà créés :
   `composer create-project laravel/laravel tmp-backend` puis copier `tmp-backend/*` dans `backend/`.
   Ajouter ensuite `composer require laravel/sanctum spatie/laravel-permission maatwebsite/excel barryvdh/laravel-dompdf`.
2. **Frontend** : `npm create vite@latest tmp-frontend -- --template react-ts`, copier son contenu
   dans `frontend/`, puis `npm install react-router-dom @tanstack/react-query axios react-hook-form zod msw`.
3. Écrire `docs/openapi.yaml` (story US-01) avant le soir du jour 2.

## Équipes et dossiers

| Équipe | Dossiers principaux |
| --- | --- |
| Backend | `backend/app/Models`, `Services/Fees`, `Services/Payments`, `Services/Refunds`, `Services/Stats`, `Http/` |
| Intégrations | `backend/app/Services/MobileMoney`, `Http/Controllers/Webhooks`, `Jobs`, `Notifications` |
| Frontend | `frontend/src/` |
| QA, DevOps | `.github/workflows`, `docker/`, `backend/tests`, `frontend/tests/e2e`, `backend/database/seeders` |
