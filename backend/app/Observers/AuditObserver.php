<?php

namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * US-27 : journal d'audit des opérations sur l'argent.
 *
 * Chaque création, modification ou suppression d'un paiement, d'une
 * allocation, d'un remboursement, d'une ligne de frais ou d'un barème laisse
 * une ligne dans `audit_logs` : qui (utilisateur connecté, ou `null` pour un
 * traitement automatique : webhook, file d'attente, commande planifiée),
 * quoi, quand, et les valeurs avant / après.
 *
 * L'écriture a lieu dans la même transaction que la modification : si
 * celle-ci est annulée, la ligne d'audit l'est aussi.
 *
 * Limite connue : les mises à jour de masse du query builder
 * (`StudentFee::where(...)->update(...)`, `DB::table(...)`) et les
 * `saveQuietly()` ne déclenchent pas d'événement Eloquent et ne sont donc
 * pas tracées. Les écritures sur l'argent doivent passer par les modèles.
 */
class AuditObserver
{
    /** Horodatages techniques : sans intérêt pour l'audit. */
    private const IGNORED = ['created_at', 'updated_at'];

    public function created(Model $model): void
    {
        $this->record($model, 'created', null, $this->clean($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $new = $this->clean($model->getChanges());

        // Une sauvegarde qui ne change que les horodatages n'est pas une opération.
        if ($new === []) {
            return;
        }

        $old = array_intersect_key($this->clean($model->getRawOriginal()), $new);

        $this->record($model, 'updated', $old, $new);
    }

    public function deleted(Model $model): void
    {
        $this->record($model, 'deleted', $this->clean($model->getRawOriginal()), null);
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function record(Model $model, string $action, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $model->getMorphClass(),
            'subject_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::IGNORED));
    }
}
