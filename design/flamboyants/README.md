# Maquette « Les Flamboyants »

Maquette interactive des quatre espaces du portail (parent, secrétariat, comptabilité, direction),
en React 18, TypeScript et Vite. Elle sert de référence visuelle pour les écrans d'US-08 à US-42 ;
elle ne parle pas à l'API : ses données sont dans `src/mocks/school.ts` et tous les chiffres affichés
en sont recalculés (`src/lib/finance.ts`).

```bash
cd design/flamboyants
npm ci
npm run dev        # http://localhost:5195
npm run build      # vérification des types puis build
```

## Arborescence

Calquée sur le socle de la SPA (`frontend/src`, US-07) pour que les écrans s'y reportent sans tout renommer.

| Dossier | Contenu |
| --- | --- |
| `src/app/` | `App.tsx` : le routage par espace |
| `src/features/<module>/pages/` | `auth` (connexion), `guardian`, `secretary`, `backoffice` (comptabilité et direction) |
| `src/features/payments/components/` | la modale de paiement Mobile Money |
| `src/components/ui/` | `Icon`, `Flower`, `Receipt`, et `primitives.tsx` (`Modal`, `StatusBadge`, `PageHeader`...) |
| `src/components/layout/` | les gabarits back-office et parent |
| `src/components/motion/` | les animations (`Curtain`, `Reveal`, `Counter`, `SplitTitle`...) |
| `src/lib/` | `finance.ts` (soldes, retards), `store.tsx` (état partagé), `timing.ts`, `labels.ts` |
| `src/mocks/school.ts` | les données de démonstration |

## Conventions reprises du dépôt

- Code en anglais : identifiants, rôles et statuts suivent `docs/openapi.yaml`
  (`admin`, `accountant`, `secretary`, `guardian` ; `paid`, `overdue`, `succeeded`, `requested`...).
- Les libellés français ne servent qu'à l'affichage : `src/lib/labels.ts` (`STATUS_LABELS`).
- Les adresses restent en français, comme `/connexion` dans le socle : `#/comptabilite`, `#/administration`,
  `#/secretariat`, `#/parent`. Les classes CSS et les paramètres de vérification aussi.

## Règles métier reprises du contrat

- **Frais généraux facultatifs (US-16)** : cantine, transport et tenue se cochent à l'étape 3 de l'inscription
  (`optional_fee_type_ids`) ; ils deviennent des lignes du dossier et sont listés dans Paramètres, Frais et tranches.
- **Remboursement** : demandé, puis approuvé ou refusé par la direction (motif obligatoire), puis versé avec la
  référence du virement (`/refunds/{id}/process`, `provider_ref`), par la direction ou la comptabilité.
  Qui a créé la demande ne peut pas l'approuver (403 dans le contrat) : voir RMB-0258, créée par la direction.
- **Répartition d'un paiement** : un règlement qui dépasse la ligne choisie descend sur les suivantes ; la répartition
  est gardée sur le paiement (`allocations`) et imprimée sur le reçu.

## Figer un état pour le regarder

| Adresse | État |
| --- | --- |
| `?t=9#/comptabilite` | saute l'ouverture animée |
| `?modale=momo&etape=attente#/parent` | paiement en attente de validation (`succes`, `delai`, `annule`) |
| `?modale=inscription&pas=2#/secretariat` | assistant d'inscription, étape 2 |
| `?tiroir=dossier#/secretariat` | dossier d'un élève |
| `?modale=decision#/administration/remboursements` | décision sur un remboursement |
| `?erreur=1`, `?theme=sombre` | erreur de chargement, thème sombre |
