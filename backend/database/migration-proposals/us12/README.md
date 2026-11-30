# Proposition de tables d'authentification pour US-12

Ces deux migrations additives ne sont pas dans le chemin de migration automatique. Le socle `develop` utilisé pour US-12 ne contient ni les tables de permissions Spatie, ni la table des jetons Sanctum. Les tests US-12 exécutent explicitement cette proposition sur une base PostgreSQL jetable.

Avant toute application à une base existante, inventorier ses tables et ses migrations, sauvegarder les données et faire valider l'intégration avec les autres branches d'authentification et de rôles. Si ces tables existent déjà, rapprocher les schémas et les migrations au lieu d'exécuter une deuxième création. Ne pas utiliser le rollback de ces migrations sur une base contenant des rôles ou des jetons à conserver : leurs méthodes `down` suppriment les tables correspondantes.

Sur une base neuve et dédiée, après les migrations ordinaires, on peut essayer séparément :

```sh
php artisan migrate --path=database/migration-proposals/us12
php artisan db:seed --class=ReferenceRolesSeeder
```

Le seeder crée les rôles Spatie `admin`, `accountant`, `secretary` et `guardian` pour le guard `web`, sans les attribuer à des comptes. L'ancienne colonne `users.role` n'est ni convertie automatiquement, ni utilisée pour autoriser les routes US-12. L'attribution des rôles et la création des jetons doivent être intégrées avec les stories d'authentification de l'équipe ; sans rôle Spatie attribué, un compte authentifié reçoit `403` sur ces routes.
