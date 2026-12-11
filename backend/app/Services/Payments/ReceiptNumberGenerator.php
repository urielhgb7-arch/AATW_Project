<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;

class ReceiptNumberGenerator
{
    /**
     * Retourne le prochain numéro de reçu pour l'année donnée (ex: 2026-000001).
     * Séquentiel par année, atomique via verrou de ligne.
     */
    public function next(int $year): string
    {
        return DB::transaction(function () use ($year): string {
            DB::table('receipt_sequences')->insertOrIgnore([
                'year' => $year,
                'last_number' => 0,
            ]);

            $row = DB::table('receipt_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->sole();

            $next = ((int) $row->last_number) + 1;

            DB::table('receipt_sequences')
                ->where('year', $year)
                ->update(['last_number' => $next]);

            return sprintf('%d-%06d', $year, $next);
        });
    }
}
