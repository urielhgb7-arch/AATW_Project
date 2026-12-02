# Contrôle du backlog, story par story

Source : *Backlog – Module de gestion de la scolarité* (44 stories, 23/11/2026). Contrôle du 01/12/2026 sur le prototype HTML.
Quand le backlog ne précise rien, la référence est `docs/openapi.yaml` (contrat US-01, branche `develop`).

**Lecture.** « Maquetté et testé » : le comportement visible du critère a été vérifié dans la page, par des clics et des saisies. Ce n'est pas « Terminé » : la définition du backlog exige du code relu et fusionné, des tests en CI et un déploiement en recette. **Aucune story n'est terminée par ce prototype.**

## Phase 1 · 11 stories, 37 points

| Story | Responsable | Résultat |
|---|---|---|
| US-01 | Laurel | Sans écran. Contrat lu : rôles, statuts et champs repris |
| US-02 | Stane | Sans écran |
| US-03 | Elziana | Maquetté et testé : connexion, déconnexion, 5 essais ratés bloquent 1 min |
| US-04 | Amos | Maquetté et testé : 4 rôles, redirection sur un écran interdit. Le 403 relève de l'API |
| US-05 | Uriel | Sans écran |
| US-06 | Gloria | Sans écran |
| US-07 | Jean-Eudes | **Non fait** : aucun code React. Bloque tous les écrans |
| US-08 | Armanda | Maquetté et testé : erreurs par champ, redirection selon le rôle. Zod relève du code |
| US-09 | Fadine | Maquettes faites, **pas encore validées par Laurel** |
| US-10 | Duvalier | Sans écran |
| US-11 | Duvalier | Données du prototype testées : 2 années, 6 classes, 150 élèves, 1 compte par rôle |

## Phase 2 · 11 stories, 46 points

| Story | Responsable | Résultat |
|---|---|---|
| US-12 | Stane | Maquetté et testé : somme de 100 % obligatoire, réservé à l'administrateur |
| US-13 | Elziana | Maquetté et testé : élèves et parents, matricule unique, un seul payeur. L'archivage d'un élève n'est pas maquetté |
| US-14 | Amos | Maquetté et testé : lignes générées à la confirmation, somme des tranches égale au total |
| US-15 | Elziana | Maquetté et testé : dû, payé, reste, statut ; un parent ne voit que ses enfants |
| US-16 | Laurel | Maquetté et testé : facultatifs du niveau proposés, cochés = lignes, obligatoires toujours ajoutés |
| US-17 | Uriel | Maquetté et testé : initié puis en attente, montant plafonné au solde. Le plafond serveur relève de l'API |
| US-18 | Gloria | Sans écran. Succès et échec simulables ; le doublon de webhook relève du backend |
| US-19 | Jean-Eudes | Maquetté et testé : 5 listes, 5 formulaires, erreurs, suppression bloquée |
| US-20 | Armanda | Maquetté et testé : 3 étapes, récapitulatif, recherche par nom ou matricule |
| US-21 | Fadine | Maquetté et testé : une ligne par frais, badge, solde total, FCFA |
| US-22 | Duvalier | Sans écran |

## Phase 3 · 11 stories, 50 points

| Story | Responsable | Résultat |
|---|---|---|
| US-23 | Stane | Règle appliquée et testée : inscription puis échéance la plus ancienne, statut partiel |
| US-24 | Stane | Règle appliquée et testée : une ligne non soldée après sa date passe en retard |
| US-25 | Amos | Maquetté et testé : répartition automatique, reçu au numéro séquentiel par année. Le PDF est simulé |
| US-26 | Elziana | Maquetté et testé : circuit complet, demandeur bloqué, plafond, soldes recalculés |
| US-27 | Laurel | Sans écran dans le backlog |
| US-28 | Uriel | Sans écran |
| US-29 | Gloria | Règle appliquée et testée : e-mail et in-app pour succès, échec et remboursement traité |
| US-30 | Jean-Eudes | Maquetté et testé : numéro, plafond, 3 s, 2 min, succès, échec. Voir la question 3 |
| US-31 | Armanda | Maquetté et testé : enfants, relevés, historique, un reçu propre à chaque paiement |
| US-32 | Fadine | Maquetté et testé : formulaire, impression simulée, actions selon le rôle. Voir la question 2 |
| US-33 | Duvalier | Sans écran |

## Phase 4 · 11 stories, 32 points

| Story | Responsable | Résultat |
|---|---|---|
| US-34 | Stane | Maquetté et testé : 5 indicateurs, filtres année, classe, période |
| US-35 | Amos | Bouton .xlsx et filtres actifs présents. **Le fichier n'est pas produit** par le prototype |
| US-36 | Elziana | Maquetté et testé : 5 filtres sur les paiements. Impayés : classe, statut, période, nom. Le mode ne s'applique pas à un impayé |
| US-37 | Laurel | Sans écran |
| US-38 | Uriel | Historique testé : J‑7 et J‑2, entre 8 h et 20 h, sans doublon |
| US-39 | Gloria | Maquetté et testé : destinataire, canal, date, résultat |
| US-40 | Jean-Eudes | Maquetté et testé : cartes, graphiques, bouton d'export. Recharts relève du code |
| US-41 | Armanda | Testé à 360 px : espace parent et dialogue de paiement sans défilement horizontal |
| US-42 | Fadine | Maquetté et testé : compteur, liste, marquer comme lu |
| US-43 | Duvalier | Sans écran |
| US-44 | Laurel | Sans écran |

## Chiffres du backlog recalculés

- 44 stories (11 par phase) et 165 points (37 + 46 + 50 + 32) : **exact**.
- Totaux par personne : **exacts** pour les 10 membres.
- « Personne ne dépasse sa capacité » : **inexact en phase 2**. Amos porte 8 points pour une capacité de 7,5. C'est vrai sur le total.

## Questions à faire trancher par Laurel

1. **« Direction » (US-34, US-40).** Le plan de développement règle les « 5 espaces » de US-09 : Public et les 4 rôles. Reste la « direction », qui n'est pas un rôle : le prototype lui donne le compte administrateur ; le contrat ouvre aussi les statistiques au comptable.
2. **US-32, « comptable ou secrétariat ».** Le contrat n'ouvre pas les remboursements au secrétariat. Le prototype suit le contrat.
3. **US-30, au bout de 2 minutes.** Le backlog prévoit succès ou échec. US-18 revérifie le statut jusqu'à 15 min : annoncer un échec pourrait être faux. Le prototype affiche « toujours en attente ».
4. **Canal des rappels (US-38).** Le backlog ne le précise pas. Le prototype montre e-mail et in-app ; la branche `feature/us-38-rappels-echeances` parle de SMS.
5. **Dates limites de l'inscription et des frais généraux.** Le backlog n'en donne pas. Le prototype : aucune pour l'inscription, celle de la tranche 1 pour les frais généraux.
