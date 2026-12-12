# Frontend (SPA React)

React 18, TypeScript, Vite, React Router v6, TanStack Query, Axios et MSW.

```bash
npm ci
cp .env.example .env   # VITE_API_MOCK=true pour travailler sans backend
npm run dev            # http://localhost:5173
```

| Commande | Rôle |
| --- | --- |
| `npm run lint` | ESLint, aucun avertissement toléré |
| `npm test` | Vitest |
| `npm run build` | Vérification des types puis build Vite |
| `npm run types:api` | Régénère `src/types/api.d.ts` depuis `docs/openapi.yaml` |

- **API simulée** : `src/mocks/` crée un handler MSW par opération de `docs/openapi.yaml`.
  Les cas propres à une US s'ajoutent dans `src/mocks/handlers.ts`, avant les handlers générés.
- **Client Axios** : `src/lib/api.ts` ajoute le jeton Bearer, renvoie à `/connexion` sur une 401
  et expose `validationErrors()` pour les 422.
- **Nouvel écran** : `src/features/<module>/` (`api.ts`, `pages/`, `components/`), puis la route dans `src/routes/AppRoutes.tsx`.
