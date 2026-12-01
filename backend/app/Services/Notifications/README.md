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

## À faire au moment du socle Laravel

Le provider doit être déclaré dans `bootstrap/providers.php` :

```php
return [
    // ...
    App\Providers\NotificationServiceProvider::class,
];
```
