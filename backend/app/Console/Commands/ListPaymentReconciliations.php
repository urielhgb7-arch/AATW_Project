<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ListPaymentReconciliations extends Command
{
    protected $signature = 'payments:reconciliations {--limit=100 : Nombre maximal de dossiers ouverts}';

    protected $description = 'Liste les succès MoMo en attente de rapprochement, sans modifier les paiements.';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('La limite doit être comprise entre 1 et 1000.');

            return self::FAILURE;
        }

        $cases = DB::table('payment_reconciliation_cases as c')
            ->join('payments as p', 'p.id', '=', 'c.payment_id')
            ->whereNull('c.resolved_at')
            ->orderBy('c.id')
            ->limit($limit)
            ->get(['c.id', 'p.uuid', 'c.reason', 'c.previous_payment_status', 'c.created_at']);

        $this->table(['Dossier', 'UUID paiement', 'Motif', 'Ancien statut', 'Ouvert le'], $cases->map(fn ($case) => (array) $case)->all());

        return self::SUCCESS;
    }
}
