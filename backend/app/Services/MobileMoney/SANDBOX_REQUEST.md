# Accès Sandbox Paiement Mobile Money — Agrégateur FedaPay (US-05 — Jour 1)

## Suivi de la demande Sandbox
- **Date d'envoi / préparation** : 26 novembre 2026 (Jour 1, responsable : Uriel)
- **Statut** : Compte développeur Sandbox FedaPay retenu pour la phase de test (accès immédiat aux clés `sk_sandbox_*` dès activation du tableau de bord) ; en attente de validation définitive du Tech Lead (Laurel) sur l'agrégateur avant passage en recette.
- **Repli actif** : `MOMO_DRIVER=fake` (`FakeMomoGateway`) en environnements `local` et `testing`.

## Choix recommandé : Agrégateur (FedaPay) vs API opérateur directe
Pour encaisser des frais de scolarité par Mobile Money (MTN, Moov, etc.) en FCFA (`XOF`), l'usage d'un agrégateur comme **FedaPay** est recommandé par rapport à une intégration directe MTN MoMo :
- Un seul contrat et une seule API pour plusieurs opérateurs (`mtn_open`, `moov_open`, etc.).
- Accès **Sandbox immédiat** dès création d'un compte développeur (sans attendre l'ouverture d'un compte marchand opérateur).
- Aucun impact sur le reste du code grâce à l'interface `MobileMoneyGateway` (US-05).

## Variables `.env` pour FedaPay Sandbox
```env
MOMO_DRIVER=fedapay
MOMO_ENVIRONMENT=sandbox
MOMO_BASE_URL=https://sandbox-api.fedapay.com/v1
FEDAPAY_SECRET_KEY=sk_sandbox_...
FEDAPAY_MODE=mtn_open
FEDAPAY_COUNTRY=bj
MOMO_CALLBACK_URL=https://recette.scolarite.example/api/v1/webhooks/momo
MOMO_WEBHOOK_SECRET=wh_dev_...
MOMO_CURRENCY=XOF
MOMO_TIMEOUT=15
```

## Checklist jour 1
- [x] Interface `MobileMoneyGateway` et DTOs définis (`backend/app/Services/MobileMoney/`)
- [x] `FakeMomoGateway` implémenté (règles `99` = échec, `00` = en attente, autre = succès)
- [x] Configuration `backend/config/momo.php` prête pour agrégateur (`fedapay`) et API directe
- [x] `MobileMoneyServiceProvider` déclaré dans `backend/bootstrap/providers.php`
- [x] Demande / préparation d'accès Sandbox tracée le 26/11/2026 (en attente de validation finale des clés pour US-28)
