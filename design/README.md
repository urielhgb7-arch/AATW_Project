# Design — Module de gestion de la scolarité

Maquettes de référence pour les écrans du backlog MVP (US-09). Ce dossier ne contient pas le code de production. Les écrans React sont développés dans `frontend/`.

## Contenu

| Fichier | Rôle |
|---|---|
| `audit-et-architecture.md` | Audit de l'ancienne maquette Figma Make, architecture des écrans par rôle, direction artistique, jeu de données de démo, correspondance avec le backlog |
| `prototype/index.html` | Prototype navigable autonome : back-office par rôle, espace parent mobile, design system |
| `prototype/src/` | Sources du prototype, à assembler avec `build.sh` |

## Ouvrir le prototype

Ouvrir `prototype/index.html` dans un navigateur. Le sélecteur « Connecté en tant que » bascule entre Administrateur, Comptable et Secrétariat. L'onglet « Espace Parent » montre la version mobile.

Comptes de démo (écran de connexion) : mot de passe `flamboyants-demo`.

## Modifier le prototype

Éditer les fichiers de `prototype/src/`, puis régénérer `index.html` :

```sh
sh design/prototype/build.sh
```

## Périmètre

Le prototype couvre uniquement les stories frontend du backlog : US-08, 09, 16, 19, 20, 21, 30, 31, 32, 35, 36, 39, 40, 41 et 42. La correspondance détaillée story par story se trouve dans l'onglet « Présentation » du prototype et dans `audit-et-architecture.md`.

Le jeu de données reprend le périmètre du seeder de démo (US-11) : 6 classes, 150 élèves, 2 années.
