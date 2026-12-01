<?php

use App\Services\References\LegacyRoleImporter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reference:import-legacy-roles {--apply : Appliquer la reprise si aucun conflit} {--details : Afficher les identifiants et raisons des conflits}', function (LegacyRoleImporter $importer): int {
    try {
        $result = $importer->run((bool) $this->option('apply'));
    } catch (RuntimeException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }

    if ($result['column_missing']) {
        $this->info('Aucune colonne users.role a reprendre.');

        return 0;
    }

    $this->line(sprintf('Analyses : %d ; deja attribues : %d ; a attribuer : %d ; conflits : %d ; attribues : %d.',
        $result['scanned'], $result['already'], $result['pending'], $result['conflicts'], $result['applied']));

    if ($result['conflicts'] > 0) {
        if ($this->option('details')) {
            foreach ($result['issues'] as $issue) {
                $this->line(sprintf('Utilisateur #%s : %s', $issue['user_id'], $issue['reason']));
            }
        }
        $this->error('Conflit detecte : aucune attribution n\'a ete effectuee.');

        return 1;
    }

    if (! $this->option('apply')) {
        $this->info('Apercu seulement : aucune attribution effectuee.');
    }

    return 0;
})->purpose('Verifier puis reprendre explicitement les anciens roles vers Spatie');
