# Déploiement en production (US-44)

Ce guide prépare un déploiement Docker de l'API Laravel et de la SPA React. Il ne décrit pas un
hébergeur particulier : il suffit d'une machine Linux avec Docker Compose v2 et d'un nom de domaine.
Aucun déploiement public n'a été fait depuis ce dépôt.

## 0. Bloquant connu avant une mise en production réelle

- **Passerelle Mobile Money réelle absente de `develop`.** Seul le pilote `fake` existe, et il est
  refusé hors `local` et `testing` (`MobileMoneyServiceProvider`). La passerelle sandbox est dans la
  PR #61 (US-28). Sans elle, `MOMO_DRIVER` ne peut prendre aucune valeur valable en production et toute
  route MoMo répondra en erreur.
- SMS : seul le pilote `log` est fourni. Un pilote réel reste à écrire si l'école veut des SMS.

## 1. Fichiers fournis

| Fichier | Rôle |
| --- | --- |
| `docker/php/Dockerfile.prod` | Image multi-étapes : `spa` (build Vite), `vendor` (Composer sans dépendances de dev), `api` (PHP-FPM 8.4 + OPcache, code copié, utilisateur `www-data`), `web` (Nginx + SPA). |
| `docker/nginx/default.conf` | Sert la SPA (`try_files … /index.html`) et passe `/api/*` et `/up` à PHP-FPM. |
| `docker/php/php-prod.ini` | OPcache sans vérification des fichiers, fuseau `Africa/Porto-Novo`, `expose_php = Off`. |
| `docker-compose.prod.yml` | `postgres`, `redis`, `api`, `worker`, `scheduler`, `web`. |
| `.dockerignore` | Exclut `.env*`, `vendor`, `node_modules`, `.git` du contexte de construction. |

Le job CI « Docker production » construit les deux cibles (`api` et `web`) à chaque PR.

## 2. Variables d'environnement

Créer `backend/.env.production` sur le serveur (ignoré par Git, jamais versionné). Partir de
`backend/.env.example` et modifier au minimum :

| Variable | Valeur de production | Pourquoi |
| --- | --- | --- |
| `APP_ENV` | `production` | Active les garde-fous (pilotes simulés refusés). |
| `APP_DEBUG` | `false` | Aucune trace d'erreur renvoyée au client. |
| `APP_KEY` | `base64:…` | Générer une fois : `docker compose -f docker-compose.prod.yml run --rm api php artisan key:generate --show`. |
| `APP_URL` | `https://scolarite.exemple.bj` | Liens générés (reçus). |
| `FRONTEND_URL` | `https://scolarite.exemple.bj` | Liens des e-mails (US-29). |
| `GUARDIAN_ACTIVATION_URL` | `https://scolarite.exemple.bj/activation` | Lien d'activation des parents (US-13). |
| `TRUSTED_PROXIES` | IP du proxy HTTPS, ou `*` si seul le proxy atteint Nginx | Laravel voit alors les requêtes en HTTPS. |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` | Journaux lisibles par `docker compose logs`. |
| `DB_HOST` | `postgres` | Nom du service Docker. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Valeurs dédiées, mot de passe long | Les mêmes doivent être exportées pour le service `postgres` (voir § 4). |
| `QUEUE_CONNECTION` | `redis` (ou `database`) | Consommée par le service `worker`. |
| `CACHE_STORE` | `redis` | Verrous du planificateur (`withoutOverlapping`). |
| `REDIS_HOST` | `redis` | Nom du service Docker. |
| `SESSION_DRIVER` | `database` | Inchangé (API par jetons Sanctum). |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | SMTP réel | Mailpit n'existe qu'en développement. |
| `MOMO_DRIVER` | pilote réel (voir § 0) | `fake` est refusé en production. |
| `MOMO_BASE_URL`, `MOMO_API_USER`, `MOMO_API_KEY`, `MOMO_SUBSCRIPTION_KEY` | Identifiants opérateur | Fournis par l'opérateur ou l'agrégateur. |
| `MOMO_CALLBACK_URL` | `https://scolarite.exemple.bj/api/v1/webhooks/momo` | **HTTPS obligatoire** (§ 6). |
| `MOMO_WEBHOOK_SECRET` | secret partagé, long et aléatoire | Vérifie l'en-tête `X-Momo-Signature` (US-18). |
| `MOMO_CURRENCY` | `XOF` | Montants entiers en FCFA. |
| `SMS_DRIVER` | `log` tant qu'aucun pilote réel n'existe | — |

La SPA est compilée avec `VITE_API_URL=/api/v1` (même origine que l'API derrière Nginx) : aucun réglage
CORS n'est alors nécessaire. Si la SPA est servie ailleurs, passer `--build-arg VITE_API_URL=https://…/api/v1`
et limiter CORS à cette origine.

## 3. Construire les images

```bash
git clone https://github.com/urielhgb7-arch/AATW_Project.git && cd AATW_Project
git switch main                                  # version validée
docker compose -f docker-compose.prod.yml build
```

## 4. Base de données et migrations

Le service `postgres` lit `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` dans l'environnement du shell
ou dans un fichier `.env` à la racine (ignoré par Git), **pas** dans `backend/.env.production`.

```bash
export DB_DATABASE=scolarite DB_USERNAME=scolarite DB_PASSWORD='…'   # mêmes valeurs que .env.production
docker compose -f docker-compose.prod.yml up -d postgres redis
docker compose -f docker-compose.prod.yml run --rm api php artisan migrate --force
docker compose -f docker-compose.prod.yml run --rm api php artisan db:seed --class=RoleSeeder --force
docker compose -f docker-compose.prod.yml run --rm api php artisan tinker --execute="App\\Models\\User::create(['name' => 'Administrateur', 'email' => 'admin@ecole.bj', 'password' => bcrypt('mot-de-passe-long')])->assignRole('admin');"
```

**Ne jamais lancer `db:seed` sans `--class` en production** : `DatabaseSeeder` crée des comptes de
démonstration (`admin@example.com`…) et `DemoSeeder` des élèves fictifs.

Règles :

- Une migration fusionnée ne se modifie jamais : toute évolution passe par une nouvelle migration.
- Certaines migrations refusent leur retour arrière quand des données financières existent
  (rapprochement US-23, journal d'audit US-27 en ajout seul) : **sauvegarder avant chaque mise à jour**.
- Ne jamais lancer `migrate:fresh` ni la suite de tests sur la base de production.

## 5. Démarrer l'application, la file d'attente et le planificateur

```bash
docker compose -f docker-compose.prod.yml run --rm api sh -c "php artisan config:cache && php artisan route:cache && php artisan event:cache"
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml ps
curl -fsS http://127.0.0.1:8080/up && curl -fsS http://127.0.0.1:8080/api/v1/ping
```

Les caches `config:cache` et `route:cache` sont écrits dans le conteneur jetable : pour qu'ils servent,
reconstruire l'image après un changement de variables, ou les régénérer au démarrage du service `api`.
Plus simple et suffisant pour le MVP : ne pas les utiliser.

- **`worker`** (`queue:work --tries=3 --timeout=90 --max-time=3600`) : e-mails et notifications in-app
  (US-29), relances de statut MoMo `PollMomoStatus` (US-17/18). `restart: unless-stopped` le relance ;
  `--max-time` le recycle toutes les heures. Après chaque déploiement : `php artisan queue:restart`.
- **`scheduler`** (`schedule:work`) : `MarkOverdueFees` chaque jour à 00:00 heure du Bénin (passage en
  retard, US-24) et `reminders:send-due` toutes les heures entre 08:00 et 20:00 (rappels J-7 et J-2,
  US-38, sans chevauchement). Un seul conteneur `scheduler` doit tourner.
  Alternative sans conteneur : une ligne cron sur l'hôte,
  `* * * * * cd /srv/scolarite && docker compose -f docker-compose.prod.yml run --rm api php artisan schedule:run`.

## 6. HTTPS et webhook Mobile Money

- Le conteneur `web` écoute en HTTP sur `WEB_PORT` (8080 par défaut). Placer devant un proxy HTTPS
  (Caddy, Traefik, Nginx de l'hôte avec Let's Encrypt) qui transmet `X-Forwarded-Proto` ; renseigner
  `TRUSTED_PROXIES`. Ne pas exposer le port 8080 sur Internet (pare-feu).
- L'opérateur appelle `POST https://<domaine>/api/v1/webhooks/momo`. Cette route est publique mais
  vérifiée par signature (`X-Momo-Signature`, secret `MOMO_WEBHOOK_SECRET`) et le paiement n'est imputé
  qu'après une vérification **serveur à serveur** du statut (US-18, `VerifiedMomoPayment`). Un certificat
  valide est exigé par les opérateurs ; tester l'URL depuis l'extérieur avant d'activer le pilote réel.
- Si le webhook n'arrive pas, `PollMomoStatus` (worker) interroge l'opérateur : le worker est donc
  indispensable même avec un webhook fonctionnel.

## 7. Liste de contrôle avant ouverture

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` défini et sauvegardé hors du serveur.
- [ ] HTTPS valide sur le domaine ; `TRUSTED_PROXIES` renseigné ; port 8080 fermé à l'extérieur.
- [ ] `MOMO_DRIVER` réel, `MOMO_WEBHOOK_SECRET` long et aléatoire, `MOMO_CALLBACK_URL` en HTTPS.
- [ ] SMTP réel testé (`php artisan tinker` → envoi d'un e-mail de test).
- [ ] `worker` et `scheduler` en état `running` ; `php artisan schedule:list` montre les deux tâches.
- [ ] Aucun compte de démonstration en base (`admin@example.com`…) ; compte admin créé avec un mot de passe long.
- [ ] Sauvegarde PostgreSQL planifiée **et restauration testée** (§ 8).

## 8. Sauvegardes, retour arrière, surveillance

```bash
# Sauvegarde quotidienne (cron de l'hôte), à copier hors du serveur
docker compose -f docker-compose.prod.yml exec -T postgres pg_dump -U "$DB_USERNAME" -Fc "$DB_DATABASE" > "sauvegarde-$(date +%F).dump"
# Restauration (sur une base vide)
docker compose -f docker-compose.prod.yml exec -T postgres pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --clean < sauvegarde-AAAA-MM-JJ.dump
```

- **Retour arrière** : étiqueter chaque image (`IMAGE_TAG=2026-12-12 docker compose … build`), garder la
  précédente, et revenir avec `IMAGE_TAG=<précédente> docker compose -f docker-compose.prod.yml up -d`.
  Si la version fautive a migré la base, restaurer la sauvegarde prise juste avant.
- **Surveillance** :
  - travaux échoués : `docker compose … exec api php artisan queue:failed` ;
  - dossiers de rapprochement MoMo ouverts (US-23) : `php artisan payments:reconciliations` ;
  - journaux : `docker compose -f docker-compose.prod.yml logs -f api worker scheduler web` ;
  - santé : `GET /up` et `GET /api/v1/ping` depuis un service de supervision externe.
