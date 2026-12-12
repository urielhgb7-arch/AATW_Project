# Notifications — intégration (US-06, US-29, US-39)

Ce dossier porte les briques d'envoi des messages aux parents : SMS, e-mail
et journal des envois.

## US-06 — Passerelle SMS simulée + Mailpit

- `SmsGateway` : contrat d'envoi (`send(string $to, string $message)`).
- `LogSmsGateway` : écrit le SMS dans les logs Laravel, n'envoie rien.
- `NotificationServiceProvider` : choisit l'implémentation selon `SMS_DRIVER`.
- Mailpit est déjà déclaré dans `docker-compose.yml` (SMTP 1025, interface 8025).

### Variables `.env`

```env
SMS_DRIVER=log
SMS_FROM=SCOLARITE

MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_FROM_ADDRESS=scolarite@example.test
MAIL_FROM_NAME="Scolarité"
```

### Vérifier un SMS

```bash
docker compose up -d mailpit
tail -f storage/logs/laravel.log
```

Chaque envoi produit une ligne :

```text
SMS simulé (driver log) {"to":"+22990000000","from":"SCOLARITE","message":"...","chars":42}
```

### Vérifier un e-mail

Ouvrir <http://localhost:8025> : tous les messages captés par Mailpit y
apparaissent, sans être réellement envoyés aux familles.

## US-29 — Notifications de paiement et de remboursement

Trois notifications partent vers les parents, en file d'attente :

| Classe | Déclencheur | `template_key` |
| --- | --- | --- |
| `PaymentSucceededNotification` | paiement passé en `succeeded` | `payment_succeeded` |
| `PaymentFailedNotification` | paiement passé en `failed` | `payment_failed` |
| `RefundProcessedNotification` | remboursement passé en `processed` | `refund_processed` |

Elles sont envoyées par `PaymentNotifier`, qui :

1. charge les parents de l'élève, le **payeur en premier** ;
2. envoie le mail et la notification in-app si le parent a un compte ;
3. envoie seulement le mail si le parent n'a qu'une adresse e-mail ;
4. journalise chaque tentative dans `notification_logs` (`email`, `in_app`).

Le lien du reçu pointe vers le frontend : `FRONTEND_URL/paiements/{uuid}`
(jamais vers une route protégée de l'API, qui répondrait 401 au clic).

### Cycle de vie du journal

| Étape | `status` | Déclencheur |
| --- | --- | --- |
| Mise en file | `queued` | `PaymentNotifier` appelle `NotificationLogger::queued()` |
| Envoi réussi | `sent` | événement `NotificationSent` (canal `mail` ou `database`) |
| Envoi échoué | `failed` | événement `NotificationFailed`, ou contact absent |

Le listener `App\Listeners\RecordNotificationOutcome` est branché dans
`NotificationServiceProvider::boot()` et retrouve la ligne grâce à
`TracksNotificationLogs::$notificationLogIds`.

### Branchement dans le code existant

```php
// Après le passage d'un paiement en "succeeded" (webhook ou encaissement).
app(PaymentNotifier::class)->paymentSucceeded($payment);

// Après le passage d'un remboursement en "processed".
app(PaymentNotifier::class)->refundProcessed($refund);
```

### Table `notifications`

Migration `2026_11_25_0018_create_notifications_table.php` : table standard
Laravel pour la cloche in-app (US-42 côté frontend).

### Prérequis à vérifier sur les branches des autres

- `App\Models\User` doit étendre `Illuminate\Foundation\Auth\User` et utiliser
  le trait `Notifiable` (indispensable pour Sanctum **et** pour le canal
  `database`). Sur la branche US-02, ce n'est pas encore le cas.
- Un worker de queue doit tourner (`php artisan queue:work`) : les envois sont
  asynchrones.

## US-39 — Historique des notifications

`GET /api/v1/notifications` — liste paginée de `notification_logs`, réservée
aux rôles `admin` et `accountant`. Un `guardian` ne voit que les lignes de son
propre compte.

| Paramètre | Effet |
| --- | --- |
| `guardian_id` | un parent précis |
| `channel` | `email`, `in_app` ou `sms` |
| `status` | `queued`, `sent` ou `failed` |
| `template_key` | `payment_succeeded`, `payment_failed`, `refund_processed`… |
| `from` / `to` | période (`YYYY-MM-DD`) |
| `q` | recherche sur le nom ou l'e-mail du parent |
| `per_page` | 1 à 100 (25 par défaut) |

```bash
curl -H "Authorization: Bearer <token>" \
  "https://recette.scolarite.example/api/v1/notifications?channel=email&status=failed&from=2026-11-01"
```

Réponse : `data` (les lignes avec leur parent), `links` et `meta`
(pagination). Le secrétariat reçoit un `403`.

## Provider

`App\Providers\NotificationServiceProvider` est déclaré dans
`bootstrap/providers.php`. Il choisit la passerelle SMS et branche les
listeners du journal des notifications.
