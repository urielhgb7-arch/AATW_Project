# Les Flamboyants — Refonte UX/UI Gestion scolaire & paiements MoMo

**Audit du projet Figma Make « Gestion scolaire et paiements MoMo » (version 5), nouvelle architecture UX et direction artistique**
Audit réalisé en parcourant l'application en mode démo. Le fichier original n'a pas été modifié.

---

## 1. Audit synthétique de l'existant

### 1.1 Périmètre réellement présent

| Espace | Navigation | Écrans et états observés |
|---|---|---|
| **Connexion** | — | Formulaire e-mail et mot de passe, « Rester connecté », « Mot de passe oublié », accès démo rapides (Parent, Secrétariat, Comptabilité, Admin), panneau vert avec slogan |
| **Administration** (Denise Ahouansou) | Sidebar : Tableau de bord · Paiements · Remboursements à approuver (2) · Paramètres | Dashboard (4 KPI, histogramme sur 12 mois, tableau des impayés à suivre, export CSV) ; Paiements (liste MoMo avec recherche et export) ; Remboursements (liste, filtre de statut, tiroir de détail avec double validation) ; Paramètres en 5 onglets : Général, Années et classes, Frais et tranches, Utilisateurs et rôles, Notifications |
| **Comptabilité** (Armand Gbaguidi) | Tableau de bord · Paiements · Impayés · Remboursements à demander | Même dashboard ; Impayés (liste avec contact, solde, retard, « Relancer ») ; Remboursements avec modale « Nouvelle demande » (circuit de double validation) |
| **Secrétariat** (Sophie Adéoti) | Élèves · Encaissement espèces | Liste des élèves (recherche, filtres classe et statut, pagination, menu ⋯) ; fiche élève en tiroir (lignes de frais, paiements, « Encaisser en espèces ») ; inscription en 3 étapes (Identité, Parents, Frais) ; page Encaissement espèces avec génération de reçu |
| **Parent** (Mawuli Houénou) | Barre supérieure : Accueil · Frais · Historique · Profil | Mes enfants (solde, bouton Payer, prochaine échéance) ; modale de paiement MoMo (opérateur MTN ou Moov, numéro, montant suggéré) ; attente de validation sur téléphone (minuteur 2 min, « J'ai annulé ») ; confirmation avec reçu ; Frais par enfant ; Historique avec téléchargement des reçus et « Signaler un problème » ; Profil et préférences de notification |
| **Transverse** | — | Cloche de notifications, bascule de démo « Simuler une erreur de chargement », réponses opérateur simulées (Confirmé, Refusé, Échec) |

**Règles métier identifiées, à préserver absolument :**
- **Quatre rôles avec permissions distinctes** (RBAC).
- **Échéancier** : frais d'inscription, 3 tranches de scolarité (40 / 30 / 30 %) avec date limite chacune, et frais généraux.
- **Double validation des remboursements** : la comptabilité demande et la direction décide ; on ne peut pas approuver sa propre demande. Délai de validation paramétrable (48 h). Les frais d'inscription ne sont pas remboursables.
- **Paiement MoMo par push USSD** : l'opérateur envoie une demande que le parent valide avec son code secret. Délai de 2 min. Trois issues possibles : confirmé, refusé, échoué. Le paiement est imputé automatiquement à la plus ancienne échéance.
- **Encaissement en espèces au guichet** du secrétariat, avec reçu numéroté.
- **Relances SMS paramétrables** : modèle à variables, plage horaire, rappels automatiques à J‑7 et J‑2.

### 1.2 Incohérences et défauts relevés

**Données contradictoires (perte de confiance immédiate pour un produit financier)**
1. Dashboard : « Taux de recouvrement 66,7 % — 1 140 000 FCFA encaissés » à côté de « Recettes du mois 21 000 000 FCFA ». Les ordres de grandeur sont incompatibles.
2. Kossi Houénou doit 110 000 FCFA dans Impayés, mais 165 000 FCFA dans l'espace parent.
3. Sènami Houénou : 40 000 FCFA (Impayés), 85 000 FCFA (fiche), « 210 000 sur 295 000 » (liste). Il s'agit de trois notions différents (retard, solde, déjà payé), jamais nommées.
4. Les tranches du parent (75 000 / 85 000 / 75 000) ne respectent pas le plan 40 / 30 / 30 défini dans les Paramètres.
5. Le tableau Paiements n'est pas trié par date (2025 et 2024 sont mélangés) et ne contient que des statuts « Confirmé », alors que le produit gère les échecs et les refus.

**Architecture et navigation**
6. Le même lieu porte deux noms selon le rôle : « Remboursements – approuver » et « Remboursements – demander ». Les libellés sur deux lignes cassent le rythme de la sidebar.
7. Sous le logo, le sous-titre « Administration » s'affiche pour tous les rôles, y compris le Secrétariat.
8. « Encaisser en espèces » depuis la fiche élève ouvre une page vierge : l'élève sélectionné est perdu, d'où une double saisie.
9. Les classes ne sont visibles que dans Paramètres, alors que le secrétariat a besoin de connaître le remplissage au moment d'inscrire un élève.
10. Aucune vue de détail pour une transaction MoMo (les lignes ne sont pas cliquables), alors que c'est le premier besoin en cas de litige.
11. L'espace Parent utilise une barre d'onglets en haut, inadaptée au mobile, qui est pourtant le canal naturel du paiement MoMo.

**Composants et visuel**
12. Des sur-titres verts en capitales (« SITUATION AU… », « TRANSACTIONS MOBILE MONEY », « 4 DOSSIERS À SUIVRE ») sur chaque écran. Ils sont décoratifs et répètent le titre.
13. Deux messages d'erreur identiques dans le tiroir de remboursement (« Double validation bloquée » et « Vous ne pouvez pas approuver… »).
14. Le menu ⋯ contient une entrée « Fermer », ce qui n'est pas une action.
15. Pagination à 4 lignes pour 6 résultats : on pagine pour rien.
16. Badges hétérogènes (icône + couleur + libellé, tailles variables) et listes déroulantes natives du navigateur, qui ne s'alignent pas avec le reste.
17. Sur la page de connexion, la moitié de l'écran est occupée par un panneau décoratif.
18. Une case à cocher désactivée pour les alertes de sécurité, sans affordance claire.

### 1.3 Verdict par élément

| À conserver | À améliorer | À supprimer |
|---|---|---|
| Les 4 rôles et leurs permissions | Dashboard : moins de KPI, données cohérentes, l'histogramme part dans Rapports | Sur-titres en capitales décoratifs |
| L'échéancier inscription + 3 tranches + frais | Paiements → **Transactions** (MoMo et espèces), statuts complets, filtres, détail | Messages d'erreur dupliqués |
| La double validation des remboursements | Remboursements : un seul lieu, actions qui dépendent du rôle | Entrée « Fermer » dans les menus |
| Le flux MoMo push USSD (attente, minuteur, 3 issues) | Encaissement espèces : panneau prérempli depuis la fiche élève | Pagination artificielle |
| L'inscription en 3 étapes | Classes : vue d'ensemble avec taux de remplissage | Panneau décoratif de la connexion |
| La fiche élève en tiroir latéral | Espace Parent : refonte mobile-first avec barre d'onglets en bas | Libellés de rôle erronés sous le logo |
| Reçus téléchargeables, « Signaler un problème » | Impayés : sélection multiple et relance groupée | Selects natifs du navigateur |
| Paramètres en 5 onglets | Glossaire unifié : **Payé**, **Reste à payer**, **En retard** | Données incohérentes du jeu de démo |
| Modèle de relance SMS à variables | Badges : un seul composant à 5 tons | Bascule « Simuler une erreur », remplacée par de vrais états d'erreur |

---

## 2. Profils et besoins

| Profil | Question principale | Espaces |
|---|---|---|
| **Direction / Admin** | « Où en est l'encaissement ? Qu'est-ce que je dois décider ? » | Vue d'ensemble, Remboursements (décision), Rapports, Paramètres |
| **Comptable** | « Qui doit quoi, depuis quand ? Les MoMo sont-ils tous rapprochés ? » | Vue d'ensemble, Transactions, Impayés, Remboursements (demande), Rapports |
| **Secrétariat** | « Inscrire, renseigner un parent, encaisser au guichet. » | Élèves, Classes, Inscriptions, Encaissement |
| **Parent** (mobile) | « Combien je dois, quand, et comment payer sans stress ? » | Accueil, Payer, Historique et reçus, Profil |

---

## 3. Écrans par rôle (droits du contrat OpenAPI)

| Écran | Administrateur | Comptable | Secrétariat | Stories |
|---|---|---|---|---|
| Tableau de bord | oui | oui | | US-34, 40 |
| Élèves, fiche, relevé | oui | lecture | oui | US-13 à 16, 20, 21 |
| Encaissement | oui | oui | oui | US-25, 32 |
| Paiements | oui | oui | oui | US-35, 36 |
| Impayés | oui | oui | | US-24, 35, 36 |
| Remboursements | décision, traitement | demande, traitement | | US-26, 32 |
| Notifications envoyées | oui | oui | | US-39 |
| Paramètres | oui | | | US-12, 19 |

Espace Parent (mobile) : enfants et relevés, paiement MoMo depuis le relevé, historique et reçus, cloche (US-17, 30, 31, 41, 42).

---

## 4. Direction artistique (générée avec UI UX Pro Max, puis ajustée)

UI UX Pro Max (`--design-system`, variance 2, motion 2, density 6) recommande le style **Minimalism & Swiss** pour les SaaS, dashboards et outils professionnels : beaucoup de blanc, grille stricte, sans-serif, contraste élevé, transitions de 150 à 250 ms.

J'ai écarté sa palette par défaut (fond sombre et vert néon, pensée pour une fintech grand public). Pour des équipes administratives qui travaillent de jour, dans un bureau, en lisant des montants, le **mode clair** est plus lisible.

| Rôle | Couleur | Justification |
|---|---|---|
| Fond de canvas | `#F5F5F7` | Gris très clair, la surface blanche se détache sans bordure lourde |
| Surface | `#FFFFFF` | Cartes et tableaux |
| Texte principal | `#1D1D1F` | Contraste 16,8:1 |
| Texte secondaire | `#6E6E73` | Contraste 5,0:1 sur blanc (AA) |
| **Couleur principale « Bleu Lagune »** | `#1F5BD8` (survol `#1849B4`) | Confiance et sobriété, sans conflit avec les couleurs opérateurs. Texte blanc dessus à 5,7:1 |
| Succès | texte `#177245` / fond `#E9F6EE` | Payé, Confirmé |
| Attente | texte `#9A5200` / fond `#FFF4E5` | En attente, Partiel |
| Erreur | texte `#B42318` / fond `#FDEDEC` | En retard, Échoué, Refusé |
| MoMo | `#FFCB05` | Pastille de 8 px uniquement, pour identifier le mode de paiement sans colorer l'interface |

- **Typographie : Inter**, la plus proche de SF Pro parmi les polices libres. SF Pro n'est licenciée que pour les plateformes Apple. Inter est utilisée en approche de type « SF » : tracking négatif sur les titres et chiffres en semi-gras. Échelle : Display 34/40 · Title 1 28/34 · Title 2 22/28 · Title 3 17/22 · Headline 15/20 · Body 15/22 · Callout 14/20 · Subhead 13/18 · Footnote 12/16 · Caption 11/14.
- **Espacement** sur une base de 4 : 4 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 · 64.
- **Rayons** : 6 (badges) · 10 (boutons, champs) · 14 (cartes) · 20 (modales, sheets).
- **Élévations** : 1 (carte, quasi invisible) · 2 (popover) · 3 (modale). Pas de dégradé, pas de glow.
- **Icônes** : Lucide, trait de 1,75, gabarit 20 px. Jamais d'emoji.
- **Mouvement** : 150 à 250 ms, ease-out, respect de `prefers-reduced-motion`.

## 5. Jeu de données

6 classes, 150 élèves, 2 années, 1 compte par rôle (US-11). Tous les montants du prototype sont calculés à partir des lignes de frais et des paiements.

## 6. Contrôle du backlog

Voir `controle-backlog.md`.
