#!/bin/sh
# Démarrage du service api : prépare backend/ au premier lancement, migre, puis sert l'API.
set -e

# Les dépendances d'abord : le volume vendor est vide au premier lancement,
# et toute commande artisan (key:generate compris) a besoin de vendor/autoload.php.
composer install --no-interaction --no-progress

if [ ! -f .env ]; then
    cp .env.example .env
fi
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

php artisan migrate --force

exec php artisan serve --host=0.0.0.0 --port=8000
