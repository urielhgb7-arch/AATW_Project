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

## 3. Nouvelle architecture UX (périmètre strict du backlog MVP)

### Back-office (desktop, 1440 px) : sidebar filtrée par rôle (US-04)
```
Header : titre de page · année scolaire · cloche (US-42)
├─ Tableau de bord        Administrateur  indicateurs, recettes par mois, mode et type de frais, filtres, export Excel (US-34, US-40)
├─ SCOLARITÉ
│  ├─ Élèves              Admin, Secr.    recherche nom ou matricule → fiche + relevé (US-20, US-21) ; inscription en 3 étapes (US-14, US-16, US-20)
│  └─ Encaissement        Secrétariat     espèces + reçu PDF numéroté (US-25, US-32)
├─ FINANCES
│  ├─ Paiements           Admin, Compta   filtres classe, statut, mode, période, recherche ; export Excel ; détail en lecture (US-35, US-36)
│  ├─ Impayés             Admin, Compta   filtres classe et nom ; export Excel ; rappels automatiques J‑7 et J‑2 (US-24, US-38)
│  ├─ Remboursements      Admin, Compta   demandé → approuvé ou refusé → traité (US-26, US-32)
│  └─ Notifications       Comptable       historique filtrable des envois (US-39)
└─ Paramètres             Administrateur  années, classes, types de frais, barèmes, plans de tranches (US-12, US-19)
```

### Espace Parent (mobile, testé à 360 px, US-41) : 2 onglets en bas
`Enfants` (liste, relevé par enfant, paiement MoMo depuis le relevé, US-30, US-31) · `Paiements` (historique, reçus PDF, US-31). Cloche et déconnexion en en-tête.

### Parcours prototypés
1. **Parent : payer par MoMo depuis le relevé.** Enfants → relevé → Payer par MoMo → montant plafonné au solde → validation sur téléphone (2 min au plus) → succès avec reçu, ou échec et « Réessayer ».
2. **Secrétariat : inscrire un élève.** Élèves → Inscrire → Identité → Parents → Frais (facultatifs à cocher) → récapitulatif → confirmation.
3. **Secrétariat : encaisser des espèces.** Encaissement ou fiche élève → échéance la plus ancienne proposée → reçu PDF.
4. **Remboursement à double validation.** Comptable : nouvelle demande. Administratrice : approuver ou refuser avec motif. Comptable : marquer comme traité.
5. **Comptable : filtrer et exporter.** Paiements ou Impayés → filtres → export Excel.
6. **Administrateur : lire les indicateurs.** Tableau de bord → filtres année, classe, période → export Excel.

### Retiré car hors backlog
Relance manuelle groupée, page Classes, vue « Reçus du jour », actions dans le détail d'un paiement, « Signaler un problème », recherche globale ⌘K, onglets Payer et Profil de l'espace parent, opérateur Moov Money, paramètres Établissement, Utilisateurs et Notifications.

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

## 5. Jeu de données de référence (cohérent sur tous les écrans)

Aligné sur le seeder de démo (US-11) : **6 classes, 150 élèves, 2 années**. Établissement : **Complexe scolaire Les Flamboyants**, Cotonou. Année active 2026–2027, situation au 24/11/2026.

| Indicateur | Valeur |
|---|---|
| Montant attendu sur l'année | 42 730 000 FCFA |
| Encaissé | 22 640 000 FCFA (53,0 %) |
| Exigible à date (inscription, frais généraux, tranche 1) | 22 492 000 FCFA |
| En retard | 1 286 500 FCFA, 15 élèves |
| Versé par anticipation | 1 434 500 FCFA |
| Encaissements août / sept. / oct. / nov. | 3,92 M / 9,86 M / 5,64 M / 3,22 M |
| Par mode de paiement | MoMo 16,30 M · Espèces 6,34 M |
| Par type de frais | Scolarité 13,91 M · Inscription 5,11 M · Frais généraux 3,63 M |
| Tranche 2 (15/01/2027) | 10 119 000 FCFA attendus |

Classes : 6ème A (28/30), 5ème A (26/30), 4ème A (25/30), 3ème A (27/30), 2nde C (22/30), Tle D (22/25).

Barème 4ème–3ème : inscription 35 000 + scolarité 235 000 (T1 94 000 au 30/09, T2 70 500 au 15/01, T3 70 500 au 30/04) + frais généraux 25 000 = **295 000 FCFA**. Frais facultatifs : cantine 45 000, transport 60 000. Les numéros de téléphone suivent le format béninois à 10 chiffres (+229 01 XX XX XX XX).

## 6. Alignement avec le backlog du MVP

Le prototype a été recalé sur le *Backlog – Module de gestion de la scolarité* (44 stories) :

- **Rôles** : Administrateur, Comptable, Secrétariat, Parent (US-04). Connexion unique par e-mail et mot de passe, puis redirection selon le rôle, avec blocage d'une minute après 5 essais incorrects (US-03, US-08).
- **Notifications** : e-mail et notification dans l'application (US-29, US-38). La passerelle SMS se contente de journaliser pendant le MVP (US-06). Cloche avec compteur de non-lus et « marquer comme lu » (US-42). Historique des envois pour la comptabilité (US-39).
- **Paramétrage** (US-12, US-19) : années, classes, types de frais (obligatoires ou facultatifs), barèmes par niveau, plan de tranches. Si la somme des parts n'atteint pas 100 %, une erreur s'affiche et l'enregistrement est bloqué.
- **Inscription** (US-13, US-16, US-20) : assistant Identité / Parents / Frais avec parent payeur, second parent facultatif, frais facultatifs à cocher et récapitulatif avant confirmation.
- **Paiement** (US-17, US-30) : `MomoPaymentDialog` avec montant plafonné au solde, attente de 2 minutes au plus, puis succès ou échec et reprise. Les paiements en espèces (US-25, US-32) génèrent un reçu au numéro séquentiel par année.
- **Pilotage** (US-34, US-35, US-36, US-40) :
  - indicateurs : taux de recouvrement, recettes par période, impayés ;
  - répartition par mode de paiement et par type de frais ;
  - filtres par année, classe, période, statut et mode ;
  - exports Excel avec les filtres actifs.
- **Mobile** (US-31, US-41) : espace parent vérifié à 360 px de large, sans défilement horizontal.
