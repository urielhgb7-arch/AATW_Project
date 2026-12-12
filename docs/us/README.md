# Rapports par US

Un fichier par US : ce que demande le backlog, où on en est, ce qui reste à faire et ce qu'il faut savoir avant de coder. Ces fichiers servent de **boussole** : ils suivent le backlog, tiennent compte du travail déjà fait sur le dépôt, et se mettent à jour dans la même PR que le code. À lire après `CONTRIBUTING.md`.

État relevé le 3 décembre 2026 (`develop` = `6d3d338`).

Légende : ✅ fusionnée · 🟢 en partie fusionnée · 🟠 PR ouverte · 🟡 branche sans PR · 🔁 fusionnée puis annulée · ⚪ non commencée.

## Les 44 stories

| US | Story | Responsable | Phase | État | Rapport |
| --- | --- | --- | --- | --- | --- |
| 01 | Contrat OpenAPI | Laurel | 1 | ✅ (C2 à C6 à réappliquer) | [US-01](US-01.md) |
| 02 | Schéma de données | Stane | 1 | ✅ | [US-02](US-02.md) |
| 03 | Connexion (Sanctum) | Elziana | 1 | ⚪ **bloquante** | [US-03](US-03.md) |
| 04 | Rôles et droits | Amos | 1 | ✅ | [US-04](US-04.md) |
| 05 | Interface Mobile Money | Uriel | 1 | ✅ | [US-05](US-05.md) |
| 06 | Mailpit et SMS simulé | Gloria | 1 | ✅ | [US-06](US-06.md) |
| 07 | Socle SPA React | Jean-Eudes | 1 | ✅ | [US-07](US-07.md) |
| 08 | Page de connexion | Armanda | 1 | ⚪ | [US-08](US-08.md) |
| 09 | Maquettes et composants partagés | Fadine | 1 | 🟢 maquettes ; composants ⚪ | [US-07](US-07.md) |
| 10 | CI et Docker | Duvalier | 1 | ✅ CI et Docker (PR #38) | [US-10](US-10.md) |
| 11 | Données de démonstration | Duvalier | 1 | 🟡 | [US-10](US-10.md) |
| 12 | Référentiels | Stane | 2 | 🟠 PR #21 | [US-12](US-12.md) |
| 13 | Élèves et parents | Elziana | 2 | ⚪ **bloquante** | [US-13](US-13.md) |
| 14 | Inscriptions et génération des frais | Amos | 2 | ⚪ **bloquante** | [US-14](US-14.md) |
| 15 | Relevé de compte | Elziana | 2 | 🟢 relevé servi (vérification finale) | [US-15](US-15.md) |
| 16 | Frais généraux facultatifs | Laurel | 2 | ✅ (route à ajouter) | [US-16](US-16.md) |
| 17 | Paiement MoMo (initiation) | Uriel | 2 | 🟡 | [US-17](US-17.md) |
| 18 | Webhook MoMo et polling | Gloria | 2 | 🔁 | [US-18](US-18.md) |
| 19 | Écrans de paramétrage | Jean-Eudes | 2 | ⚪ | [US-19](US-19.md) |
| 20 | Assistant d'inscription | Armanda | 2 | ⚪ | [US-20](US-20.md) |
| 21 | Écran du relevé | Fadine | 2 | ⚪ | [US-21](US-21.md) |
| 22 | Tests d'API de la phase 2 | Duvalier | 2 | ⚪ | [US-22](US-22.md) |
| 23 | Répartition des paiements | Stane | 3 | ✅ (correctif : PR #27) | [US-23](US-23.md) |
| 24 | Passage en retard | Stane | 3 | 🟠 PR #28 | dans la PR #28 |
| 25 | Encaissement espèces et reçu | Amos | 3 | ⚪ | [US-25](US-25.md) |
| 26 | Remboursements | Elziana | 3 | 🟠 PR `feature/us-26-remboursements` (backend complet) | [US-26](US-26.md) |
| 27 | Journal d'audit | Laurel | 3 | ✅ | [US-27](US-27.md) |
| 28 | Passerelle MoMo sandbox | Uriel | 3 | 🟡 | [US-28](US-28.md) |
| 29 | Notifications de paiement | Gloria | 3 | 🔁 | [US-29](US-29.md) |
| 30 | Écran de paiement MoMo | Jean-Eudes | 3 | ⚪ | [US-30](US-30.md) |
| 31 | Espace parent | Armanda | 3 | ⚪ | [US-31](US-31.md) |
| 32 | Écrans caisse et remboursements | Fadine | 3 | 🟠 remboursements branchés ; caisse 🟡 | [US-32](US-32.md) |
| 33 | Tests de sécurité de l'argent | Duvalier | 3 | ⚪ | [US-33](US-33.md) |
| 34 | Statistiques | Stane | 4 | ⚪ | [US-34](US-34.md) |
| 35 | Exports Excel | Amos | 4 | ⚪ | [US-35](US-35.md) |
| 36 | Filtres et recherche | Elziana | 4 | ⚪ | [US-36](US-36.md) |
| 37 | Documentation (README) | Laurel | 4 | ⚪ | [US-37](US-37.md) |
| 38 | Rappels d'échéance | Uriel | 4 | 🟡 | [US-38](US-38.md) |
| 39 | Historique des notifications | Gloria | 4 | 🔁 | [US-39](US-39.md) |
| 40 | Tableau de bord | Jean-Eudes | 4 | ⚪ | [US-40](US-40.md) |
| 41 | Affichage mobile 360 px | Armanda | 4 | 🟠 PR `feature/us-41-affichage-mobile` (socle ; espace parent après US-31) | [US-41](US-41.md) |
| 42 | Cloche de notifications | Fadine | 4 | ⚪ | [US-42](US-42.md) |
| 43 | Tests de bout en bout | Duvalier | 4 | ⚪ | [US-43](US-43.md) |
| 44 | Mise en production | Laurel | 4 | 🟠 PR `feature/us-44-mise-en-production` (guide + Docker de production ; aucun déploiement) | [US-44](US-44.md) |

## Bilan par phase

| Phase | Fusionnées | En cours (PR, branche, annulée) | Non commencées |
| --- | --- | --- | --- |
| 1 | 01, 02, 04, 05, 06, 07 | 09, 10, 11 | **03**, 08 |
| 2 | 16 | 12, 17, 18 | **13**, **14**, 15, 19, 20, 21, 22 |
| 3 | 23, 27 | 24, 28, 29 | 25, 26, 30, 31, 32, 33 |
| 4 | — | 38, 39 | 34, 35, 36, 37, 40, 41, 42, 43, 44 |

## Ordre de travail

1. **Débloquer le parcours** : US-03 (connexion), puis US-13 (élèves et parents) et US-14 (génération des frais). Sans elles, rien n'est payable et aucun écran n'est utilisable.
2. **Fusionner ce qui attend** : PR #21 (US-12), #27 (US-23), #28 (US-24) ; Docker et DemoSeeder (US-10, US-11).
3. **Chaîne MoMo, dans cet ordre** : US-17 → US-18 (raccordée à `VerifiedMomoPayment`) → US-29 → US-28 → US-39.
4. **Frontend en parallèle sur les mocks MSW** : composants partagés (US-09) d'abord, puis US-08, US-19, US-21, US-20.
5. **Phase 3** : US-25 et US-26 (backend), puis US-30, US-31, US-32 (écrans), US-33 (tests).
6. **Phase 4** : US-34 → US-35 et US-36 → US-40 ; US-38, US-41, US-42, US-43 ; US-37 et US-44 en dernier.

## Règles communes

- Une branche par US, créée depuis `develop` à jour ; une PR vers `develop`, jamais vers une autre branche de fonctionnalité.
- Le contrat `docs/openapi.yaml` fait foi. Un écart se règle par une PR sur le contrat, relue par Laurel, avant le code.
- Rôles en anglais (`admin`, `accountant`, `secretary`, `guardian`) via Spatie ; libellés français seulement à l'affichage.
- Argent : montants entiers en FCFA ; écrire par les modèles (sinon pas d'audit US-27) ; respecter l'ordre de verrous de `US-23.md` ; aucun appel réseau sous verrou.
- Tests sur PostgreSQL ; Pint avant chaque push. En local, les tests US-23 et US-24 demandent les variables `US23_TEST_*` (voir `US-23.md`).
- Mettre à jour le rapport de son US dans la même PR que le code.

## Branches qui modifient aussi ces fichiers

Les branches `feature/us-17-paiement-momo`, `feature/us-28-momo-sandbox`, `feature/us-38-rappels-echeances`, `chore/docker-api`, `feature/us-11-demo-seeder`, `docs/maquette-flamboyants` et la PR #21 modifient des fichiers de `docs/us/`. Les versions de ce dossier reprennent déjà leurs mises à jour. En cas de conflit sur `docs/us/` lors d'un rebase, garder la version de `develop`, puis recocher ce qui a changé depuis.
