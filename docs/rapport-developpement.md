# Rapport de développement — Module de gestion de la scolarité

État au 12 décembre 2026, `develop` = `972fecd` (après fusion de la PR #57).
Ce rapport s'appuie sur l'historique Git, les 67 pull requests du dépôt et les rapports de `docs/us/`.

## 1. En bref

- **Produit** : une API Laravel 13 (PHP 8.4, PostgreSQL) et une SPA React 18 (TypeScript, Vite,
  TanStack Query, MSW) pour gérer la scolarité d'une école : référentiels, élèves et parents,
  inscriptions et frais, paiements en espèces et Mobile Money, remboursements, relances, notifications,
  statistiques et journal d'audit.
- **Équipe** : 10 personnes, 44 user stories réparties en 4 phases, du 24 novembre au 12 décembre 2026.
- **Volume** : 109 commits hors fusions sur `develop`, 67 PR numérotées jusqu'à #70 (60 fusionnées, 7 fermées sans fusion).
- **Livré** : 37 stories sur 44 sont fusionnées entièrement, 6 en partie, 1 n'est pas livrée (US-35). Les manques sont
  détaillés au § 7. Le plus visible est le relevé de compte côté API (US-15), corrigé pendant la
  vérification finale (§ 9).
- **Qualité** : chaque PR passe 5 jobs de CI : backend (Pint et PHPUnit sur PostgreSQL 16),
  frontend (ESLint, Vitest, build), e2e (Playwright, bureau et mobile 360 px), Docker de développement
  et Docker de production.

## 2. L'équipe

| Membre | Compte GitHub | Stories confiées | Ce qui a été livré (PR fusionnées) |
| --- | --- | --- | --- |
| Laurel ADOGBO-MEDAGBE (contrat, coordination) | `Zenos-Dev-2026` | 01, 16, 27, 37, 44 | Socle (#5), contrat OpenAPI 1.1.0 (#8), US-16 frais généraux (#9), US-27 journal d'audit (#26), rapports par US (#6, #29), route de connexion publique (#52). Le 12 décembre, reprise des stories restantes : US-26 remboursements (#67), écran des remboursements (#66), US-42 cloche (#68), US-41 mobile (#69), US-44 préparation de la mise en production (#70) ; rebase et intégration de #38, #57 et #59 ; vérification finale (relevé US-15, pages d'arrivée des rôles). Contributions aussi à US-03, US-05, US-38, US-43, US-39, US-40. |
| Stane-Junior ANIAMBOSSOU | `Stane316` | 02, 12, 23, 24, 34 | Schéma de données (#4, #17, #25), référentiels (#21), répartition transactionnelle des paiements (#20, #27), passage en retard (#28), statistiques (#54). A aussi livré des stories d'autres membres : US-25 espèces (#55), US-36 filtres (#63), US-13 élèves et parents (#65). A fait les trois annulations du 2 décembre (#22 à #24). |
| Elziana HOUETON | `Elzi1720` | 03, 13, 15, 26, 36 | Connexion Sanctum (#45). US-13 et US-36 ont été livrées par Stane, US-26 par Laurel ; US-15 n'avait pas d'API jusqu'à la vérification finale (§ 9). |
| Amos TOTIN | `totinamos13` | 04, 14, 25, 35 | Initialisation Laravel (#3), rôles et droits (#19, #36), inscriptions et génération des frais (#46). Sa version d'US-25 (#58) a été fermée : un doublon de #55. US-35 (exports Excel) non livrée. |
| Uriel | `urielhgb7-arch` | 05, 17, 28, 38 | Interface Mobile Money (#11), initiation du paiement MoMo (#30, #60), rappels J-7 et J-2 (#31), passerelle MoMo sandbox (#61). Administrateur du dépôt GitHub. |
| Gloria | `Grace-CK` | 06, 18, 29, 39 | Mailpit et SMS simulé (#10), webhook MoMo (#15 puis #50), notifications de paiement (#13 puis #48), historique des notifications (#14 puis #49). |
| Jean-Eudes | `JaneudsDev1` | 07, 19, 30, 40 | Socle de la SPA (#16), maquettes (#12), nettoyage du prototype (#44), écrans de paramétrage (#33), écran de paiement MoMo (#34), tableau de bord (#35). |
| Armanda FIDEMATIN | `armandafidematin-ramses` | 08, 20, 31, 41 | Page de connexion (#56), assistant d'inscription (#57), espace parent (#59). US-41 livrée par Laurel (#69). |
| Fadine | `Fadine` | 09, 21, 32, 42 | Écrans de caisse et de remboursement écrits sur `feature/us-32-ecrans-caisse-remboursement` (sans PR). L'écran des remboursements a été repris et branché (#66) ; celui de la caisse ne l'est pas. US-42 livrée par Laurel (#68). |
| Duvalier | `Drakenarl` | 10, 11, 22, 33, 43 | Maquette React (#39), retrait du bundle Git (#37), services Docker api et worker (#38), données de démonstration (#40), tests d'API (#41), tests de sécurité de l'argent (#42), tests de bout en bout Playwright (#43). |

La correspondance entre membres et comptes GitHub vient de la répartition des stories (`docs/us/README.md`)
et des auteurs des commits. Le nombre de commits ne mesure pas l'effort : plusieurs stories ont été reprises ou réécrites par
d'autres membres. La colonne de droite indique qui a livré quoi.

## 3. Architecture et règles communes

- **Monorepo** : `backend/` (API servie sous `/api/v1`), `frontend/` (SPA), `docs/` (contrat,
  rapports, guide de déploiement), `docker/`, `.github/workflows/ci.yml`.
- **Contrat d'abord** : `docs/openapi.yaml` (version 1.1.0) fait foi. Les types du front en sont
  générés (`npm run types:api`), et les mocks MSW aussi : le front a pu avancer avant l'API.
- **PostgreSQL partout** (développement, tests, CI). Rôles Spatie en anglais : `admin`, `accountant`,
  `secretary`, `guardian`.
- **Argent** : montants entiers en FCFA. Écritures uniquement par les modèles Eloquent, ce qui les
  fait tracer dans le journal d'audit (US-27, table en ajout seul). Ordre des verrous commun
  (inscription, paiement, lignes de frais par identifiant croissant), aucun appel réseau sous verrou
  (US-23). Le paiement MoMo n'est imputé qu'après une vérification serveur à serveur (`VerifiedMomoPayment`).
- **Statistiques** : elles refusent de répondre (503) si les données financières sont incohérentes,
  plutôt que d'afficher un chiffre faux.
- **Processus** : une branche par US depuis `develop`, une PR relue par une autre personne, CI verte
  obligatoire. Un rapport par US dans `docs/us/`.

## 4. Chronologie

| Période | Commits | Ce qui s'est passé |
| --- | --- | --- |
| 24 au 29 nov. | 10 | Dépôt créé, projet Laravel initialisé (#3), premier schéma de données. |
| 30 nov. au 3 déc. | 97 | **Phase 1 et début de phase 2.** Socle (#5), contrat OpenAPI (#8), schéma (#4, #17), rôles (#19), interface MoMo (#11), Mailpit et SMS (#10), socle SPA (#16), maquettes (#12), référentiels (#21), répartition des paiements (#20), audit (#26), retards (#28). Le 2 décembre, trois PR fusionnées trop tôt (#13 US-29, #14 US-39, #15 US-18) sont **annulées** (#22 à #24) : elles ne respectaient pas encore le contrat et le protocole de verrous. |
| 4 au 9 déc. | 8 | Période calme sur `develop` ; travail sur les branches. Fusions du 8 et 9 : inscriptions et frais (#46), connexion Sanctum (#45), paiement MoMo (#30), écrans de paramétrage (#33), écran MoMo (#34), notifications et webhook restaurés (#48, #49, #50), données de démo (#40), maquette React (#39). |
| 10 déc. | 32 | Tests d'API, de sécurité de l'argent et e2e (#41, #42, #43), statistiques (#54), tableau de bord (#35), rappels (#31). |
| 11 et 12 déc. | 38 | Page de connexion (#56), espèces (#55), filtres (#63), élèves et parents (#65), sandbox MoMo (#61). Le 12 au soir : remboursements, cloche, mobile, mise en production (#66 à #70), Docker de l'API corrigé et fusionné (#38), espace parent (#59) et assistant d'inscription (#57) rebasés et fusionnés. |

Faits marquants :

- **US-03 (connexion) et US-13 (élèves et parents) étaient bloquantes** et sont arrivées tard (9 et
  12 décembre). Tout le parcours en dépendait ; le front a pu avancer grâce aux mocks MSW.
- **Annulations du 2 décembre** : US-18, US-29 et US-39 ont été refaites (« v2 ») et refusionnées
  le 9 décembre.
- **CI Docker en échec (#38)** du 3 au 12 décembre : le script de démarrage lançait `artisan` avant
  `composer install`. Corrigé le 12 décembre.
- **Doublon US-25** : deux versions de l'encaissement en espèces (#55 et #58). #55 a été fusionnée,
  #58 fermée.

## 5. État des 44 stories

Légende : ✅ fusionnée · 🟢 fusionnée en partie · ⚪ non livrée.

| US | Story | Responsable | Livrée par | PR | État | Remarques |
| --- | --- | --- | --- | --- | --- | --- |
| 01 | Contrat OpenAPI | Laurel | Laurel | #8 | ✅ | Version 1.1.0. |
| 02 | Schéma de données | Stane | Stane | #4, #17, #25 | ✅ | |
| 03 | Connexion (Sanctum) | Elziana | Elziana, Laurel | #45, #52 | ✅ | Connexion limitée à 5 essais par minute. |
| 04 | Rôles et droits | Amos | Amos | #19, #36 | ✅ | Rôles créés dans une migration. |
| 05 | Interface Mobile Money | Uriel | Uriel | #11 | ✅ | |
| 06 | Mailpit et SMS simulé | Gloria | Gloria | #10 | ✅ | Pas de pilote SMS réel. |
| 07 | Socle SPA React | Jean-Eudes | Jean-Eudes | #16 | ✅ | |
| 08 | Page de connexion | Armanda | Armanda | #56 | ✅ | |
| 09 | Maquettes et composants partagés | Fadine | Jean-Eudes, Duvalier | #12, #39, #44 | 🟢 | Maquettes livrées ; pas de bibliothèque de composants partagés. |
| 10 | CI et Docker | Duvalier | Laurel (CI), Duvalier (Docker) | #5, #37, #38 | ✅ | |
| 11 | Données de démonstration | Duvalier | Duvalier | #40 | ✅ | Pas encore de frais ni de paiements de démonstration. |
| 12 | Référentiels | Stane | Stane | #21 | ✅ | |
| 13 | Élèves et parents | Elziana | Stane | #65 | ✅ | Avec activation des comptes parents. |
| 14 | Inscriptions et génération des frais | Amos | Amos | #46 | ✅ | `GET/POST /enrollments/{id}/fees` et `PATCH /fees/{id}/waive` du contrat non servies. |
| 15 | Relevé de compte | Elziana | Laurel (vérification finale) | ce rapport | 🟢 | `GET /enrollments/{id}/statement` ajoutée au § 9 ; frais d'une inscription et exonération non servies. |
| 16 | Frais généraux facultatifs | Laurel | Laurel | #9 | ✅ | |
| 17 | Paiement MoMo (initiation) | Uriel | Uriel | #30, #60 | ✅ | |
| 18 | Webhook MoMo et polling | Gloria | Gloria | #50 | ✅ | Après annulation de #15. |
| 19 | Écrans de paramétrage | Jean-Eudes | Jean-Eudes | #33 | ✅ | |
| 20 | Assistant d'inscription | Armanda | Armanda | #57 | ✅ | |
| 21 | Écran du relevé | Fadine | Armanda (côté parent, dans US-31) | #59 | 🟢 | Relevé visible par le parent ; pas d'écran de relevé pour le personnel. |
| 22 | Tests d'API phase 2 | Duvalier | Duvalier | #41 | ✅ | |
| 23 | Répartition des paiements | Stane | Stane | #20, #27 | ✅ | Ordre des verrous, rapprochement. |
| 24 | Passage en retard | Stane | Stane | #28 | ✅ | Tâche planifiée chaque jour à minuit. |
| 25 | Espèces et reçu | Amos | Stane | #55 | ✅ | Reçu PDF numéroté. #58 (Amos) fermée : doublon. |
| 26 | Remboursements | Elziana | Laurel | #67 | ✅ | Demande, approbation, refus, traitement ; compatible avec les statistiques. |
| 27 | Journal d'audit | Laurel | Laurel | #26 | ✅ | Table en ajout seul. |
| 28 | Passerelle MoMo sandbox | Uriel | Uriel | #61 | ✅ | Pas encore de pilote de production. |
| 29 | Notifications de paiement | Gloria | Gloria | #48 | ✅ | Après annulation de #13. |
| 30 | Écran de paiement MoMo | Jean-Eudes | Jean-Eudes | #34 | ✅ | Ouvert depuis l'espace parent. |
| 31 | Espace parent | Armanda | Armanda | #59 | ✅ | Enfants, relevés, historique, reçus, profil. |
| 32 | Écrans caisse et remboursements | Fadine | Fadine (code), Laurel (branchement) | #66 | 🟢 | Remboursements branchés ; écran de caisse non branché. |
| 33 | Tests de sécurité de l'argent | Duvalier | Duvalier | #42 | ✅ | |
| 34 | Statistiques | Stane | Stane | #54 | ✅ | |
| 35 | Exports Excel | Amos | — | — | ⚪ | `GET /stats/export` non servie. |
| 36 | Filtres et recherche | Elziana | Stane | #63 | ✅ | |
| 37 | Documentation | Laurel | Laurel | #5, #6, #29, #70 | 🟢 | README, CONTRIBUTING, rapports par US, guide de déploiement, ce rapport. |
| 38 | Rappels d'échéance | Uriel | Uriel | #31 | ✅ | J-7 et J-2, de 8 h à 20 h. |
| 39 | Historique des notifications | Gloria | Gloria | #49 | ✅ | Modèles de messages (`/notification-templates`) non servis. |
| 40 | Tableau de bord | Jean-Eudes | Jean-Eudes | #35 | ✅ | |
| 41 | Affichage mobile 360 px | Armanda | Laurel | #69 | ✅ | Test e2e du parcours parent en 360 px. |
| 42 | Cloche de notifications | Fadine | Laurel | #68 | ✅ | |
| 43 | Tests de bout en bout | Duvalier | Duvalier | #43 | ✅ | |
| 44 | Mise en production | Laurel | Laurel | #70 | 🟢 | Guide et images Docker prêts ; **aucun déploiement effectué**. |

## 6. Ce qui fonctionne

Vérifié par les tests automatisés et la CI (détail au § 8) :

- **Connexion** par jeton Sanctum, déconnexion, redirection selon le rôle, limitation des essais.
- **Paramétrage** : années scolaires, classes, types de frais, barèmes, échéanciers (API et écrans).
- **Élèves et parents** : création, rattachement, activation du compte parent par lien.
- **Inscription** : assistant en trois étapes ; les frais (inscription, scolarité, frais généraux
  choisis) sont générés à la confirmation.
- **Paiements** :
  - espèces au guichet avec reçu PDF numéroté ;
  - Mobile Money : initiation, webhook signé, relance de statut en file d'attente, imputation après
    vérification auprès de l'opérateur ;
  - répartition transactionnelle sur les lignes de frais, sans double imputation ;
  - dossiers de rapprochement quand un paiement ne peut pas être imputé.
- **Remboursements** : demande, approbation (jamais par l'auteur), refus motivé, traitement idempotent,
  soldes recalculés, paiement passé en `refunded` quand il est remboursé en totalité.
- **Retards et rappels** : passage automatique en retard à minuit, rappels J-7 et J-2.
- **Notifications** : e-mails, notifications in-app (cloche), historique des envois.
- **Espace parent** : enfants, relevé par enfant, paiement MoMo, historique, reçus, profil ;
  utilisable sur un téléphone de 360 px.
- **Pilotage** : statistiques (vue d'ensemble, par classe, chronologie, retards, frais ouverts),
  tableau de bord, filtres et recherche, journal d'audit.
- **Exploitation** : pile Docker de développement (`docker compose up`), images de production
  construites en CI, guide `docs/deploiement.md`.

## 7. Ce qui ne fonctionne pas ou manque

| Sujet | Effet | Story |
| --- | --- | --- |
| Exports Excel | `GET /stats/export` répond 404. | US-35 |
| Frais d'une inscription et exonération | `GET/POST /enrollments/{id}/fees` et `PATCH /fees/{id}/waive` non servies : pas d'ajout de frais ni d'exonération après l'inscription. | US-14 / US-16 |
| Modèles de messages | `GET/PATCH /notification-templates` non servies : les textes des e-mails ne sont pas modifiables depuis l'application. | US-38 / US-39 |
| Écran de caisse | Écrit par Fadine mais non branché. Le comptable ne peut encaisser que par l'API. | US-32 |
| Écrans du secrétariat et de la caisse | Aucune liste d'élèves ou de parents côté SPA (l'API existe). Le comptable arrive sur le tableau de bord, le secrétariat sur l'assistant d'inscription. | US-13 / US-21 / US-32 |
| Pilote Mobile Money de production | Seuls `fake` (refusé en production) et la sandbox existent. **Bloquant pour une mise en service réelle.** | US-28 / US-44 |
| SMS | Pilote `log` uniquement. | US-06 |
| Déploiement | Aucun serveur public. | US-44 |

## 8. Qualité et tests

| Niveau | Outil | Contenu |
| --- | --- | --- |
| API | PHPUnit sur PostgreSQL | Environ 550 tests : droits par rôle et 403 sur chaque route protégée, conformité au contrat, argent (répartition, concurrence à deux processus PostgreSQL, idempotence, rapprochement), audit, statistiques. |
| Style PHP | Pint | Obligatoire en CI. |
| SPA | Vitest + Testing Library + MSW | Plus de 260 tests sur des mocks générés depuis le contrat. |
| Navigateur | Playwright | Projets `desktop` et `mobile-360` : connexion, page introuvable, aucun défilement horizontal, parcours parent en 360 px. |
| Infrastructure | GitHub Actions | 5 jobs par PR, dont le démarrage complet de la pile Docker et la construction des images de production. |

Limites connues de l'environnement local : sur un poste Windows avec PostgreSQL 19 en français,
5 tests échouent parce que les codes et messages d'erreur diffèrent de PostgreSQL 16. La CI, sur
PostgreSQL 16, fait foi.

## 9. Vérification finale du 12 décembre

Une batterie de tests a été rejouée sur `develop` après toutes les fusions ; ses résultats et les
correctifs éventuels sont consignés ci-dessous.

Batterie rejouée le 12 décembre entre 23 h 03 et 23 h 15 sur `develop` = `972fecd`, toutes PR fusionnées.

| Vérification | Résultat |
| --- | --- |
| Pint (style PHP) | ✅ aucun écart |
| PHPUnit sur PostgreSQL (poste local) | 558 tests, 552 réussis, 1 ignoré. Les 5 échecs sont propres au poste (PostgreSQL 19 en français, voir § 8) et existaient déjà avant ; la CI sur PostgreSQL 16 de la PR de ce rapport fait foi. |
| Routes servies comparées au contrat | 7 opérations du contrat non servies (listées ci-dessous) |
| ESLint | ✅ |
| Vitest | ✅ 265 tests |
| Build de production de la SPA | ✅ |
| Playwright (bureau et mobile 360 px) | ✅ 11 tests, 1 ignoré volontairement (parcours mobile en bureau) |

**Bugs trouvés et corrigés dans la même PR que ce rapport :**

1. **Relevé du parent inutilisable avec la vraie API.** L'espace parent (US-31) appelle
   `GET /enrollments/{id}/statement`, que l'API ne servait pas (404) ; il ne fonctionnait qu'avec les
   mocks. Route ajoutée (US-15), avec les droits de `GET /enrollments/{id}` et 2 tests
   (`EnrollmentStatementTest` : contenu et totaux, accès du parent limité à ses enfants, 401).
2. **Comptable et secrétariat arrivaient sur « Page introuvable » après la connexion.** Leurs pages
   d'accueil (`/caisse`, `/eleves`) n'ont pas d'écran. Elles pointent maintenant vers le tableau de
   bord (comptable) et l'assistant d'inscription (secrétariat), deux écrans qui leur sont ouverts.
   Test `roleHome.test.ts` mis à jour.

**Opérations du contrat toujours non servies** (fonctionnalités manquantes, pas des régressions ;
voir § 7) : `GET/POST /enrollments/{id}/fees`, `PATCH /fees/{id}/waive`,
`GET/PATCH /notification-templates`, `GET /stats/export`.

## 10. Recommandations pour la suite

1. Écrire et brancher un pilote Mobile Money de production (préalable à toute mise en service).
2. Servir les routes du contrat encore absentes (§ 7), en commençant par les frais d'une inscription
   et l'exonération.
3. Brancher l'écran de caisse et créer les écrans du secrétariat (élèves, parents, relevé).
4. Ajouter des frais et des paiements aux données de démonstration (US-11) pour la recette.
5. Dérouler `docs/deploiement.md` sur un serveur de recette, sauvegarde et restauration comprises.
